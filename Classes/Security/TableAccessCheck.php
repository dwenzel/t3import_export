<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\RenderContent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnexpectedTypeException;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Tells whether a database table is protected. The database components of
 * this extension do not read or write protected tables (TypoScript content
 * objects are not covered, see the documentation).
 *
 * Default: the tables in DEFAULT_DENIED_TABLES. More tables (exact names or
 * prefixes ending with `*`) can be added with
 * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`.
 * Entries of this list are added to the defaults, they cannot remove one.
 */
final class TableAccessCheck
{
    /**
     * Error: a component is to read or write a protected table
     */
    public const ERROR_TABLE_DENIED = 1795400801;

    /**
     * Error: the configuration of a task uses a protected table
     */
    public const ERROR_CONFIGURATION_DENIED = 1795400802;

    /**
     * Error: the configuration of a task contains SQL, but SQL is not allowed
     */
    public const ERROR_CONFIGURATION_RAW_SQL = 1795400803;

    /**
     * Error: a component is to run SQL of its configuration, but SQL is not allowed
     */
    public const ERROR_RAW_SQL_NOT_ALLOWED = 1795400804;

    /**
     * Error: SQL of the configuration contains a part which is not allowed
     */
    public const ERROR_RAW_SQL_DENIED = 1795400805;

    /**
     * Options whose value reaches the database as SQL text, by component
     * class (subclasses included). Paths below `config`.
     */
    public const RAW_SQL_OPTIONS = [
        DataSourceDB::class => ['where', 'condition', 'join/condition'],
        LookUpDB::class => ['select/where', 'select/condition', 'select/join/condition', 'select/leftJoin/condition'],
        DeleteFromTable::class => ['where'],
        UpdateTable::class => ['where'],
    ];

    /**
     * Words which are not allowed in SQL of the configuration (whole words,
     * case-insensitive)
     */
    public const RAW_SQL_DENIED_WORDS = [
        'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile',
        'dumpfile', 'infile', 'copy', 'lo_import', 'lo_export', 'pg_read_file',
        'pg_read_binary_file', 'pg_ls_dir', 'pg_stat_file', 'information_schema',
        'performance_schema', 'mysql', 'sys', 'pg_catalog', 'ts_stat', 'ts_rewrite',
        'pg_ls_waldir', 'pg_ls_logdir', 'pg_ls_tmpdir', 'load_extension',
    ];

    /**
     * Beginnings of words which are not allowed in SQL of the configuration
     */
    public const RAW_SQL_DENIED_WORD_PREFIXES = [
        'query_to_xml', 'table_to_xml', 'cursor_to_xml', 'database_to_xml',
        'schema_to_xml', 'dblink',
    ];

    /**
     * Comments, statement separators, escape characters and dollar quoting
     */
    public const RAW_SQL_DENIED_CHARACTERS = [';', '--', '#', '/*', '*/', '\\', '$'];

    /**
     * Quote characters which must be balanced in SQL of the configuration,
     * so that values of records which are added to it stay in their literals
     */
    public const RAW_SQL_QUOTE_CHARACTERS = ["'", '"', '`'];

    /**
     * Error: a class of the configuration cannot be resolved
     */
    public const ERROR_CLASS_NOT_RESOLVED = 1795400806;

    /**
     * Error: TypoScript of the configuration reads the database with getData `DB:`
     */
    public const ERROR_GETDATA_DB = 1795400807;

    /**
     * All codes of refusals by this check
     */
    public const REFUSAL_CODES = [
        self::ERROR_TABLE_DENIED,
        self::ERROR_CONFIGURATION_DENIED,
        self::ERROR_CONFIGURATION_RAW_SQL,
        self::ERROR_RAW_SQL_NOT_ALLOWED,
        self::ERROR_RAW_SQL_DENIED,
        self::ERROR_CLASS_NOT_RESOLVED,
        self::ERROR_GETDATA_DB,
    ];

    private const COMPONENT_LISTS = [
        'initializers', 'preProcessors', 'converters', 'postProcessors', 'finishers',
    ];

    public const DEFAULT_DENIED_TABLES = [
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
     * Byte-wise: also works for values which are not valid UTF-8
     */
    private const IDENTIFIER_PATTERN = '/[A-Za-z0-9_$\x80-\xff]+/';

    /**
     * Nesting depth up to which object graphs are checked
     */
    private const MAX_GRAPH_DEPTH = 64;

    /**
     * Returned by findDeniedTable() if a value cannot be split into words
     */
    public const UNREADABLE_VALUE = '(unreadable value)';

    private const QUOTE_CHARACTERS = '`"\'[]';

    /**
     * Tells whether the table is protected. Quotes around the name are
     * ignored; for `schema.table` every part is checked. Case-insensitive.
     */
    public function isDenied(string $table): bool
    {
        $name = $this->trimQuotes($table);
        if ($name === '') {
            return false;
        }
        $parts = str_contains($name, '.') ? explode('.', $name) : [$name];
        [$tables, $prefixes] = $this->getDeniedTablesAndPrefixes();
        foreach ($parts as $part) {
            $part = strtolower($this->trimQuotes($part));
            if ($part === '') {
                continue;
            }
            if (isset($tables[$part])) {
                return true;
            }
            foreach ($prefixes as $prefix) {
                if (str_starts_with($part, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @throws InvalidConfigurationException if the table is protected
     */
    public function assertAllowed(string $table): void
    {
        if (!$this->isDenied($table)) {
            return;
        }

        throw new InvalidConfigurationException(
            sprintf(
                'The table "%s" is protected. It cannot be read or written by t3import_export.',
                $this->trimQuotes($table)
            ),
            self::ERROR_TABLE_DENIED
        );
    }

    /**
     * Searches all keys and all string values of the configuration
     * (recursively) for names of protected tables. Each string is split into
     * identifiers, so names in SQL fragments are found too.
     *
     * @return string|null the first protected table name found, null if none
     */
    public function findDeniedTable(mixed $configuration): ?string
    {
        if (is_string($configuration)) {
            return $this->findDeniedTableInString($configuration);
        }
        if (!is_array($configuration)) {
            return null;
        }
        foreach ($configuration as $key => $value) {
            if (is_string($key)) {
                $deniedTable = $this->findDeniedTableInString($key);
                if ($deniedTable !== null) {
                    return $deniedTable;
                }
            }
            $deniedTable = $this->findDeniedTable($value);
            if ($deniedTable !== null) {
                return $deniedTable;
            }
        }

        return null;
    }

    /**
     * Refuses a domain object if it or a related domain object (properties,
     * object storages and arrays, recursively) is stored in a protected
     * table. Lazy objects which are not loaded yet are skipped.
     *
     * @throws InvalidConfigurationException
     */
    public function assertDomainObjectGraphAllowed(object $object): void
    {
        $visited = [];
        $this->assertGraphValueAllowed($object, $visited, 0);
    }

    /**
     * Walks domain objects, object storages and arrays only. Other objects
     * (e.g. FAL resources, which reach services) are not entered.
     *
     * @param array<int, true> $visited ids of the objects checked already
     */
    private function assertGraphValueAllowed(mixed $value, array &$visited, int $depth): void
    {
        if ($depth > self::MAX_GRAPH_DEPTH) {
            // fail closed, e.g. for arrays which reference themselves
            throw new InvalidConfigurationException(
                'The object graph is nested too deeply to be checked for protected tables.',
                self::ERROR_TABLE_DENIED
            );
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->assertGraphValueAllowed($item, $visited, $depth + 1);
            }
            return;
        }
        if (!is_object($value) || $value instanceof LazyLoadingProxy) {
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
                $this->assertGraphValueAllowed($item, $visited, $depth + 1);
            }
            return;
        }
        if (!$value instanceof DomainObjectInterface) {
            return;
        }
        $this->assertAllowed(
            GeneralUtility::makeInstance(DataMapFactory::class)
                ->buildDataMap($value::class)
                ->getTableName()
        );
        foreach ($value->_getProperties() as $property) {
            $this->assertGraphValueAllowed($property, $visited, $depth + 1);
        }
    }

    private function findDeniedTableInString(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $tokens = $this->tokenize($value);
        if ($tokens === null) {
            // fail closed
            return self::UNREADABLE_VALUE;
        }
        foreach ($tokens as $token) {
            if ($this->isDeniedToken($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * @return list<string>|null null if the value cannot be split
     */
    private function tokenize(string $value): ?array
    {
        if (@preg_match_all(self::IDENTIFIER_PATTERN, $value, $matches) === false) {
            return null;
        }

        return $matches[0];
    }

    /**
     * Tells whether SQL of the configuration may be run:
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']`
     * must be `true` (boolean). Default: not allowed.
     */
    public function isRawSqlAllowed(): bool
    {
        return ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] ?? false) === true;
    }

    /**
     * Refuses SQL of an option unless SQL is allowed. Empty values are
     * accepted. With SQL allowed, every string of the value is checked
     * (@see assertRawSqlFragmentAllowed()).
     *
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlAllowed(string $option, mixed $value): void
    {
        $this->assertRawSqlEnabled($option, $value);
        foreach ($this->getRawSqlFragments($value) as $fragment) {
            $this->assertRawSqlFragmentAllowed($option, $fragment);
        }
    }

    /**
     * Refuses a non-empty value unless SQL is allowed. The value itself is
     * not checked.
     *
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlEnabled(string $option, mixed $value): void
    {
        if ($this->isEmptyValue($value) || $this->isRawSqlAllowed()) {
            return;
        }

        throw new InvalidConfigurationException(
            sprintf(
                'The option "%s" contains SQL. SQL in the configuration is only run with $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'allowRawSql\'] = true.',
                $option
            ),
            self::ERROR_RAW_SQL_NOT_ALLOWED
        );
    }

    /**
     * Checks SQL of the configuration (SQL must be allowed). This is a safety
     * net, not a complete protection: refuses comments, statement separators,
     * Unicode escaped identifiers, the words in RAW_SQL_DENIED_WORDS and
     * RAW_SQL_DENIED_WORD_PREFIXES and protected tables.
     *
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlFragmentAllowed(string $option, string $fragment): void
    {
        $problem = $this->findRawSqlProblem($fragment);
        if ($problem === null) {
            return;
        }
        if ($this->isDeniedToken($problem)) {
            foreach (explode('$', $problem) as $part) {
                $this->assertAllowed($part);
            }
        }

        throw new InvalidConfigurationException(
            sprintf('The SQL of the option "%s" contains "%s", which is not allowed.', $option, $problem),
            self::ERROR_RAW_SQL_DENIED
        );
    }

    /**
     * Options of the task configuration which contain SQL
     * (@see RAW_SQL_OPTIONS), with their values. Empty options are left out.
     *
     * @return array<string, mixed> path in the task configuration => value
     */
    public function findRawSqlOptions(array $taskSettings): array
    {
        $options = [];
        foreach ($this->getComponents($taskSettings) as $path => [$componentSettings, $class]) {
            if (!is_array($componentSettings['config'] ?? null)) {
                continue;
            }
            foreach (self::RAW_SQL_OPTIONS as $componentClass => $optionPaths) {
                if (!is_a($class, $componentClass, true)) {
                    continue;
                }
                foreach ($optionPaths as $optionPath) {
                    $value = $componentSettings['config'];
                    foreach (explode('/', $optionPath) as $segment) {
                        $value = is_array($value) ? ($value[$segment] ?? null) : null;
                    }
                    if (!$this->isEmptyValue($value)) {
                        $options[$path . '.config.' . str_replace('/', '.', $optionPath)] = $value;
                    }
                }
            }
        }

        return $options;
    }

    /**
     * Checks the parts of the task configuration which the scan for table
     * names cannot see: the Extbase classes of `ArrayToDomainObject`
     * (`config.targetClass`), `DataTargetRepository` (`object.class`) and
     * `DataSourceDynamicRepository` (`config.class` and its repository), and
     * getData `DB:` and `insertData` in TypoScript of `DataSourceDB`,
     * `RenderContent` (`config.fields`) and `config.disable` of all components.
     *
     * @throws InvalidConfigurationException
     */
    public function assertComponentConfigurationAllowed(array $taskSettings): void
    {
        foreach ($this->getComponents($taskSettings) as $path => [$componentSettings, $class]) {
            $config = $componentSettings['config'] ?? null;
            if (is_a($class, ArrayToDomainObject::class, true) && isset($config['targetClass'])) {
                $this->assertClassAllowed((string)$config['targetClass']);
            }
            if (is_a($class, DataTargetRepository::class, true) && isset($componentSettings['object']['class'])) {
                $this->assertClassAllowed((string)$componentSettings['object']['class']);
            }
            if (is_a($class, DataSourceDynamicRepository::class, true) && isset($config['class'])) {
                $this->assertRepositoryEntityClassAllowed((string)$config['class']);
            }
            if (is_a($class, DataSourceDB::class, true) && is_array($config)) {
                foreach ($config as $key => $value) {
                    if (is_array($value) && isset($value['_typoScriptNodeValue'])) {
                        $this->assertNoDatabaseGetData($path . '.config.' . $key, $value);
                    }
                }
            }
            if (is_a($class, RenderContent::class, true) && isset($config['fields'])) {
                $this->assertNoDatabaseGetData($path . '.config.fields', $config['fields']);
            }
            if (is_array($config) && is_array($config['disable'] ?? null)) {
                $this->assertNoDatabaseGetData($path . '.config.disable', $config['disable']);
            }
        }
    }

    /**
     * Components of the task configuration with their class
     *
     * @return array<string, array{0: array, 1: class-string|string}> path => [settings, class]
     */
    private function getComponents(array $taskSettings): array
    {
        $components = [];
        $defaults = ['source' => DataSourceDB::class, 'target' => DataTargetRepository::class];
        foreach ($defaults as $key => $defaultClass) {
            if (isset($taskSettings[$key]) && is_array($taskSettings[$key])) {
                $components[$key] = [$taskSettings[$key], $taskSettings[$key]['class'] ?? $defaultClass];
            }
        }
        foreach (self::COMPONENT_LISTS as $list) {
            if (!isset($taskSettings[$list]) || !is_array($taskSettings[$list])) {
                continue;
            }
            foreach ($taskSettings[$list] as $key => $componentSettings) {
                if (is_array($componentSettings)) {
                    $components[$list . '.' . $key] = [$componentSettings, $componentSettings['class'] ?? ''];
                }
            }
        }
        foreach ($components as $path => [$componentSettings, $class]) {
            $components[$path][1] = is_string($class) ? ltrim(trim($class), '\\') : '';
        }

        return $components;
    }

    /**
     * The SQL fragments of a value: the value itself if it is a string, else
     * `table` (join condition `condition.table`) and the conditions of a
     * `where` of LookUpDB (`<operator>.condition` and `IN.field`). Other values (e.g. TypoScript objects which are not
     * rendered yet) are checked after rendering.
     *
     * @return list<string>
     */
    public function getRawSqlFragments(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }
        if (!is_array($value)) {
            return [];
        }
        $fragments = [];
        // join condition in the form `condition.table` (@see AbstractTemplateQuery::buildJoin())
        if (is_string($value['table'] ?? null)) {
            $fragments[] = $value['table'];
        }
        foreach ($value as $operator => $operatorConfiguration) {
            if (!is_array($operatorConfiguration)) {
                continue;
            }
            if (is_string($operatorConfiguration['condition'] ?? null)) {
                $fragments[] = $operatorConfiguration['condition'];
            }
            if ($operator === 'IN' && is_string($operatorConfiguration['field'] ?? null)) {
                $fragments[] = $operatorConfiguration['field'];
            }
        }

        return $fragments;
    }

    /**
     * A token or one of its parts between `$` (dollar quoting) is a protected table
     */
    private function isDeniedToken(string $token): bool
    {
        foreach (explode('$', $token) as $part) {
            if ($this->isDenied($part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the quote character of the literal (or quoted identifier) in
     * which the fragment ends, or null if it ends outside of any. A doubled
     * quote inside a literal is an escaped quote.
     */
    private function findOpenQuote(string $fragment): ?string
    {
        $open = null;
        $length = strlen($fragment);
        for ($i = 0; $i < $length; $i++) {
            $character = $fragment[$i];
            if ($open === null) {
                if (in_array($character, self::RAW_SQL_QUOTE_CHARACTERS, true)) {
                    $open = $character;
                }
                continue;
            }
            if ($character !== $open) {
                continue;
            }
            if ($i + 1 < $length && $fragment[$i + 1] === $open) {
                $i++;
                continue;
            }
            $open = null;
        }

        return $open;
    }

    private function findRawSqlProblem(string $fragment): ?string
    {
        foreach (self::RAW_SQL_DENIED_CHARACTERS as $characters) {
            if (str_contains($fragment, $characters)) {
                return $characters;
            }
        }
        $openQuote = $this->findOpenQuote($fragment);
        if ($openQuote !== null) {
            return 'unbalanced ' . $openQuote;
        }
        $result = @preg_match('/u&\s*["\']/i', $fragment);
        if ($result !== 0) {
            // also fail closed if the expression fails
            return 'U&';
        }
        $tokens = $this->tokenize($fragment);
        if ($tokens === null) {
            return self::UNREADABLE_VALUE;
        }
        foreach ($tokens as $token) {
            $word = strtolower($token);
            if (in_array($word, self::RAW_SQL_DENIED_WORDS, true)) {
                return $token;
            }
            foreach (self::RAW_SQL_DENIED_WORD_PREFIXES as $prefix) {
                if (str_starts_with($word, $prefix)) {
                    return $token;
                }
            }
            if ($this->isDeniedToken($token)) {
                return $token;
            }
        }

        return null;
    }

    private function isEmptyValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [] || (is_string($value) && trim($value) === '');
    }

    /**
     * Refuses an Extbase property path (`a.b.c`) of the class if a table on
     * the path is protected. The path is resolved through the column maps.
     *
     * @throws InvalidConfigurationException
     */
    public function assertPropertyPathAllowed(string $className, string $propertyPath): void
    {
        $dataMapFactory = GeneralUtility::makeInstance(DataMapFactory::class);
        $this->assertAllowed($dataMapFactory->buildDataMap($className)->getTableName());
        $segments = explode('.', $propertyPath);
        $last = count($segments) - 1;
        foreach ($segments as $index => $propertyName) {
            $columnMap = $dataMapFactory->buildDataMap($className)->getColumnMap($propertyName);
            if ($columnMap === null) {
                return;
            }
            foreach ([$columnMap->getChildTableName(), $columnMap->getRelationTableName()] as $table) {
                if (is_string($table) && $table !== '') {
                    $this->assertAllowed($table);
                }
            }
            if ($index === $last) {
                return;
            }
            try {
                $className = (string)GeneralUtility::makeInstance(DataMapper::class)->getType($className, $propertyName);
            } catch (UnexpectedTypeException) {
                // Extbase cannot resolve the path either
                return;
            }
            if (!class_exists($className)) {
                return;
            }
            $this->assertAllowed($dataMapFactory->buildDataMap($className)->getTableName());
        }
    }

    /**
     * Resolves a class name of the configuration and refuses it if Extbase
     * stores it in a protected table, or if a relation which can be reached
     * from it (loaded or lazy) points to a protected table. Classes which do
     * not exist are refused.
     *
     * @return class-string the class name as declared
     * @throws InvalidConfigurationException
     */
    public function assertClassAllowed(string $className): string
    {
        $className = ltrim(trim($className), '\\');
        if ($className === '' || !class_exists($className)) {
            throw new InvalidConfigurationException(
                sprintf('The class "%s" cannot be resolved.', $className),
                self::ERROR_CLASS_NOT_RESOLVED
            );
        }
        $className = (new \ReflectionClass($className))->getName();
        $this->assertAllowed(
            GeneralUtility::makeInstance(DataMapFactory::class)->buildDataMap($className)->getTableName()
        );
        $visited = [];
        $this->assertRelationsAllowed($className, $visited);

        return $className;
    }

    /**
     * Refuses a domain model if one of its relations (child table, MM table or
     * the table of a related model; recursive) is a protected table
     *
     * @param array<string, true> $visited classes checked already
     * @throws InvalidConfigurationException
     */
    private function assertRelationsAllowed(string $className, array &$visited): void
    {
        if (isset($visited[$className])) {
            return;
        }
        $visited[$className] = true;
        $dataMapFactory = GeneralUtility::makeInstance(DataMapFactory::class);
        // plain classes have no data map; their property types are walked
        $dataMap = is_a($className, DomainObjectInterface::class, true)
            ? $dataMapFactory->buildDataMap($className)
            : null;
        try {
            $properties = GeneralUtility::makeInstance(ReflectionService::class)
                ->getClassSchema($className)
                ->getProperties();
        } catch (\Throwable) {
            // types which cannot be resolved are unknown and skipped
            return;
        }
        foreach ($properties as $propertyName => $property) {
            $columnMap = $dataMap?->getColumnMap((string)$propertyName);
            if ($columnMap !== null) {
                foreach ([$columnMap->getChildTableName(), $columnMap->getRelationTableName()] as $table) {
                    if (is_string($table) && $table !== '') {
                        $this->assertAllowed($table);
                    }
                }
            }
            foreach ([$property->getType(), $property->getElementType()] as $type) {
                if (is_string($type) && is_a($type, DomainObjectInterface::class, true)) {
                    $this->assertAllowed($dataMapFactory->buildDataMap($type)->getTableName());
                    $this->assertRelationsAllowed(ltrim($type, '\\'), $visited);
                } elseif ($this->isPlainRelatedClass($type)) {
                    $this->assertRelationsAllowed(ltrim($type, '\\'), $visited);
                }
            }
        }
    }

    /**
     * A user-defined class (not a domain object and not an Extbase storage or
     * proxy) whose properties are walked for relations
     */
    private function isPlainRelatedClass(mixed $type): bool
    {
        // plain core classes (e.g. FAL resources) are not walked
        if (!is_string($type) || $type === '' || str_starts_with(ltrim($type, '\\'), 'TYPO3\\CMS\\')
            || !class_exists($type)
            || is_a($type, DomainObjectInterface::class, true)
            || is_a($type, ObjectStorage::class, true)
            || is_a($type, LazyLoadingProxy::class, true)
        ) {
            return false;
        }

        return (new \ReflectionClass($type))->isUserDefined();
    }

    /**
     * Checks the entity class of DataSourceDynamicRepository and the model of
     * the repository which is derived from it (`<class>Repository` with
     * `\Model\` replaced by `\Repository\`), before the repository is created.
     *
     * @return class-string the model class of the repository
     * @throws InvalidConfigurationException
     */
    public function assertRepositoryEntityClassAllowed(string $entityClassName): string
    {
        $entityClassName = $this->assertClassAllowed($entityClassName);
        $repositoryClassName = str_replace('\\Model\\', '\\Repository\\', $entityClassName . 'Repository');
        if (!class_exists($repositoryClassName)) {
            throw new InvalidConfigurationException(
                sprintf('The repository "%s" cannot be resolved.', $repositoryClassName),
                self::ERROR_CLASS_NOT_RESOLVED
            );
        }
        return $this->assertClassAllowed(
            ClassNamingUtility::translateRepositoryNameToModelName(
                (new \ReflectionClass($repositoryClassName))->getName()
            )
        );
    }

    /**
     * Refuses properties of the class whose type (or element type) is a
     * domain object stored in a protected table, before records are mapped
     * to the class. Unknown properties are skipped.
     *
     * @param array<int|string, mixed> $propertyNames
     * @throws InvalidConfigurationException
     */
    public function assertPropertyTypesAllowed(string $className, array $propertyNames): void
    {
        try {
            $classSchema = GeneralUtility::makeInstance(ReflectionService::class)->getClassSchema($className);
        } catch (\Throwable) {
            // types which cannot be resolved are unknown and skipped
            return;
        }
        foreach ($propertyNames as $propertyName) {
            if (!is_string($propertyName) || !$classSchema->hasProperty($propertyName)) {
                continue;
            }
            $property = $classSchema->getProperty($propertyName);
            foreach ([$property->getType(), $property->getElementType()] as $type) {
                if (is_string($type) && is_a($type, DomainObjectInterface::class, true)) {
                    $this->assertClassAllowed($type);
                } elseif ($this->isPlainRelatedClass($type)) {
                    $visited = [];
                    $this->assertRelationsAllowed(ltrim($type, '\\'), $visited);
                }
            }
        }
    }

    /**
     * Refuses TypoScript which reads the database with getData `DB:` (also
     * in `data` and `dataWrap`, case-insensitive) or which uses `insertData`
     * (`{DB:...}` can be assembled while rendering). Properties of `data`,
     * `dataWrap` and `insertData` (stdWrap of these, e.g. `data.wrap`) are
     * not accepted either. Checked on the configuration before it is rendered.
     *
     * @throws InvalidConfigurationException
     */
    public function assertNoDatabaseGetData(string $option, mixed $typoScript): void
    {
        if (is_array($typoScript)) {
            foreach ($typoScript as $key => $value) {
                $property = is_string($key) ? rtrim(strtolower(trim($key)), '.') : '';
                // `data.wrap = D|...` or `insertData.wrap = 1` assemble the value while rendering
                if (in_array($property, ['data', 'datawrap', 'insertdata'], true)
                    && is_array($value)
                    && array_diff_key($value, ['_typoScriptNodeValue' => true]) !== []
                ) {
                    throw new InvalidConfigurationException(
                        sprintf('The option "%s" sets properties of the TypoScript property "%s", which is not allowed.', $option, $key),
                        self::ERROR_GETDATA_DB
                    );
                }
                if ($property === 'insertdata' && $this->isTruthyTypoScript($value)) {
                    throw new InvalidConfigurationException(
                        sprintf('The option "%s" uses the TypoScript property "insertData", which is not allowed.', $option),
                        self::ERROR_GETDATA_DB
                    );
                }
                $this->assertNoDatabaseGetData($option, $value);
            }
            return;
        }
        if (!is_string($typoScript)) {
            return;
        }
        // fail closed if the expression fails
        if (@preg_match('/(?<![a-z0-9_])db\s*:/i', $typoScript) !== 0) {
            throw new InvalidConfigurationException(
                sprintf('The option "%s" reads the database with the TypoScript getData "DB:", which is not allowed.', $option),
                self::ERROR_GETDATA_DB
            );
        }
    }

    /**
     * A TypoScript value is true if it is not empty and not `0`; for an
     * object (`insertData = 1` with properties) its value is used. Arrays
     * without value are treated as true (fail closed).
     */
    private function isTruthyTypoScript(mixed $value): bool
    {
        if (is_array($value)) {
            if (!array_key_exists('_typoScriptNodeValue', $value)) {
                return true;
            }
            $value = $value['_typoScriptNodeValue'];
        }
        if (is_string($value)) {
            $value = trim($value);
            return $value !== '' && $value !== '0';
        }

        return (bool)$value;
    }

    private function trimQuotes(string $name): string
    {
        return trim(trim($name), self::QUOTE_CHARACTERS);
    }

    /**
     * Default tables and prefixes plus those of the extension configuration.
     * Read on each call, so that changes of the configuration take effect.
     *
     * @return array{0: array<string, true>, 1: list<string>}
     */
    private function getDeniedTablesAndPrefixes(): array
    {
        $tables = array_fill_keys(self::DEFAULT_DENIED_TABLES, true);
        $prefixes = [];
        $configured = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] ?? [];
        if (!is_array($configured)) {
            return [$tables, $prefixes];
        }
        foreach ($configured as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $entry = strtolower($this->trimQuotes($entry));
            if (str_ends_with($entry, '*')) {
                $prefix = rtrim($entry, '*');
                if ($prefix !== '') {
                    $prefixes[] = $prefix;
                }
                continue;
            }
            if ($entry !== '') {
                $tables[$entry] = true;
            }
        }

        return [$tables, $prefixes];
    }
}
