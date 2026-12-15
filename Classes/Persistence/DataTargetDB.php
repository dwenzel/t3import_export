<?php

namespace CPSIT\T3importExport\Persistence;

use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Component\AbstractComponent;
use CPSIT\T3importExport\ConfigurableInterface;
use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Exception\PersistenceException;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\Messaging\Message;
use CPSIT\T3importExport\Messaging\MessageContainer;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;

/**
 * Copyright notice
 * (c) 2016. Vladimir Falcón Piva <falcon@cps-it.de>
 * All rights reserved
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 */

/**
 * Class DataTargetDB
 * Persists records into a database.
 *
 * @package CPSIT\T3importExport\Persistence
 */
#[\AllowDynamicProperties]
class DataTargetDB extends AbstractComponent
    implements DataTargetInterface, ConfigurableInterface, LoggingInterface
{
    use ConfigurableTrait, DatabaseTrait;

    final public const MISSING_CONNECTION_MESSAGE = 'Missing database connection for table "%s"';
    final public const MISSING_CONNECTION_CODE = 1_646_037_375;
    final public const DEFAULT_IDENTITY_FIELD = '__identity';
    final public const FIELD_TABLE = 'table';
    final public const FIELD_FIELD = 'field';
    final public const FIELD_SKIP = 'skip';
    final public const FIELD_IF_EMPTY = 'ifEmpty';
    final public const FIELD_IF_NOT_EMPTY = 'ifNotEmpty';
    final public const FIELD_UNSET_KEYS = 'unsetKeys';
    public const FIELD_ALLOWED_FIELDS = 'allowedFields';
    public const FIELD_IGNORE_IDENTITY = 'ignoreIdentity';

    /**
     * ID of the notice about fields which were not persisted
     */
    private const NOTICE_FIELDS_NOT_PERSISTED = 1_795_400_501;

    /**
     * Messages of this target. Created when needed, so that subclasses with
     * an own constructor need not set it.
     */
    private ?MessageContainer $fieldMessageContainer = null;

    /**
     * Fields which were removed by `allowedFields`, by table: [<table> => [<field> => true]]
     *
     * @var array<string, array<string, bool>>
     */
    private array $removedFields = [];

    /**
     * Number of records with removed fields, by table
     *
     * @var array<string, int>
     */
    private array $recordsWithRemovedFields = [];

    /**
     * Returns all messages. Messages are kept.
     *
     * @return array<Message>
     */
    public function getMessages()
    {
        return $this->getFieldMessageContainer()->getMessages();
    }

    /**
     * Returns and purges all messages
     */
    public function getAndPurgeMessages(): array
    {
        $container = $this->getFieldMessageContainer();
        $messages = $container->getMessages();
        $container->clear();

        return $messages;
    }

    private function getFieldMessageContainer(): MessageContainer
    {
        return $this->fieldMessageContainer ??= GeneralUtility::makeInstance(MessageContainer::class);
    }

    /**
     * Tells if the configuration is valid
     *
     * @param array $configuration
     * @return bool
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (!isset($configuration[self::FIELD_TABLE])) {
            return false;
        }

        if (isset($configuration[self::FIELD_UNSET_KEYS])
            && !is_string($configuration[self::FIELD_UNSET_KEYS])) {
            return false;
        }

        if (isset($configuration[self::FIELD_ALLOWED_FIELDS])
            && $this->getAllowedFields($configuration) === []
        ) {
            return false;
        }

        if (isset($configuration[self::FIELD_IGNORE_IDENTITY])
            && !is_scalar($configuration[self::FIELD_IGNORE_IDENTITY])
        ) {
            return false;
        }

        if (isset($configuration[self::FIELD_SKIP])
            && (!is_array($configuration[self::FIELD_SKIP])
                || empty($configuration[self::FIELD_SKIP]))
        ) {
            return false;
        }

        if (
            isset($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY])
            && (!is_array($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY])
                || !is_string($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY][self::FIELD_FIELD])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY][self::FIELD_FIELD])
            )
        ) {
            return false;
        }

        if (
            isset($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY])
            && (!is_array($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY])
                || !is_string($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY][self::FIELD_FIELD])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY][self::FIELD_FIELD])

            )
        ) {
            return false;
        }


        return true;
    }

    /**
     * Persists an object into the database
     * If the record has a key '__identity' it will be
     * updated otherwise inserted as new record
     * If $configuration contains a key 'unsetKeys' it
     * will be handled as comma separated list of keys.
     * Any of those keys will be unset before persisting.
     * With 'ignoreIdentity', the key '__identity' is removed and the record
     * is always inserted. With 'allowedFields' (comma separated list or array
     * of field names), only these fields are persisted; other fields are removed.
     *
     * @param array|DomainObjectInterface $object
     * @param array|null $configuration
     * @return bool
     * @throws InvalidConfigurationException
     */
    public function persist($object, array $configuration = null)
    {
        if ($this->shouldSkip($object, $configuration)) {
            return false;
        }
        $tableName = $configuration[self::FIELD_TABLE];
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed((string)$tableName);

        /**
         * @todo We should respect the 'identifier' for additional (external) databases here
         * (without table mapping by core connection service)
         */
        $this->connection = $this->connectionPool->getConnectionForTable($tableName);
        if (!$this->connection instanceof Connection) {

            $message = sprintf(self::MISSING_CONNECTION_MESSAGE, $tableName);
            throw new InvalidConfigurationException(
                $message,
                self::MISSING_CONNECTION_CODE
            );
        }

        if (isset($configuration[self::FIELD_UNSET_KEYS])) {
            $unsetKeys = GeneralUtility::trimExplode(',', $configuration[self::FIELD_UNSET_KEYS], true);
            if ((bool)$unsetKeys) {
                foreach ($unsetKeys as $key) {
                    unset($object[$key]);
                }
            }
        }

        if (!empty($configuration[self::FIELD_IGNORE_IDENTITY])) {
            unset($object[self::DEFAULT_IDENTITY_FIELD]);
        }

        $object = $this->removeFieldsNotAllowed($object, $configuration);

        if (!empty($object[self::DEFAULT_IDENTITY_FIELD])) {
            $data = $object;
            $uid = $object[self::DEFAULT_IDENTITY_FIELD];
            unset($data[self::DEFAULT_IDENTITY_FIELD]);
            try {

                $this->connection->update(
                    $tableName,
                    $data,
                    ['uid' => $uid]
                );
            } catch (\Exception $exception) {
                $message = 'Update Exception:' . PHP_EOL;
                $message .= 'Data:' . PHP_EOL;
                $message .= json_encode($object, JSON_THROW_ON_ERROR);
                $message .= $exception->getMessage()  . PHP_EOL;

                /**
                 * Fixme: write to log instead of catch and re-throw
                 */
                throw new PersistenceException(
                    $message,
                    1_647_701_464,
                    $exception
                );
            }

            return true;
        }

        if(empty($object[self::DEFAULT_IDENTITY_FIELD]))
        {
            unset($object[self::DEFAULT_IDENTITY_FIELD]);
        }

        try {
            $this->connection->insert(
                $tableName,
                $object
            );
        } catch (\Exception $exception) {
            $message = 'Insert Exception:' . PHP_EOL;
            $message .= 'Data:' . PHP_EOL;
            $message .= json_encode($object, JSON_THROW_ON_ERROR) . PHP_EOL;
            $message .= $exception->getMessage()  . PHP_EOL;

            throw new PersistenceException(
                $message,
                1_647_701_464,
                $exception
            );
        }

        return true;
    }

    /**
     * Adds one notice per table about the fields which were removed by
     * `allowedFields` (message ID 1795400501). Records are persisted in
     * `persist()` already.
     *
     * @param null $result
     * @param array|null $configuration
     * @return void
     */
    public function persistAll($result = null, array $configuration = null)
    {
        foreach ($this->removedFields as $tableName => $fields) {
            $description = sprintf(
                'The fields %1$s are not in config.allowedFields of table %2$s and were not persisted (%3$s records).',
                implode(', ', array_keys($fields)),
                $tableName,
                (string)($this->recordsWithRemovedFields[$tableName] ?? 0)
            );
            $this->getFieldMessageContainer()->addMessage(
                GeneralUtility::makeInstance(
                    Message::class,
                    $description,
                    'Fields not persisted',
                    ContextualFeedbackSeverity::NOTICE,
                    self::NOTICE_FIELDS_NOT_PERSISTED
                )
            );
        }
        $this->removedFields = [];
        $this->recordsWithRemovedFields = [];
    }

    /**
     * Removes the fields which are not in `allowedFields`. The key
     * `__identity` is kept (see `ignoreIdentity`).
     */
    private function removeFieldsNotAllowed(array $record, array $configuration): array
    {
        if (!isset($configuration[self::FIELD_ALLOWED_FIELDS])) {
            return $record;
        }
        $allowedFields = array_flip($this->getAllowedFields($configuration));
        $allowedFields[self::DEFAULT_IDENTITY_FIELD] = true;
        $tableName = (string)$configuration[self::FIELD_TABLE];
        $removed = false;
        foreach (array_keys($record) as $field) {
            if (!isset($allowedFields[$field])) {
                unset($record[$field]);
                $this->removedFields[$tableName][(string)$field] = true;
                $removed = true;
            }
        }
        if ($removed) {
            $this->recordsWithRemovedFields[$tableName] = ($this->recordsWithRemovedFields[$tableName] ?? 0) + 1;
        }

        return $record;
    }

    /**
     * Fields of `allowedFields`: a comma separated string or an array of
     * strings. Returns an empty list if the option is empty or invalid.
     *
     * @return list<string>
     */
    private function getAllowedFields(array $configuration): array
    {
        $allowedFields = $configuration[self::FIELD_ALLOWED_FIELDS] ?? '';
        if (is_string($allowedFields)) {
            return GeneralUtility::trimExplode(',', $allowedFields, true);
        }
        if (!is_array($allowedFields)) {
            return [];
        }
        $fields = [];
        foreach ($allowedFields as $field) {
            if (!is_string($field) || trim($field) === '') {
                return [];
            }
            $fields[] = trim($field);
        }

        return $fields;
    }

    /**
     * Tells if the record should be skipped, i.e. not be persisted
     * @param array $record
     * @param array $configuration
     * @return bool
     */
    protected function shouldSkip(array $record, array $configuration): bool
    {
        $ifNotEmptyPath = implode('/', [self::FIELD_SKIP, self::FIELD_IF_NOT_EMPTY, self::FIELD_FIELD]);
        $ifEmptyPath = implode('/', [self::FIELD_SKIP, self::FIELD_IF_EMPTY, self::FIELD_FIELD]);
        if (ArrayUtility::isValidPath($configuration, $ifNotEmptyPath)) {
            $fieldName = ArrayUtility::getValueByPath($configuration, $ifNotEmptyPath);
            return !empty($record[$fieldName]);
        }

        if (ArrayUtility::isValidPath($configuration, $ifEmptyPath)) {
            $fieldName = ArrayUtility::getValueByPath($configuration, $ifEmptyPath);
            return empty($record[$fieldName]);
        }
        return false;
    }
}
