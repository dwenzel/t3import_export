<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\PersistenceException;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Component\AbstractComponent;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Database\Connection;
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
 */
class DataTargetDB extends AbstractComponent implements DataTargetInterface
{
    use ConfigurableTrait;
    use DatabaseTrait;

    final public const string MISSING_CONNECTION_MESSAGE = 'Missing database connection for table "%s"';
    final public const int MISSING_CONNECTION_CODE = 1_646_037_375;
    final public const string DEFAULT_IDENTITY_FIELD = '__identity';
    final public const string FIELD_TABLE = 'table';
    final public const string FIELD_FIELD = 'field';
    final public const string FIELD_SKIP = 'skip';
    final public const string FIELD_IF_EMPTY = 'ifEmpty';
    final public const string FIELD_IF_NOT_EMPTY = 'ifNotEmpty';
    final public const string FIELD_UNSET_KEYS = 'unsetKeys';
    public const FIELD_ALLOWED_FIELDS = 'allowedFields';
    public const FIELD_IGNORE_IDENTITY = 'ignoreIdentity';
    public const NOTICE_FIELDS_NOT_ALLOWED = 1795400331;
    public const NOTICE_IDENTITY_IGNORED = 1795400332;

    /**
     * Notices by id: <id> => ['title', 'message']
     */
    private const NOTICES = [
        self::NOTICE_FIELDS_NOT_ALLOWED => [
            'Fields not written',
            'The fields %1$s of %2$s records are not listed in allowedFields and were not written into the table %3$s.',
        ],
        self::NOTICE_IDENTITY_IGNORED => [
            'Identity ignored',
            'The field __identity of %1$s records was ignored (ignoreIdentity), the records were inserted into the table %2$s.',
        ],
    ];

    /**
     * Fields which were not written, by table (reported in persistAll())
     *
     * @var array<string, array<string, true>>
     */
    private array $droppedFields = [];

    /**
     * Number of records with fields which were not written, by table
     *
     * @var array<string, int>
     */
    private array $recordsWithDroppedFields = [];

    /**
     * Number of records whose __identity was ignored, by table
     *
     * @var array<string, int>
     */
    private array $recordsWithIgnoredIdentity = [];

    /**
     * Tells if the configuration is valid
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

        // a present but empty (or null) list is invalid, it must not allow all fields
        if (array_key_exists(self::FIELD_ALLOWED_FIELDS, $configuration)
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
            && (
                !is_array($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY])
                || !is_string($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY][self::FIELD_FIELD])
                || empty($configuration[self::FIELD_SKIP][self::FIELD_IF_EMPTY][self::FIELD_FIELD])
            )
        ) {
            return false;
        }

        if (
            isset($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY])
            && (
                !is_array($configuration[self::FIELD_SKIP][self::FIELD_IF_NOT_EMPTY])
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
     * With 'allowedFields' (comma separated list or array), only these
     * fields are written; with 'ignoreIdentity', the key '__identity' is
     * removed and the record is always inserted.
     *
     * @param array|DomainObjectInterface $object
     * @return bool
     * @throws InvalidConfigurationException
     */
    public function persist($object, ?array $configuration = null)
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed((string)($configuration[self::FIELD_TABLE] ?? ''));
        if ($this->shouldSkip($object, $configuration)) {
            return false;
        }
        $tableName = $configuration[self::FIELD_TABLE];

        /**
         * @todo We should respect the 'identifier' for additional (external) databases here
         * (without table mapping by core connection service)
         */
        $connection = $this->connectionPool->getConnectionForTable($tableName);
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

        $object = $this->filterFields($object, $configuration);

        if (!empty($object[self::DEFAULT_IDENTITY_FIELD])) {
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
                $message .= json_encode($object, JSON_THROW_ON_ERROR);
                $message .= $exception->getMessage() . PHP_EOL;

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

        if (empty($object[self::DEFAULT_IDENTITY_FIELD])) {
            unset($object[self::DEFAULT_IDENTITY_FIELD]);
        }

        try {
            $connection->insert(
                $tableName,
                $object
            );
        } catch (\Exception $exception) {
            $message = 'Insert Exception:' . PHP_EOL;
            $message .= 'Data:' . PHP_EOL;
            $message .= json_encode($object, JSON_THROW_ON_ERROR) . PHP_EOL;
            $message .= $exception->getMessage() . PHP_EOL;

            throw new PersistenceException(
                $message,
                1_647_701_464,
                $exception
            );
        }

        return true;
    }

    /**
     * Reports fields which were not written (allowedFields) and ignored
     * identities (ignoreIdentity)
     *
     * @param null $result
     */
    public function persistAll($result = null, ?array $configuration = null)
    {
        $this->reportFilteredFields($result);
    }

    /**
     * Removes the fields which are not in `allowedFields` and, with
     * `ignoreIdentity`, the key `__identity`. The key `__identity` is kept
     * without `ignoreIdentity`. Removed fields are reported in persistAll().
     */
    private function filterFields(array $record, array $configuration): array
    {
        $tableName = (string)$configuration[self::FIELD_TABLE];
        if (!empty($configuration[self::FIELD_IGNORE_IDENTITY]) && array_key_exists(self::DEFAULT_IDENTITY_FIELD, $record)) {
            unset($record[self::DEFAULT_IDENTITY_FIELD]);
            $this->recordsWithIgnoredIdentity[$tableName] = ($this->recordsWithIgnoredIdentity[$tableName] ?? 0) + 1;
        }

        if (!array_key_exists(self::FIELD_ALLOWED_FIELDS, $configuration)) {
            return $record;
        }
        // an invalid list allows no field
        $allowedFields = $this->getAllowedFields($configuration);
        // __identity is no field of the table, see ignoreIdentity
        $allowedFields[] = self::DEFAULT_IDENTITY_FIELD;
        $dropped = false;
        foreach (array_keys($record) as $field) {
            if (!in_array((string)$field, $allowedFields, true)) {
                unset($record[$field]);
                $this->droppedFields[$tableName][(string)$field] = true;
                $dropped = true;
            }
        }
        if ($dropped) {
            $this->recordsWithDroppedFields[$tableName] = ($this->recordsWithDroppedFields[$tableName] ?? 0) + 1;
        }

        return $record;
    }

    /**
     * Fields of the option `allowedFields`: a comma separated list or an
     * array of field names
     *
     * @return list<string> empty if the value is invalid
     */
    private function getAllowedFields(array $configuration): array
    {
        $allowedFields = $configuration[self::FIELD_ALLOWED_FIELDS] ?? null;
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
     * Adds notices about the fields which were not written and the ignored
     * identities to the task result, once for each table
     */
    private function reportFilteredFields(mixed $result): void
    {
        $messages = [];
        foreach ($this->droppedFields as $tableName => $fields) {
            $messages[] = $this->createNotice(
                self::NOTICE_FIELDS_NOT_ALLOWED,
                [implode(', ', array_keys($fields)), (string)($this->recordsWithDroppedFields[$tableName] ?? 0), (string)$tableName]
            );
        }
        foreach ($this->recordsWithIgnoredIdentity as $tableName => $count) {
            $messages[] = $this->createNotice(self::NOTICE_IDENTITY_IGNORED, [(string)$count, (string)$tableName]);
        }
        $this->droppedFields = [];
        $this->recordsWithDroppedFields = [];
        $this->recordsWithIgnoredIdentity = [];
        if ($messages !== [] && $result instanceof TaskResult) {
            $result->addMessages($messages);
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function createNotice(int $id, array $arguments): Message
    {
        return new Message(
            sprintf(self::NOTICES[$id][1], ...$arguments) . PHP_EOL . 'Message ID ' . $id . ' in component ' . static::class,
            self::NOTICES[$id][0],
            Message::SEVERITY_NOTICE,
            $id
        );
    }

    /**
     * Tells if the record should be skipped, i.e. not be persisted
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
