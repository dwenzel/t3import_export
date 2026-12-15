<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\Component\DisableableInterface;
use CPSIT\ImportExportCore\Dbal\DataTargetDBAL;
use CPSIT\ImportExportCore\Domain\Model\ResultInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\PersistenceException;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\T3importExport\Component\DisableableTrait;
use CPSIT\T3importExport\Dbal\Typo3ConnectionProvider;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
 * Writes records into a database table.
 *
 * Adapter on `DataTargetDBAL` of the core, which accepts the options and the
 * records of earlier versions:
 *
 * - a record with a non-empty `__identity` updates the row with this `uid`
 *   (`__identity` -> `uid`); if there is no such row, nothing is written, as
 *   before 4.0. Other records are inserted.
 * - `unsetKeys` and `skip` are applied before the record is written
 * - values are converted to the types of their columns, as the connection of
 *   TYPO3 did before 4.0
 * - without `connection`, the connection of the table mapping of TYPO3 is
 *   used
 * - a record with `__identity` and another `uid` changes the `uid` of the row
 *   with a fallback on the connection of TYPO3 (deprecated, removed in 5.0)
 *
 * The rows of a batch are written in one transaction, which is committed by
 * `flushBatch()` and `persistAll()` and rolled back by `fail()`.
 *
 * Neither the core nor the fallback use the DataHandler: system fields such
 * as `tstamp`, `crdate` or `pid` are not set, as before 4.0.
 *
 * The options `mode` and `targetIdField` are those of the core (`upsert`,
 * `update-only`). Other values of `mode`, which had no effect before, are
 * ignored (deprecated).
 */
class DataTargetDB extends DataTargetDBAL implements DisableableInterface
{
    use DisableableTrait {
        isDisabled as private isDisabledByConfiguration;
    }

    /**
     * @deprecated since 4.0, not used any more. A connection that is not
     * configured throws a `MissingResourceException` (1795351767).
     */
    final public const string MISSING_CONNECTION_MESSAGE = 'Missing database connection for table "%s"';
    /**
     * @deprecated since 4.0, not used any more
     */
    final public const int MISSING_CONNECTION_CODE = 1_646_037_375;
    final public const string DEFAULT_IDENTITY_FIELD = '__identity';
    final public const string FIELD_TABLE = 'table';
    final public const string FIELD_FIELD = 'field';
    final public const string FIELD_SKIP = 'skip';
    final public const string FIELD_IF_EMPTY = 'ifEmpty';
    final public const string FIELD_IF_NOT_EMPTY = 'ifNotEmpty';
    final public const string FIELD_UNSET_KEYS = 'unsetKeys';
    final public const string FIELD_IDENTIFIER = 'identifier';
    final public const string UID_FIELD = 'uid';
    final public const int PERSISTENCE_EXCEPTION_CODE = 1_647_701_464;
    final public const int INVALID_CONFIGURATION_EXCEPTION_CODE = 1_796_600_001;
    final public const int SKIPPED_RECORD_HAS_NO_ID_EXCEPTION_CODE = 1_796_600_002;

    /**
     * `uid` of the row that the current record updates: the record has an
     * `__identity`.
     */
    private ?string $identity = null;

    /**
     * Positions of the `persist()` calls of the current batch whose record
     * was skipped (`skip`), as keys
     *
     * @var array<int<0, max>, true>
     */
    private array $skipped = [];

    /**
     * Whether the next `persist()` starts a new batch for `$skipped`
     */
    private bool $skippedOfLastBatch = false;

    /**
     * Fields that were left out since they are not in `allowedFields`, and
     * the number of records, by table; reported in `persistAll()`
     *
     * @var array<string, array{fields: array<string, true>, records: int}>
     */
    private array $fieldsNotAllowed = [];

    /**
     * Types of the columns by name, by connection and table
     *
     * @var array<string, array<string, Type>>
     */
    private array $columnTypes = [];

    public function __construct(protected readonly Typo3ConnectionProvider $typo3ConnectionProvider)
    {
        parent::__construct($typo3ConnectionProvider);
    }

    /**
     * Tells if the configuration is valid: the options of earlier versions
     * and those of the core (`table` must be a plain name, `connection`,
     * `key` and `idField`).
     */
    public function isConfigurationValid(array $configuration): bool
    {
        $configuration = $this->withoutLegacyMode($configuration, false);
        // the default ID field, as in persist()
        $configuration[self::KEY_ID_FIELD] ??= self::UID_FIELD;
        if (!isset($configuration[self::FIELD_TABLE])) {
            return false;
        }

        if (isset($configuration[self::FIELD_UNSET_KEYS])
            && !is_string($configuration[self::FIELD_UNSET_KEYS])) {
            return false;
        }

        if (isset($configuration[self::FIELD_SKIP])
            && (!is_array($configuration[self::FIELD_SKIP])
                || empty($configuration[self::FIELD_SKIP]))
        ) {
            return false;
        }

        if (isset($configuration['ignoreIdentity']) && !\is_scalar($configuration['ignoreIdentity'])) {
            return false;
        }

        if (\array_key_exists('allowedFields', $configuration) && self::allowedFields($configuration) === []) {
            return false;
        }

        foreach ([self::FIELD_IF_EMPTY, self::FIELD_IF_NOT_EMPTY] as $condition) {
            if (
                isset($configuration[self::FIELD_SKIP][$condition])
                && (
                    !is_array($configuration[self::FIELD_SKIP][$condition])
                    || empty($configuration[self::FIELD_SKIP][$condition])
                    || !is_string($configuration[self::FIELD_SKIP][$condition][self::FIELD_FIELD] ?? null)
                    || empty($configuration[self::FIELD_SKIP][$condition][self::FIELD_FIELD])
                )
            ) {
                return false;
            }
        }

        return parent::isConfigurationValid($configuration);
    }

    /**
     * Writes a record into the table
     *
     * A record with a non-empty `__identity` updates the row with this `uid`;
     * other records are inserted. Keys in `unsetKeys` are removed first.
     *
     * @param array<array-key, mixed>|object $object
     * @param array<array-key, mixed>|null $configuration
     * @return bool false if the record was not written: skipped (`skip`), or
     *   in mode `update-only` without target ID or row; otherwise true
     * @throws InvalidConfigurationException if the configuration is invalid
     * @throws PersistenceException if the record cannot be written
     */
    public function persist(array|object $object, ?array $configuration = null): bool
    {
        // Every call counts for the positions (see IdentifyingTargetInterface),
        // also one that skips the record or throws: the position is taken
        // here, and the core writes at the same position.
        $position = $this->startPosition();
        try {
            return $this->persistAt($position, $object, $configuration);
        } finally {
            $this->position = $position + 1;
        }
    }

    /**
     * Writes the record of the `persist()` call at `$position`
     *
     * @param int<0, max> $position
     * @param array<array-key, mixed>|object $object
     * @param array<array-key, mixed>|null $configuration
     */
    private function persistAt(int $position, array|object $object, ?array $configuration): bool
    {
        $configuration = $this->withoutLegacyMode($configuration ?? $this->configuration, true);
        if (!$this->isConfigurationValid($configuration)) {
            throw new InvalidConfigurationException(
                'Invalid configuration of DataTargetDB.',
                self::INVALID_CONFIGURATION_EXCEPTION_CODE
            );
        }
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed((string)$configuration[self::KEY_TABLE]);
        if (!\is_array($object)) {
            // the core rejects objects, as the target did before 4.0
            return parent::persist($object, $configuration);
        }
        if ($this->shouldSkip($object, $configuration)) {
            $this->skipped[$position] = true;

            return false;
        }
        if (isset($configuration[self::FIELD_IDENTIFIER])) {
            DeprecationUtility::trigger(
                'The option "identifier" of DataTargetDB has no effect and will not be accepted in 5.0. Use the option "connection" to select a database connection.',
                DeprecationUtility::DATABASE_ISSUE_URL
            );
        }

        $object = $this->unsetKeys($object, $configuration);
        if (!empty($configuration['ignoreIdentity'])) {
            unset($object[self::DEFAULT_IDENTITY_FIELD]);
        }
        $object = $this->withAllowedFields($object, $configuration);
        $record = $object;
        unset($record[self::DEFAULT_IDENTITY_FIELD]);
        // in mode `update-only`, `targetIdField` identifies the row, not `__identity`
        $identity = empty($object[self::DEFAULT_IDENTITY_FIELD]) || self::isUpdateOnlyMode($configuration)
            ? null
            : $object[self::DEFAULT_IDENTITY_FIELD];
        $configuration[self::KEY_CONNECTION] = $this->getConnectionName($configuration);
        $configuration[self::KEY_ID_FIELD] ??= self::UID_FIELD;
        // a connection that is not configured is a configuration error, not
        // an error of the record
        $connection = $this->typo3ConnectionProvider->getConnection($configuration[self::KEY_CONNECTION]);
        $table = (string)$configuration[self::KEY_TABLE];

        $written = true;
        try {
            if ($identity === null) {
                $record = $this->convertValues($connection, $table, $record);
                $written = parent::persist($record, $configuration);
            } elseif ($this->changesUid($record, $identity)) {
                $record = $this->convertValues($connection, $table, $record);
                $this->changeUidWithFallback($record, $identity, $configuration);
            } else {
                // the uid identifies the row and is not converted, as before
                // 4.0 (`WHERE uid = __identity`); values that are not scalar
                // are rejected by the core
                $uid = $record[self::UID_FIELD] ?? $identity;
                unset($record[self::UID_FIELD]);
                $record = $this->convertValues($connection, $table, $record);
                $record[self::UID_FIELD] = $uid;
                $configuration[self::KEY_KEY] = [self::UID_FIELD];
                $this->identity = \is_scalar($identity) ? (string)$identity : null;
                $written = parent::persist($record, $configuration);
            }
        } catch (\Exception $exception) {
            throw new PersistenceException(
                ($identity === null ? 'Insert' : 'Update') . ' Exception:' . PHP_EOL
                . 'Data:' . PHP_EOL
                . json_encode($object, JSON_PARTIAL_OUTPUT_ON_ERROR) . PHP_EOL
                . $exception->getMessage() . PHP_EOL,
                self::PERSISTENCE_EXCEPTION_CODE,
                $exception
            );
        } finally {
            $this->identity = null;
        }

        return $written;
    }

    /**
     * Starts a new batch on the first `persist()` call after `flushBatch()`
     * or `persistAll()`, as the core does, and returns the position of the
     * call. The core then writes the record at this position.
     *
     * @return int<0, max>
     */
    private function startPosition(): int
    {
        if ($this->batchFlushed) {
            $this->written = [];
            $this->position = 0;
            $this->batchFlushed = false;
        }
        if ($this->skippedOfLastBatch) {
            $this->skipped = [];
            $this->skippedOfLastBatch = false;
        }

        return $this->position;
    }

    /**
     * Tells if the target is disabled for the record: by `disable`, or in
     * mode `update-only` of the core for a record without target ID or row.
     */
    public function isDisabled(array $configuration, array $record = [], ?ResultInterface $result = null): bool
    {
        $configuration = $this->withoutLegacyMode($configuration, false);
        if ($this->isDisabledByConfiguration($configuration, $record, $result)) {
            return true;
        }
        if (!self::isUpdateOnlyMode($configuration)) {
            return false;
        }
        if (isset($configuration[self::FIELD_TABLE]) && \is_string($configuration[self::FIELD_TABLE])) {
            // the connection and the ID field as in persist()
            $configuration[self::KEY_CONNECTION] = $this->getConnectionName($configuration);
            $configuration[self::KEY_ID_FIELD] ??= self::UID_FIELD;
        }

        return parent::isDisabled($configuration, $record, $result);
    }

    /**
     * Returns the `uid` of the record written by the `persist()` call at
     * `$position` of the current batch (see `IdentifyingTargetInterface`).
     * The record itself is not compared: it may be given as it was passed to
     * `persist()`, before `unsetKeys`.
     *
     * @throws \LogicException for a record that was skipped (`skip`) or not written
     */
    public function getTargetId(array|object $record, int $position): string
    {
        try {
            return parent::getTargetId($record, $position);
        } catch (\LogicException $exception) {
            if (isset($this->skipped[$position])) {
                throw new \LogicException(
                    'The record was skipped by the option "skip" of DataTargetDB and has no ID. With an ID map, use "disable" instead of "skip".',
                    self::SKIPPED_RECORD_HAS_NO_ID_EXCEPTION_CODE,
                    $exception
                );
            }
            throw $exception;
        }
    }

    /**
     * The skipped records are kept until the next `persist()`, since the
     * processor asks for the IDs of a batch after `flushBatch()`.
     */
    public function flushBatch(ResultInterface $result): void
    {
        $this->skippedOfLastBatch = true;
        parent::flushBatch($result);
    }

    /**
     * The next `persist()` call starts at position 0, also for the skipped
     * records.
     */
    public function persistAll(mixed $result = null, ?array $configuration = null): void
    {
        $this->skippedOfLastBatch = true;
        $this->reportFieldsNotAllowed();
        parent::persistAll($result, $configuration);
    }

    public function fail(\Throwable $error): void
    {
        $this->skipped = [];
        $this->skippedOfLastBatch = false;
        $this->fieldsNotAllowed = [];
        parent::fail($error);
    }

    /**
     * Converts the values to the types of their columns, as the connection of
     * TYPO3 did before 4.0 (`Connection::insert()` and `update()` bind values
     * with the types of the database schema): e.g. `''` and `'2.5'` become
     * `0` and `2` for an integer column, `false` becomes `''` for a string
     * column. Fields that are not columns of the table are not changed.
     *
     * @param array<array-key, mixed> $record
     * @return array<array-key, mixed>
     */
    protected function convertValues(Connection $connection, string $table, array $record): array
    {
        $types = $this->getColumnTypes($connection, $table);
        $platform = $connection->getDatabasePlatform();
        foreach ($record as $column => $value) {
            // field names are looked up in their case, as TYPO3 does
            $type = $types[(string)$column] ?? null;
            if ($type === null || $value === null) {
                continue;
            }
            $value = $type->convertToDatabaseValue($value, $platform);
            if (!\is_scalar($value)) {
                // rejected by the core
                $record[$column] = $value;
                continue;
            }
            $record[$column] = match ($type->getBindingType()) {
                ParameterType::INTEGER => (int)$value,
                ParameterType::BOOLEAN => (bool)$value,
                ParameterType::STRING, ParameterType::ASCII => (string)$value,
                default => $value,
            };
        }

        return $record;
    }

    /**
     * @return array<string, Type> by column name
     */
    protected function getColumnTypes(Connection $connection, string $table): array
    {
        $key = spl_object_id($connection) . ':' . $table;
        if (!isset($this->columnTypes[$key])) {
            $parts = explode('.', $table, 2);
            $columns = \count($parts) === 2
                ? $connection->createSchemaManager()->introspectTableColumnsByUnquotedName($parts[1], $parts[0])
                : $connection->createSchemaManager()->introspectTableColumnsByUnquotedName($table);
            $this->columnTypes[$key] = [];
            foreach ($columns as $column) {
                $name = $column->getObjectName()->getIdentifier()->getValue();
                $this->columnTypes[$key][$name] = $column->getType();
            }
        }

        return $this->columnTypes[$key];
    }

    /**
     * Whether the record has a `uid` other than its `__identity`
     *
     * @param array<array-key, mixed> $record without `__identity`
     */
    protected function changesUid(array $record, mixed $identity): bool
    {
        if (!\is_scalar($identity) || !\array_key_exists(self::UID_FIELD, $record)) {
            return false;
        }
        $uid = $record[self::UID_FIELD];

        return $uid === null || (\is_scalar($uid) && (string)$uid !== (string)$identity);
    }

    /**
     * A record with `__identity` updates the row with this `uid`, without
     * looking it up first: if there is no such row, nothing is written, as
     * before 4.0.
     */
    protected function findExisting(Connection $connection, string $table, string $idField, array $conditions): ?string
    {
        if ($this->identity !== null) {
            return $this->identity;
        }

        return parent::findExisting($connection, $table, $idField, $conditions);
    }

    /**
     * Returns the name of the connection: `connection` of the configuration
     * or the connection of the table mapping of TYPO3.
     *
     * @param array<array-key, mixed> $configuration
     */
    protected function getConnectionName(array $configuration): string
    {
        $connection = $configuration[self::KEY_CONNECTION] ?? null;
        if (\is_string($connection) && $connection !== '') {
            return $connection;
        }
        return $this->typo3ConnectionProvider->getConnectionNameForTable((string)$configuration[self::KEY_TABLE]);
    }

    /**
     * Updates the row `__identity` and sets its `uid` to the one of the record
     * with the connection of TYPO3, as before 4.0. The core cannot change the
     * field it identifies a row by. The row is written in the transaction of
     * the current batch, at the position of the current `persist()` call:
     * only call it from `persist()`.
     *
     * @deprecated since 4.0, will be removed in 5.0
     * @param array<array-key, mixed> $record
     * @param array<array-key, mixed> $configuration
     */
    protected function changeUidWithFallback(array $record, mixed $identity, array $configuration): void
    {
        $this->assertValidRecord($record);
        DeprecationUtility::trigger(
            'Changing the uid of a row with "__identity" and another "uid" in a record for DataTargetDB is deprecated since 4.0 and will not be possible in 5.0.',
            DeprecationUtility::DATABASE_ISSUE_URL
        );
        /** @var string $connectionName */
        $connectionName = $configuration[self::KEY_CONNECTION];
        $connection = $this->connectionProvider->getConnection($connectionName);
        if (!isset($this->transactions[$connectionName])) {
            $connection->beginTransaction();
            $this->transactions[$connectionName] = $connection;
        }
        $connection->update((string)$configuration[self::KEY_TABLE], $record, [self::UID_FIELD => $identity]);
        $this->written[$this->position] = (string)$record[self::UID_FIELD];
    }

    /**
     * @param array<array-key, mixed> $record
     * @param array<array-key, mixed> $configuration
     * @return array<array-key, mixed>
     */
    protected function unsetKeys(array $record, array $configuration): array
    {
        if (!isset($configuration[self::FIELD_UNSET_KEYS])) {
            return $record;
        }
        $keys = GeneralUtility::trimExplode(',', (string)$configuration[self::FIELD_UNSET_KEYS], true);
        if (self::isUpdateOnlyMode($configuration)) {
            // the core needs them to find the row and leaves them out of the UPDATE
            $keys = array_diff($keys, [
                $configuration[self::KEY_ID_FIELD] ?? self::UID_FIELD,
                $configuration[self::KEY_TARGET_ID_FIELD] ?? null,
            ]);
        }
        foreach ($keys as $key) {
            unset($record[$key]);
        }

        return $record;
    }

    /**
     * Leaves out the fields that are not in `allowedFields` (list or
     * comma-separated string), if the option is set. `__identity` is kept
     * (see `ignoreIdentity`), and in mode `update-only` the fields that
     * identify the row (`idField`, `targetIdField`), which the core does not
     * write. The left out fields are reported in `persistAll()`.
     *
     * @param array<array-key, mixed> $record
     * @param array<array-key, mixed> $configuration
     * @return array<array-key, mixed>
     */
    private function withAllowedFields(array $record, array $configuration): array
    {
        if (!\array_key_exists('allowedFields', $configuration)) {
            return $record;
        }
        $allowed = self::allowedFields($configuration);
        $allowed[] = self::DEFAULT_IDENTITY_FIELD;
        if (self::isUpdateOnlyMode($configuration)) {
            $allowed[] = (string)($configuration[self::KEY_ID_FIELD] ?? self::UID_FIELD);
            if (isset($configuration[self::KEY_TARGET_ID_FIELD]) && \is_string($configuration[self::KEY_TARGET_ID_FIELD])) {
                $allowed[] = $configuration[self::KEY_TARGET_ID_FIELD];
            }
        }
        $table = (string)($configuration[self::KEY_TABLE] ?? '');
        $removed = false;
        foreach (array_keys($record) as $field) {
            if (\in_array((string)$field, $allowed, true)) {
                continue;
            }
            unset($record[$field]);
            $this->fieldsNotAllowed[$table]['fields'][(string)$field] = true;
            $removed = true;
        }
        if ($removed) {
            $this->fieldsNotAllowed[$table]['records'] = ($this->fieldsNotAllowed[$table]['records'] ?? 0) + 1;
        }

        return $record;
    }

    /**
     * Logs one notice per table with the fields that were left out by
     * `allowedFields` (message 1797200401)
     */
    private function reportFieldsNotAllowed(): void
    {
        foreach ($this->fieldsNotAllowed as $table => $report) {
            $this->logMessage(
                'Fields not written',
                \sprintf(
                    'The fields "%s" of %d record(s) are not in the option "allowedFields" of DataTargetDB and were not written to table "%s".',
                    implode('", "', array_keys($report['fields'])),
                    $report['records'],
                    $table
                ),
                Message::SEVERITY_NOTICE,
                1_797_200_401
            );
        }
        $this->fieldsNotAllowed = [];
    }

    /**
     * The fields of the option `allowedFields`; empty if the option is not
     * a list of names or a comma-separated string
     *
     * @param array<array-key, mixed> $configuration
     * @return list<string>
     */
    private static function allowedFields(array $configuration): array
    {
        $option = $configuration['allowedFields'] ?? null;
        if (\is_string($option)) {
            return GeneralUtility::trimExplode(',', $option, true);
        }
        if (!\is_array($option)) {
            return [];
        }
        $fields = [];
        foreach ($option as $field) {
            if (!\is_string($field) || trim($field) === '') {
                return [];
            }
            $fields[] = trim($field);
        }

        return $fields;
    }

    /**
     * @param array<array-key, mixed> $configuration
     */
    private static function isUpdateOnlyMode(array $configuration): bool
    {
        return ($configuration[self::KEY_MODE] ?? null) === self::MODE_UPDATE_ONLY;
    }

    /**
     * Removes values of `mode` other than those of the core. Earlier
     * versions showed e.g. `mode: insert` in examples, which had no effect.
     *
     * @param array<array-key, mixed> $configuration
     * @return array<array-key, mixed>
     */
    protected function withoutLegacyMode(array $configuration, bool $notify): array
    {
        if (!isset($configuration[self::KEY_MODE])
            || \in_array($configuration[self::KEY_MODE], [self::MODE_UPSERT, self::MODE_UPDATE_ONLY], true)
        ) {
            return $configuration;
        }
        if ($notify) {
            DeprecationUtility::trigger(
                'The option "mode" of DataTargetDB with values other than "upsert" and "update-only" has no effect'
                . ' and will not be accepted in 5.0. Remove it from the configuration.',
                DeprecationUtility::DATABASE_ISSUE_URL
            );
        }
        unset($configuration[self::KEY_MODE]);

        return $configuration;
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
