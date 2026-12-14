<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Tables that the components of the extension refuse to read or write (for
 * what is not covered, see "Protected tables" in the documentation).
 *
 * The protected tables are those of `DEFAULT_DENIED_TABLES` and those of
 * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`
 * (a list of names; a name ending with `*` is a prefix). The setting only
 * adds tables, it cannot remove one of the defaults.
 *
 * Names are compared case-insensitively, without surrounding white space and
 * quote characters; of a name with a schema (`schema.table`), every part is
 * checked. Values are split into names byte-wise; a value that cannot be
 * split is refused (fail closed).
 *
 * SQL fragments in task configuration (see `RawSqlOptions`) are only accepted
 * with `allowRawSql`, see `assertRawSqlAllowed()`.
 */
final class TableAccessCheck
{
    public const int ERROR_TABLE_PROTECTED = 1797200601;
    public const int ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE = 1797200602;
    public const int ERROR_RAW_SQL_NOT_ALLOWED = 1797200603;
    public const int ERROR_RAW_SQL_REFUSED = 1797200604;
    public const int ERROR_CLASS_NOT_FOUND = 1797200605;

    public const array DEFAULT_DENIED_TABLES = [
        'be_users',
        'be_groups',
        'be_sessions',
        'fe_sessions',
        'sys_registry',
        'sys_file_storage',
        'sys_filemounts',
        'sys_messenger_messages',
        'tx_scheduler_task',
        'tx_scheduler_task_group',
        // database cache tables of the core; further cache tables can be
        // added with `deniedTables`
        'cache_hash',
        'cache_hash_tags',
        'cache_pages',
        'cache_pages_tags',
        'cache_pagesection',
        'cache_pagesection_tags',
        'cache_rootline',
        'cache_rootline_tags',
        'cache_imagesizes',
        'cache_imagesizes_tags',
        'cache_treelist',
    ];

    /**
     * Top-level keys of a task that are only shown (backend module) and are
     * not searched for tables
     */
    public const array TASK_DISPLAY_KEYS = ['label', 'description'];

    /**
     * Arrays nested deeper are refused by the object graph walk (e.g. an
     * array that refers to itself)
     */
    private const int MAXIMUM_ARRAY_DEPTH = 64;

    /**
     * Identifiers in configuration values, e.g. in SQL fragments; split
     * byte-wise and at `$` (dollar quoting of PostgreSQL)
     */
    private const string TOKEN_PATTERN = '/[A-Za-z0-9_\x80-\xff]+/';

    /**
     * Returned for a value that cannot be split into tokens (fail closed)
     */
    private const string UNREADABLE_VALUE = '(value that cannot be read)';

    /**
     * Not allowed in raw SQL fragments: statement separator, comments and
     * the dollar quoting of PostgreSQL
     */
    private const array FORBIDDEN_SQL_SEQUENCES = [';', '--', '#', '/*', '*/', '$'];

    /**
     * Not allowed in raw SQL fragments as whole token (case-insensitive)
     */
    private const array FORBIDDEN_SQL_TOKENS = [
        'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile',
        'dumpfile', 'infile', 'copy', 'lo_import', 'lo_export', 'pg_read_file',
        'pg_read_binary_file', 'pg_ls_dir', 'pg_stat_file', 'information_schema',
        'performance_schema', 'mysql', 'sys', 'pg_catalog',
        // functions that take SQL text or change settings (PostgreSQL)
        'ts_stat', 'ts_rewrite', 'set_config',
        // files and extensions
        'pg_ls_waldir', 'pg_ls_logdir', 'pg_ls_tmpdir', 'load_extension',
    ];

    /**
     * A raw SQL fragment must not end within a literal or quoted identifier
     * of these quotes (a value of a record could continue it)
     */
    private const array QUOTES = ["'", '"', '`'];

    /**
     * Not allowed in raw SQL fragments as start of a token (case-insensitive)
     */
    private const array FORBIDDEN_SQL_TOKEN_PREFIXES = [
        'query_to_xml', 'table_to_xml', 'cursor_to_xml', 'database_to_xml',
        'schema_to_xml', 'dblink',
    ];

    private const string QUOTE_CHARACTERS = '`"\'[]';

    public function isDenied(string $table): bool
    {
        $name = $this->normalize($table);
        if ($name === '') {
            return false;
        }
        foreach (explode('.', $name) as $part) {
            $part = $this->normalize($part);
            if ($part !== '' && $this->isDeniedName($part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws InvalidConfigurationException if the table is protected
     */
    public function assertAllowed(string $table): void
    {
        if ($this->isDenied($table)) {
            throw new InvalidConfigurationException(
                sprintf(
                    'The table "%s" is protected: import and export tasks cannot read or write it.',
                    $table
                ),
                self::ERROR_TABLE_PROTECTED
            );
        }
    }

    /**
     * Returns the first protected table in the keys and string values of the
     * configuration (recursively), or null. Strings are split into
     * identifiers, so that names in SQL fragments are found as well.
     */
    public function findDeniedTable(mixed $configuration): ?string
    {
        if (\is_string($configuration)) {
            return $this->findDeniedToken($configuration);
        }
        if (!\is_array($configuration)) {
            return null;
        }
        foreach ($configuration as $key => $value) {
            if (\is_string($key)) {
                $table = $this->findDeniedToken($key);
                if ($table !== null) {
                    return $table;
                }
            }
            $table = $this->findDeniedTable($value);
            if ($table !== null) {
                return $table;
            }
        }

        return null;
    }

    /**
     * Returns the first protected table in the configuration of a task, see
     * `findDeniedTable()`; the display text of the task (`label`,
     * `description`) is not searched
     */
    public function findDeniedTableInTask(mixed $settings): ?string
    {
        if (\is_array($settings)) {
            $settings = array_diff_key($settings, array_flip(self::TASK_DISPLAY_KEYS));
        }

        return $this->findDeniedTable($settings);
    }

    /**
     * Refuses a domain object class that Extbase maps to a protected table,
     * and a class that does not exist. The name is canonicalised before the
     * lookup. An existing class that Extbase cannot map is not refused here;
     * Extbase cannot read or write it either.
     *
     * @throws InvalidConfigurationException if the table of the class is protected
     *                                       or the class does not exist
     */
    public function assertClassAllowed(string $className): void
    {
        $dataMapFactory = $this->dataMapFactory();
        $this->assertClassAllowedWith($dataMapFactory, $className);
        $this->assertRelationsAllowed($dataMapFactory, (new \ReflectionClass($className))->getName());
    }

    /**
     * Refuses a class with a relation that reaches a protected table, loaded
     * or not: related objects that are loaded later (lazy loading), e.g. by
     * an expression, are read from these tables. The child and relation
     * tables of the column maps of Extbase are followed recursively over the
     * related classes.
     *
     * @throws InvalidConfigurationException if a relation reaches a protected table
     */
    private function assertRelationsAllowed(?DataMapFactory $dataMapFactory, string $className): void
    {
        if ($dataMapFactory === null) {
            return;
        }
        // only for this call: a class is not remembered as allowed, a later
        // call checks it again
        $visited = [];
        $queue = [[$className, '']];
        while ($queue !== []) {
            [$class, $path] = array_shift($queue);
            if (isset($visited[$class])) {
                continue;
            }
            $visited[$class] = true;
            if (is_subclass_of($class, DomainObjectInterface::class)) {
                try {
                    $dataMap = $dataMapFactory->buildDataMap($class);
                } catch (\Throwable) {
                    $dataMap = null;
                }
                // the own table of a related class
                if ($dataMap !== null && $path !== '' && $this->isDenied($dataMap->tableName)) {
                    throw $this->relationException($className, rtrim($path, '.'), $dataMap->tableName);
                }
                foreach ($dataMap?->columnMaps ?? [] as $propertyName => $columnMap) {
                    foreach ([$columnMap->childTableName, $columnMap->relationTableName] as $table) {
                        if (\is_string($table) && $this->isDenied($table)) {
                            throw $this->relationException($className, $path . $propertyName, $table);
                        }
                    }
                }
            }
            // the declared classes of all properties, also of relations without
            // child table (type group without foreign_table) and of plain
            // classes, see `isWalkedClass()`
            foreach ($this->propertyNames($class) as $propertyName) {
                $childClass = $this->propertyClass($class, $propertyName);
                if ($childClass !== null && $this->isWalkedClass($childClass)) {
                    $queue[] = [$childClass, $path . $propertyName . '.'];
                }
            }
        }
    }

    /**
     * Domain objects, and plain classes of PHP code that are not part of
     * TYPO3 (e.g. the resources of FAL, which lead to services)
     */
    private function isWalkedClass(string $className): bool
    {
        try {
            if (!class_exists($className)) {
                return false;
            }
            if (is_subclass_of($className, DomainObjectInterface::class)) {
                return true;
            }

            return (new \ReflectionClass($className))->isUserDefined()
                && !str_starts_with($className, 'TYPO3\\CMS\\');
        } catch (\Throwable) {
            return false;
        }
    }

    private function relationException(string $className, string $propertyPath, string $table): InvalidConfigurationException
    {
        return new InvalidConfigurationException(
            sprintf(
                'The class "%s" refers with the property "%s" to the table "%s", which is protected: import and export tasks cannot read or write it.',
                $className,
                $propertyPath,
                $table
            ),
            self::ERROR_TABLE_PROTECTED
        );
    }

    /**
     * Refuses the domain object classes of the Extbase components (and the
     * classes of the repositories they find by name), see
     * `TableAccessCheck::assertClassAllowed()`
     *
     * @param array<array-key, mixed> $configuration
     * @throws InvalidConfigurationException if a class is refused
     */
    public function assertComponentClassesAllowed(string $className, array $configuration, string $subject): void
    {
        [$option, $repositoryClass] = match (true) {
            is_a($className, ArrayToDomainObject::class, true) => ['targetClass', null],
            is_a($className, DataTargetRepository::class, true) => [
                'targetClass',
                static fn(string $class): string => str_replace('Model', 'Repository', $class) . 'Repository',
            ],
            is_a($className, DataSourceDynamicRepository::class, true) => [
                'class',
                static fn(string $class): string => str_replace('\\Model\\', '\\Repository\\', $class . 'Repository'),
            ],
            default => [null, null],
        };
        $class = $option !== null ? ($configuration[$option] ?? null) : null;
        if (!\is_string($class) || $class === '') {
            return;
        }
        try {
            $this->assertClassAllowed($class);
            if ($repositoryClass !== null) {
                $this->assertRepositoryClassAllowed($repositoryClass($class));
            }
        } catch (InvalidConfigurationException $exception) {
            throw new InvalidConfigurationException(
                sprintf('%s, option "%s": %s', $subject, $option, $exception->getMessage()),
                $exception->getCode(),
                $exception
            );
        }
    }

    /**
     * Refuses a repository whose domain object class is refused by
     * `assertClassAllowed()`: the type the repository manages (`objectType`
     * of an Extbase repository), or the class that its name refers to
     *
     * @throws InvalidConfigurationException if the class of the repository is refused
     */
    public function assertRepositoryAllowed(object $repository): void
    {
        $objectType = null;
        if ($repository instanceof Repository) {
            $objectType = (fn(): mixed => $this->objectType ?? null)->call($repository);
        }
        $this->assertClassAllowed(
            \is_string($objectType) && $objectType !== ''
                ? $objectType
                : ClassNamingUtility::translateRepositoryNameToModelName($repository::class)
        );
    }

    /**
     * Refuses the class that a repository class name refers to (see
     * `assertRepositoryAllowed()`), if the repository class exists
     *
     * @throws InvalidConfigurationException if the class of the repository is refused
     */
    public function assertRepositoryClassAllowed(string $repositoryClassName): void
    {
        if (class_exists($repositoryClassName)) {
            $this->assertClassAllowed(ClassNamingUtility::translateRepositoryNameToModelName(ltrim($repositoryClassName, '\\')));
        }
    }

    /**
     * Refuses an object whose class, or the class of a related domain object,
     * is stored in a protected table, see `assertClassAllowed()`. Domain
     * objects, object storages and arrays in the properties are followed;
     * related objects that are not loaded yet (lazy loading) are not.
     *
     * @throws InvalidConfigurationException if the table of a class is protected
     */
    public function assertObjectGraphAllowed(object $object): void
    {
        $visited = [];
        $this->assertValueAllowed($object, $this->dataMapFactory(), $visited);
    }

    /**
     * @param array<int, true> $visited IDs of the objects that were checked
     */
    private function assertValueAllowed(mixed $value, ?DataMapFactory $dataMapFactory, array &$visited, int $depth = 0): void
    {
        if ($depth > self::MAXIMUM_ARRAY_DEPTH) {
            throw new InvalidConfigurationException(
                sprintf('The objects are nested deeper than %d arrays and cannot be checked.', self::MAXIMUM_ARRAY_DEPTH),
                self::ERROR_TABLE_PROTECTED
            );
        }
        if (\is_array($value)) {
            foreach ($value as $item) {
                $this->assertValueAllowed($item, $dataMapFactory, $visited, $depth + 1);
            }
            return;
        }
        if (!\is_object($value) || $value instanceof LazyLoadingProxy) {
            return;
        }
        $id = spl_object_id($value);
        if (isset($visited[$id])) {
            return;
        }
        $visited[$id] = true;
        if ($value instanceof LazyObjectStorage && !$value->isInitialized()) {
            return;
        }
        if ($value instanceof ObjectStorage) {
            foreach ($value->toArray() as $item) {
                $this->assertValueAllowed($item, $dataMapFactory, $visited);
            }
            return;
        }
        if ($value instanceof DomainObjectInterface) {
            $this->assertClassAllowedWith($dataMapFactory, $value::class);
            foreach ($value->_getProperties() as $property) {
                $this->assertValueAllowed($property, $dataMapFactory, $visited);
            }
        }
        // other objects are not walked: e.g. the resources of FAL lead to
        // services; the classes the property mapper can create are checked
        // with their declared types, see `assertClassAllowed()`
    }

    /**
     * Refuses a property path of a query (`author.group.title`) of which a
     * table on the path is protected: the table of the class, and the child
     * and relation tables of every property on the path, as the column maps of
     * Extbase name them. A path that Extbase cannot resolve is checked as far
     * as it can be resolved; Extbase cannot query it either.
     *
     * @throws InvalidConfigurationException if a table on the path is protected
     */
    public function assertPropertyPathAllowed(string $className, string $propertyPath): void
    {
        $dataMapFactory = $this->dataMapFactory();
        if ($dataMapFactory === null) {
            return;
        }
        $this->assertClassAllowedWith($dataMapFactory, $className);
        foreach (explode('.', $propertyPath) as $propertyName) {
            try {
                $columnMap = $dataMapFactory->buildDataMap($className)->getColumnMap($propertyName);
            } catch (\Throwable) {
                return;
            }
            if ($columnMap === null) {
                return;
            }
            foreach ([$columnMap->childTableName, $columnMap->relationTableName] as $table) {
                if (\is_string($table) && $this->isDenied($table)) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'The property path "%s" of the class "%s" refers to the table "%s", which is protected: import and export tasks cannot read or write it.',
                            $propertyPath,
                            $className,
                            $table
                        ),
                        self::ERROR_TABLE_PROTECTED
                    );
                }
            }
            $className = $this->propertyClass($className, $propertyName);
            if ($className === null) {
                return;
            }
        }
    }

    /**
     * @return list<string> the names of the properties of a class, as the
     *                      reflection of Extbase knows them
     */
    private function propertyNames(string $className): array
    {
        try {
            return array_map(
                'strval',
                array_keys(GeneralUtility::makeInstance(ReflectionService::class)->getClassSchema($className)->getProperties())
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The class of a property (of the items of a collection), as
     * `DataMapper::getType()` determines it, or null
     */
    private function propertyClass(string $className, string $propertyName): ?string
    {
        try {
            $type = GeneralUtility::makeInstance(ReflectionService::class)
                ->getClassSchema($className)
                ->getProperty($propertyName)
                ->getPrimaryType();
        } catch (\Throwable) {
            return null;
        }
        if ($type === null) {
            return null;
        }
        if ($type->isCollection() && $type->getCollectionValueTypes() !== []) {
            $type = $type->getCollectionValueTypes()[0];
        }

        return $type->getClassName();
    }

    /**
     * Whether SQL fragments in task configuration are accepted:
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']`
     * must be `true` (not only a value that PHP casts to true)
     */
    public function isRawSqlAllowed(): bool
    {
        return ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] ?? null) === true;
    }

    /**
     * Refuses the raw SQL options that are set (not empty), unless raw SQL is
     * allowed (`isRawSqlAllowed()`). If it is allowed, refuses a fragment
     * that contains a statement separator, a comment, a Unicode-escaped
     * identifier (`U&"..."`), a forbidden keyword or function, or a protected
     * table. These checks are a safety net, not a complete protection.
     *
     * Strings in arrays are checked as well; an expression that is evaluated
     * later counts as set, its result is checked at the execution point.
     *
     * @param array<string, mixed> $options raw SQL options: option path => value
     * @param string $subject what the options belong to, e.g. 'The configuration of DeleteFromTable'
     * @throws InvalidConfigurationException if a raw SQL option is refused
     */
    public function assertRawSqlAllowed(array $options, string $subject): void
    {
        $options = array_filter($options, static fn(mixed $value): bool => !empty($value));
        if ($options === []) {
            return;
        }
        if (!$this->isRawSqlAllowed()) {
            throw new InvalidConfigurationException(
                sprintf(
                    '%s sets the option(s) "%s", which pass SQL to the database. SQL in task configuration is only accepted if $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'allowRawSql\'] is true.',
                    $subject,
                    implode('", "', array_keys($options))
                ),
                self::ERROR_RAW_SQL_NOT_ALLOWED
            );
        }
        foreach ($this->rawSqlFragments($options) as $option => $value) {
            $forbidden = $this->findForbiddenSql($value);
            if ($forbidden !== null) {
                throw new InvalidConfigurationException(
                    sprintf(
                        '%s: the option "%s" contains "%s", which is not accepted in SQL of task configuration.',
                        $subject,
                        $option,
                        $forbidden
                    ),
                    self::ERROR_RAW_SQL_REFUSED
                );
            }
            $this->assertConfigurationAllowed($value, sprintf('%s: the option "%s"', $subject, $option));
        }
    }

    /**
     * The strings of raw SQL options, also in arrays (e.g. a value that a
     * component casts or reads from a nested key); an expression is skipped,
     * its result is checked after it was evaluated
     *
     * @param array<array-key, mixed> $options
     * @return array<string, string> option path => fragment
     */
    private function rawSqlFragments(array $options, string $prefix = ''): array
    {
        $fragments = [];
        foreach ($options as $option => $value) {
            $path = $prefix . $option;
            if (\is_array($value)) {
                if (!isset($value['expression'])) {
                    $fragments += $this->rawSqlFragments($value, $path . '.');
                }
            } elseif (\is_scalar($value)) {
                $fragments[$path] = (string)$value;
            }
        }

        return $fragments;
    }

    private function dataMapFactory(): ?DataMapFactory
    {
        try {
            return GeneralUtility::makeInstance(DataMapFactory::class);
        } catch (\Throwable) {
            // e.g. without the container of TYPO3
            return null;
        }
    }

    /**
     * @throws InvalidConfigurationException if the table of the class is protected
     */
    private function assertClassAllowedWith(?DataMapFactory $dataMapFactory, string $className): void
    {
        if (!class_exists($className) && !interface_exists($className)) {
            throw new InvalidConfigurationException(
                sprintf('The class "%s" does not exist, so its table cannot be checked.', $className),
                self::ERROR_CLASS_NOT_FOUND
            );
        }
        // the name as declared, e.g. for a name in other case
        $className = (new \ReflectionClass($className))->getName();
        if ($dataMapFactory === null) {
            return;
        }
        try {
            $table = $dataMapFactory->buildDataMap($className)->getTableName();
        } catch (\Throwable) {
            return;
        }
        if ($this->isDenied($table)) {
            throw new InvalidConfigurationException(
                sprintf(
                    'The class "%s" is stored in the table "%s", which is protected: import and export tasks cannot read or write it.',
                    $className,
                    $table
                ),
                self::ERROR_TABLE_PROTECTED
            );
        }
    }

    /**
     * @param string $subject what the configuration belongs to, e.g. 'The configuration of task "news"'
     * @throws InvalidConfigurationException if the configuration refers to a protected table
     */
    public function assertConfigurationAllowed(mixed $configuration, string $subject = 'The configuration'): void
    {
        $table = $this->findDeniedTable($configuration);
        if ($table !== null) {
            throw new InvalidConfigurationException(
                sprintf(
                    '%s refers to the table "%s", which is protected: import and export tasks cannot read or write it.',
                    $subject,
                    $table
                ),
                self::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE
            );
        }
    }

    private function findDeniedToken(string $value): ?string
    {
        $tokens = $this->tokens($value);
        if ($tokens === null) {
            // fail closed: a value that cannot be split is refused
            return self::UNREADABLE_VALUE;
        }
        foreach ($tokens as $token) {
            if ($this->isDeniedName(strtolower($token))) {
                return $token;
            }
        }

        return null;
    }

    /**
     * The identifier tokens of a value, byte-wise (bytes from 0x80 are part
     * of a token, so that invalid UTF-8 cannot break the split); null if the
     * value cannot be split
     *
     * @return list<string>|null
     */
    private function tokens(string $value): ?array
    {
        if (preg_match_all(self::TOKEN_PATTERN, $value, $matches) === false) {
            return null;
        }

        return $matches[0];
    }

    /**
     * The quote of the literal or quoted identifier in which the fragment
     * ends, or null if it ends outside of them. A doubled quote within is an
     * escaped quote; backslashes are refused before.
     */
    private function openQuoteAtTheEnd(string $fragment): ?string
    {
        $open = null;
        $length = \strlen($fragment);
        for ($i = 0; $i < $length; $i++) {
            $character = $fragment[$i];
            if ($open === null) {
                if (\in_array($character, self::QUOTES, true)) {
                    $open = $character;
                }
            } elseif ($character === $open) {
                if ($i + 1 < $length && $fragment[$i + 1] === $open) {
                    $i++;
                } else {
                    $open = null;
                }
            }
        }

        return $open;
    }

    /**
     * @param string $fragment raw SQL fragment
     * @return string|null what is not allowed in the fragment, or null
     */
    private function findForbiddenSql(string $fragment): ?string
    {
        if (str_contains($fragment, '\\')) {
            return '\\';
        }
        $openQuote = $this->openQuoteAtTheEnd($fragment);
        if ($openQuote !== null) {
            return $openQuote;
        }
        foreach (self::FORBIDDEN_SQL_SEQUENCES as $sequence) {
            if (str_contains($fragment, $sequence)) {
                return $sequence;
            }
        }
        $unicodeIdentifier = preg_match('/U&[\'"]/i', $fragment);
        if ($unicodeIdentifier === false) {
            return self::UNREADABLE_VALUE;
        }
        if ($unicodeIdentifier === 1) {
            return 'U&';
        }
        $tokens = $this->tokens($fragment);
        if ($tokens === null) {
            return self::UNREADABLE_VALUE;
        }
        foreach ($tokens as $token) {
            $token = strtolower($token);
            if (\in_array($token, self::FORBIDDEN_SQL_TOKENS, true)) {
                return $token;
            }
            foreach (self::FORBIDDEN_SQL_TOKEN_PREFIXES as $prefix) {
                if (str_starts_with($token, $prefix)) {
                    return $token;
                }
            }
        }

        return null;
    }

    /**
     * @param string $name normalized name of a table (lower case)
     */
    private function isDeniedName(string $name): bool
    {
        if (\in_array($name, self::DEFAULT_DENIED_TABLES, true)) {
            return true;
        }
        foreach ($this->configuredEntries() as $entry) {
            if (str_ends_with($entry, '*')) {
                $prefix = substr($entry, 0, -1);
                if ($prefix !== '' && str_starts_with($name, $prefix)) {
                    return true;
                }
                continue;
            }
            if ($name === $entry) {
                return true;
            }
        }

        return false;
    }

    /**
     * The entries of the setting `deniedTables`, normalized; read on each call
     *
     * @return list<string>
     */
    private function configuredEntries(): array
    {
        $configured = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] ?? [];
        if (!\is_array($configured)) {
            return [];
        }
        $entries = [];
        foreach ($configured as $entry) {
            if (!\is_string($entry)) {
                continue;
            }
            $entry = $this->normalize($entry);
            if ($entry !== '') {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Lower case, without surrounding white space and quote characters
     */
    private function normalize(string $name): string
    {
        return strtolower(trim(trim(trim($name), self::QUOTE_CHARACTERS)));
    }
}
