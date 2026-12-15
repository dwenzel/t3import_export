<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

/**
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
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;

/**
 * Tells whether the database components of the extension may read or
 * write a table.
 *
 * Protected tables are the tables in DEFAULT_DENIED_TABLES and the tables in
 * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`
 * (an array of table names; an entry ending with `*` is a prefix). The
 * configured list only adds tables to the defaults.
 *
 * Options whose value reaches the database as SQL text are only accepted
 * with `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true`,
 * see assertRawSqlAllowed().
 */
final class TableAccessCheck
{
    public const int ERROR_TABLE_DENIED = 1795400351;
    /**
     * A task is refused because its configuration names a protected table or
     * a class mapped to one (TransferTaskFactory)
     */
    public const int ERROR_TASK_PROTECTED_TABLE = 1795400352;
    /**
     * A task is refused because it contains raw SQL without allowRawSql (TransferTaskFactory)
     */
    public const int ERROR_TASK_RAW_SQL = 1795400353;
    public const int ERROR_RAW_SQL_NOT_ALLOWED = 1795400354;
    public const int ERROR_RAW_SQL_REFUSED = 1795400355;
    public const int ERROR_GETDATA_DB = 1795400357;

    /**
     * @var list<string>
     */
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
     * Options (paths in the configuration of the component) whose value
     * reaches the database as SQL text, by component class (subclasses
     * included). Other options are passed as quoted identifiers or as
     * bound parameters.
     *
     * @var array<class-string, list<string>>
     */
    public const array RAW_SQL_OPTIONS = [
        DataSourceDB::class => ['where', 'condition', 'join.condition', 'leftJoin.condition'],
        LookUpDB::class => ['select.where', 'select.condition', 'select.join.condition', 'select.leftJoin.condition'],
        DeleteFromTable::class => ['where'],
        UpdateTable::class => ['where'],
    ];

    /**
     * Tokens which are not accepted in raw SQL (whole token, any case)
     *
     * @var list<string>
     */
    private const array RAW_SQL_DENIED_TOKENS = [
        'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile', 'dumpfile', 'infile',
        'copy', 'lo_import', 'lo_export', 'pg_read_file', 'pg_read_binary_file', 'pg_ls_dir',
        'pg_stat_file', 'information_schema', 'performance_schema', 'mysql', 'sys', 'pg_catalog',
        // functions which run SQL text (PostgreSQL)
        'ts_stat', 'ts_rewrite',
        // files and extensions
        'pg_ls_waldir', 'pg_ls_logdir', 'pg_ls_tmpdir', 'load_extension',
    ];

    /**
     * Tokens starting with these strings are not accepted in raw SQL (any case)
     *
     * @var list<string>
     */
    private const array RAW_SQL_DENIED_TOKEN_PREFIXES = [
        'query_to_xml', 'table_to_xml', 'cursor_to_xml', 'database_to_xml', 'schema_to_xml', 'dblink',
    ];

    /**
     * Character sequences which are not accepted in raw SQL
     *
     * @var list<string>
     */
    private const array RAW_SQL_DENIED_SEQUENCES = [';', '--', '#', '/*', '*/'];

    /**
     * Byte-wise: invalid UTF-8 cannot make the expression fail
     */
    private const string IDENTIFIER_PATTERN = '/[A-Za-z0-9_$\x80-\xff]+/';

    /**
     * Returned by findDeniedTable() if a value could not be searched
     */
    private const string UNREADABLE_VALUE = '(unreadable value)';
    private const string QUOTE_CHARACTERS = '`"\'[]';

    /**
     * Tells whether the table is protected. Surrounding quote characters
     * are removed, each part of a qualified name (`schema.table`) is checked.
     */
    public function isDenied(string $table): bool
    {
        return $this->isDeniedName($table, $this->getDeniedTables());
    }

    /**
     * @throws InvalidConfigurationException if the table is protected
     */
    public function assertAllowed(string $table): void
    {
        if ($this->isDenied($table)) {
            throw new InvalidConfigurationException(
                sprintf(
                    'The table "%s" is protected and cannot be used by the import and export components.',
                    $this->normalize($table)
                ),
                self::ERROR_TABLE_DENIED
            );
        }
    }

    /**
     * Searches all keys and string values of the configuration (recursively)
     * for names of protected tables.
     *
     * @return string|null the first protected table found
     */
    public function findDeniedTable(mixed $configuration): ?string
    {
        return $this->findIn($configuration, $this->getDeniedTables());
    }

    /**
     * @throws InvalidConfigurationException if the configuration names a protected table
     */
    public function assertConfigurationAllowed(mixed $configuration): void
    {
        $table = $this->findDeniedTable($configuration);
        if ($table !== null) {
            throw new InvalidConfigurationException(
                sprintf('The table "%s" is protected and cannot be used by the import and export components.', $table),
                self::ERROR_TABLE_DENIED
            );
        }
    }

    /**
     * Refuses the TypoScript getData type `DB:` (also in insertData and
     * dataWrap) and an enabled `insertData` in the configuration of content
     * objects which are rendered by a component: `DB:` reads records of any
     * table, and with insertData a `{DB:...}` can be assembled while
     * rendering (`value = {D`, `wrap = |B:be_users:1:password}`). Properties
     * (stdWrap) of `data`, `dataWrap` and `insertData` are refused too:
     * `data = B:be_` with `data.wrap = D|users:1:password` builds `DB:`
     *
     * @throws InvalidConfigurationException
     */
    public function assertNoDatabaseGetData(mixed $configuration): void
    {
        $reason = $this->findDatabaseGetData($configuration);
        if ($reason !== null) {
            throw new InvalidConfigurationException(
                sprintf('%s not accepted in content objects rendered by the import and export components.', $reason),
                self::ERROR_GETDATA_DB
            );
        }
    }

    /**
     * @return string|null what is refused
     */
    private function findDatabaseGetData(mixed $configuration): ?string
    {
        $pending = [$configuration];
        while ($pending !== []) {
            $current = array_pop($pending);
            if (is_string($current)) {
                if (preg_match('/db\s*:/i', $current) !== 0) {
                    return 'The getData type "DB:" is';
                }
                continue;
            }
            if (!is_array($current)) {
                continue;
            }
            foreach ($current as $key => $value) {
                $key = (string)$key;
                if (preg_match('/db\s*:/i', $key) !== 0) {
                    return 'The getData type "DB:" is';
                }
                $option = rtrim($key, '.');
                if (strcasecmp($option, 'insertData') === 0 && $this->isEnabledOption($value)) {
                    return 'The option "insertData" is';
                }
                // stdWrap properties of these options can assemble `DB:` or enable insertData
                if (in_array(strtolower($option), ['data', 'datawrap', 'insertdata'], true)
                    && is_array($value) && $this->hasProperties($value)
                ) {
                    return sprintf('Properties of the option "%s" are', $option);
                }
                $pending[] = $value;
            }
        }

        return null;
    }

    /**
     * Scans the quoted literals and identifiers of a fragment (a doubled quote
     * inside is an escape)
     *
     * @return string|null the quote character of a literal which is not closed at the end
     */
    private function findOpenQuote(string $value): ?string
    {
        $openQuote = null;
        $length = strlen($value);
        for ($position = 0; $position < $length; $position++) {
            $character = $value[$position];
            if ($openQuote === null) {
                if ($character === '\'' || $character === '"' || $character === '`') {
                    $openQuote = $character;
                }
                continue;
            }
            if ($character !== $openQuote) {
                continue;
            }
            if ($position + 1 < $length && $value[$position + 1] === $openQuote) {
                // escaped quote
                $position++;
                continue;
            }
            $openQuote = null;
        }

        return $openQuote;
    }

    private function hasProperties(array $value): bool
    {
        unset($value['_typoScriptNodeValue']);

        return $value !== [];
    }

    /**
     * An option is enabled by a non-empty value other than `0`, also in the
     * form with `_typoScriptNodeValue`; properties (stdWrap) count as enabled
     */
    private function isEnabledOption(mixed $value): bool
    {
        if (is_array($value)) {
            $nodeValue = $value['_typoScriptNodeValue'] ?? null;
            unset($value['_typoScriptNodeValue']);

            return $value !== [] || $this->isEnabledOption($nodeValue);
        }
        if ($value === null || $value === false) {
            return false;
        }

        return !in_array(trim((string)(is_scalar($value) ? $value : '1')), ['', '0'], true);
    }

    /**
     * Tells whether options with raw SQL are accepted (only with `allowRawSql` set to `true`)
     */
    public function isRawSqlAllowed(): bool
    {
        return ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] ?? false) === true;
    }

    /**
     * @return string|null the first raw SQL option (see RAW_SQL_OPTIONS) which is set in the configuration of the component
     */
    public function findRawSqlOption(string $componentClass, mixed $configuration): ?string
    {
        foreach ($this->getRawSqlOptionValues($componentClass, $configuration) as $option => $value) {
            if ($this->isRawSqlSet($value)) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Checks all raw SQL options (see RAW_SQL_OPTIONS) of the configuration
     * of the component, see assertRawSqlAllowed()
     *
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlOptionsAllowed(string $componentClass, mixed $configuration): void
    {
        foreach ($this->getRawSqlOptionValues($componentClass, $configuration) as $option => $value) {
            $this->assertRawSqlAllowed($option, $value);
        }
    }

    /**
     * @return array<string, mixed> values of the raw SQL options of the component, by option
     */
    private function getRawSqlOptionValues(string $componentClass, mixed $configuration): array
    {
        if (!is_array($configuration)) {
            return [];
        }
        $values = [];
        foreach (self::RAW_SQL_OPTIONS as $class => $options) {
            if (!is_a($componentClass, $class, true)) {
                continue;
            }
            foreach ($options as $option) {
                $value = $configuration;
                foreach (explode('.', $option) as $key) {
                    $value = is_array($value) ? ($value[$key] ?? null) : null;
                }
                $values[$option] = $value;
            }
        }

        return $values;
    }

    /**
     * Tells whether a value of a raw SQL option is set (not null, '' or [])
     */
    public function isRawSqlSet(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }

    /**
     * Checks the value of an option which reaches the database as SQL text.
     * Without `allowRawSql`, a set value is refused. With `allowRawSql`, all
     * strings of the value are refused if they contain a comment, a statement
     * separator, a Unicode escaped identifier, a token for files, statements
     * or system schemas, or a protected table.
     *
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlAllowed(string $option, mixed $value): void
    {
        if (!$this->isRawSqlSet($value)) {
            return;
        }
        if (!$this->isRawSqlAllowed()) {
            throw new InvalidConfigurationException(
                sprintf('The option "%s" contains SQL, which is only accepted with allowRawSql.', $option),
                self::ERROR_RAW_SQL_NOT_ALLOWED
            );
        }
        $refused = $this->findUnsafeSql($value);
        if ($refused !== null) {
            throw new InvalidConfigurationException(
                sprintf('The option "%s" contains "%s", which is not accepted in SQL.', $option, $refused),
                self::ERROR_RAW_SQL_REFUSED
            );
        }
        $this->assertConfigurationAllowed($value);
    }

    /**
     * @return string|null the first part of the value which is not accepted in raw SQL
     */
    public function findUnsafeSql(mixed $value): ?string
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $found = $this->findUnsafeSql((string)$key) ?? $this->findUnsafeSql($item);
                if ($found !== null) {
                    return $found;
                }
            }
            return null;
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        foreach (self::RAW_SQL_DENIED_SEQUENCES as $sequence) {
            if (str_contains($value, $sequence)) {
                return $sequence;
            }
        }
        if (preg_match('/u&[\'"]/i', $value) !== 0) {
            return 'U&';
        }
        // a value of a record must not leave its quoted literal: no escape
        // character and no quote without its closing quote in a fragment
        if (str_contains($value, '\\')) {
            return '\\';
        }
        // dollar quoting (PostgreSQL) can end a literal around a quoted value
        if (str_contains($value, '$')) {
            return '$';
        }
        $openQuote = $this->findOpenQuote($value);
        if ($openQuote !== null) {
            return $openQuote;
        }
        if (preg_match_all(self::IDENTIFIER_PATTERN, $value, $matches) === false) {
            return self::UNREADABLE_VALUE;
        }
        foreach ($matches[0] as $token) {
            $token = strtolower($token);
            if (in_array($token, self::RAW_SQL_DENIED_TOKENS, true)) {
                return $token;
            }
            foreach (self::RAW_SQL_DENIED_TOKEN_PREFIXES as $prefix) {
                if (str_starts_with($token, $prefix)) {
                    return $token;
                }
            }
        }

        return null;
    }

    /**
     * @param array{0: array<string, true>, 1: list<string>} $denied
     */
    private function findIn(mixed $value, array $denied): ?string
    {
        if (is_string($value)) {
            return $this->findInString($value, $denied);
        }
        if (!is_array($value)) {
            return null;
        }
        foreach ($value as $key => $item) {
            $found = $this->findInString((string)$key, $denied) ?? $this->findIn($item, $denied);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param array{0: array<string, true>, 1: list<string>} $denied
     */
    private function findInString(string $value, array $denied): ?string
    {
        if ($value === '') {
            return null;
        }
        $count = preg_match_all(self::IDENTIFIER_PATTERN, $value, $matches);
        if ($count === false) {
            // fail closed
            return self::UNREADABLE_VALUE;
        }
        if ($count === 0) {
            return null;
        }
        foreach ($matches[0] as $token) {
            // also the parts between `$` (dollar quoting of PostgreSQL)
            $parts = str_contains($token, '$') ? [$token, ...explode('$', $token)] : [$token];
            foreach ($parts as $part) {
                if ($this->isDeniedName($part, $denied)) {
                    return strtolower($part);
                }
            }
        }

        return null;
    }

    /**
     * @param array{0: array<string, true>, 1: list<string>} $denied
     */
    private function isDeniedName(string $table, array $denied): bool
    {
        $name = $this->normalize($table);
        if ($name === '') {
            return false;
        }
        $parts = str_contains($name, '.') ? explode('.', $name) : [$name];
        foreach ($parts as $part) {
            $part = $this->normalize($part);
            if ($part === '') {
                continue;
            }
            if (isset($denied[0][$part])) {
                return true;
            }
            foreach ($denied[1] as $prefix) {
                if (str_starts_with($part, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalize(string $name): string
    {
        return strtolower(trim(trim($name), self::QUOTE_CHARACTERS));
    }

    /**
     * Default and configured tables, read on each call
     *
     * @return array{0: array<string, true>, 1: list<string>} names, prefixes
     */
    private function getDeniedTables(): array
    {
        $names = array_fill_keys(self::DEFAULT_DENIED_TABLES, true);
        $prefixes = [];
        $configured = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] ?? [];
        if (!is_array($configured)) {
            return [$names, $prefixes];
        }
        foreach ($configured as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $entry = trim($entry);
            $isPrefix = str_ends_with($entry, '*');
            $entry = $this->normalize(rtrim($entry, '*'));
            if ($entry === '') {
                continue;
            }
            if ($isPrefix) {
                $prefixes[] = $entry;
            } else {
                $names[$entry] = true;
            }
        }

        return [$names, $prefixes];
    }
}
