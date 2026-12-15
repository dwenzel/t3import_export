<?php

namespace CPSIT\T3importExport\Persistence;

use CPSIT\T3importExport\ConfigurableInterface;
use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Exception\PersistenceException;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\LoggingTrait;
use CPSIT\T3importExport\Messaging\MessageContainer;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use CPSIT\T3importExport\Security\TableAccessCheck;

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
class DataTargetDB implements DataTargetInterface, ConfigurableInterface, LoggingInterface
{
    use ConfigurableTrait, DatabaseTrait, LoggingTrait;

    public const MISSING_CONNECTION_MESSAGE = 'Missing database connection for table "%s"';
    public const MISSING_CONNECTION_CODE = 1646037375;
    public const DEFAULT_IDENTITY_FIELD = '__identity';
    public const FIELD_TABLE = 'table';
    public const FIELD_FIELD = 'field';
    public const FIELD_SKIP = 'skip';
    public const FIELD_IF_EMPTY = 'ifEmpty';
    public const FIELD_IF_NOT_EMPTY = 'ifNotEmpty';
    public const FIELD_UNSET_KEYS = 'unsetKeys';
    public const FIELD_ALLOWED_FIELDS = 'allowedFields';
    public const FIELD_IGNORE_IDENTITY = 'ignoreIdentity';

    public const NOTICE_FIELDS_NOT_ALLOWED = 1795600201;

    /**
     * Notice by id
     * <unique id> => ['title', 'message']
     */
    public const NOTICE_CODES = [
        self::NOTICE_FIELDS_NOT_ALLOWED => [
            'Fields not written',
            'The fields %1$s are not in allowedFields and were not written into table %2$s (records with these fields: %3$d).',
        ],
    ];

    public const ERROR_CODES = [];

    /**
     * Fields which were not written, by table (reported in persistAll()).
     * Private: subclasses may declare properties of the same name.
     *
     * @var array<string, array{fields: array<string, true>, records: int}>
     */
    private $fieldsNotAllowed = [];

    /**
     * DataTargetFactory creates the data targets with the arguments of
     * DataTargetRepository (target class, repository, persistence manager),
     * therefore $messageContainer is not typed: other values are ignored.
     *
     * @param MessageContainer|null $messageContainer
     */
    public function __construct(
        ConnectionPool $connectionPool = null,
        DatabaseConnectionService $connectionService = null,
        $messageContainer = null
    ) {
        $this->connectionPool = $connectionPool ?? GeneralUtility::makeInstance(ConnectionPool::class);
        $this->connectionService = $connectionService ?? GeneralUtility::makeInstance(DatabaseConnectionService::class);
        $this->messageContainer = $messageContainer instanceof MessageContainer
            ? $messageContainer
            : GeneralUtility::makeInstance(MessageContainer::class);
    }

    public function getNoticeCodes(): array
    {
        return static::NOTICE_CODES;
    }

    public function getMessages()
    {
        return $this->getMessageContainer()->getMessages();
    }

    public function getAndPurgeMessages(): array
    {
        $messageContainer = $this->getMessageContainer();
        $messages = $messageContainer->getMessages();
        $messageContainer->clear();

        return $messages;
    }

    /**
     * The message container, also if a subclass constructor did not set it
     */
    private function getMessageContainer(): MessageContainer
    {
        if (!$this->messageContainer instanceof MessageContainer) {
            $this->messageContainer = GeneralUtility::makeInstance(MessageContainer::class);
        }

        return $this->messageContainer;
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

        if (array_key_exists(self::FIELD_ALLOWED_FIELDS, $configuration)
            && $this->getAllowedFields($configuration[self::FIELD_ALLOWED_FIELDS]) === null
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
     * If $configuration contains a key 'ignoreIdentity' (true), the key
     * '__identity' is removed and the record is always inserted.
     * If $configuration contains a key 'allowedFields' (comma separated list
     * or array of field names), only these fields are written; other
     * fields are removed and reported in a notice.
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
        $this->assertTableAllowed((string)$tableName);

        // $this->connection is kept for subclasses which read it. It is not
        // declared (a declaration could clash with a subclass), dynamic
        // properties are allowed for this class.
        $connection = $this->connectionPool->getConnectionForTable($tableName);
        $this->connection = $connection;
        if (!$connection instanceof Connection) {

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
        $object = $this->removeFieldsNotAllowed($object, $configuration, $tableName);

        if (isset($object[self::DEFAULT_IDENTITY_FIELD])) {
            $data = $object;
            $uid = $object[self::DEFAULT_IDENTITY_FIELD];
            unset($data[self::DEFAULT_IDENTITY_FIELD]);
            try {

                $connection->update(
                    $tableName,
                    $data,
                    ['uid' => $uid]
                );
            } catch (\Exception $exception) {
                $message = 'Update Exception:' . PHP_EOL;
                $message .= 'Data:' . PHP_EOL;
                $message .= json_encode($object);
                /**
                 * Fixme: write to log instead of catch and re-throw
                 */
                throw new PersistenceException(
                    $message,
                    1647701464,
                    $exception
                );
            }

            return true;
        }


        try {
            $connection->insert(
                $tableName,
                $object
            );
        } catch (\Exception $exception) {
            $message = 'Insert Exception:' . PHP_EOL;
            $message .= 'Data:' . PHP_EOL;
            $message .= json_encode($object);

            throw new PersistenceException(
                $message,
                1647701464,
                $exception
            );
        }

        return true;
    }

    /**
     * Adds a notice for each table with fields which were not written
     * because of the option allowedFields
     *
     * @param null $result
     * @param array|null $configuration
     * @return void
     */
    public function persistAll($result = null, array $configuration = null)
    {
        foreach ($this->fieldsNotAllowed as $tableName => $report) {
            $this->getMessageContainer();
            $this->logNotice(
                self::NOTICE_FIELDS_NOT_ALLOWED,
                [implode(', ', array_keys($report['fields'])), $tableName, $report['records']]
            );
        }
        $this->fieldsNotAllowed = [];
    }

    /**
     * Removes the fields which are not in the option allowedFields (if set).
     * The key '__identity' is kept (see option ignoreIdentity).
     *
     * @param array $record
     * @param array $configuration
     * @param string $tableName
     * @return array
     */
    private function removeFieldsNotAllowed(array $record, array $configuration, string $tableName): array
    {
        if (!array_key_exists(self::FIELD_ALLOWED_FIELDS, $configuration)) {
            return $record;
        }
        $allowedFields = $this->getAllowedFields($configuration[self::FIELD_ALLOWED_FIELDS]);
        if ($allowedFields === null) {
            throw new InvalidConfigurationException(
                'Invalid configuration for ' . static::class . ': allowedFields must be a comma separated list or an array of field names.',
                1795600202
            );
        }
        $allowedFields[] = self::DEFAULT_IDENTITY_FIELD;

        $removed = [];
        foreach (array_keys($record) as $field) {
            if (!in_array((string)$field, $allowedFields, true)) {
                unset($record[$field]);
                $removed[] = (string)$field;
            }
        }
        if ($removed !== []) {
            $this->fieldsNotAllowed[$tableName]['records'] = ($this->fieldsNotAllowed[$tableName]['records'] ?? 0) + 1;
            foreach ($removed as $field) {
                $this->fieldsNotAllowed[$tableName]['fields'][$field] = true;
            }
        }

        return $record;
    }

    /**
     * @param mixed $value comma separated list or array of field names
     * @return string[]|null null if the value is empty or not valid
     */
    private function getAllowedFields($value): ?array
    {
        if (is_string($value)) {
            $value = GeneralUtility::trimExplode(',', $value, true);
        }
        if (!is_array($value) || $value === []) {
            return null;
        }
        $fields = [];
        foreach ($value as $field) {
            if (!is_string($field) || trim($field) === '') {
                return null;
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

    /**
     * @see TableAccessCheck
     * @throws InvalidConfigurationException if the table is protected
     */
    private function assertTableAllowed(string $table): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($table);
    }
}
