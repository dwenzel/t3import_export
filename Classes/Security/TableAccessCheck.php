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

use CPSIT\T3importExport\InvalidConfigurationException;

/**
 * Tells whether a database table is protected. The database components of
 * this extension refuse protected tables; see Documentation/Persistence.md
 * (Protected tables) for what is not covered (e.g. TypoScript content
 * objects).
 *
 * Default: the tables in DEFAULT_DENIED_TABLES (including the database
 * cache tables of the core). More tables (exact names or prefixes ending
 * with `*`) can be added with
 * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']`.
 * Entries of this list are added to the defaults, they cannot remove one.
 */
final class TableAccessCheck
{
    /**
     * Error: a component is to read or write a protected table
     */
    public const ERROR_TABLE_DENIED = 1795600401;

    /**
     * Error: the configuration of a task uses a protected table
     */
    public const ERROR_CONFIGURATION_DENIED = 1795600402;

    /**
     * Error: a component got an SQL fragment, but raw SQL is not allowed
     * (allowRawSql)
     */
    public const ERROR_RAW_SQL_NOT_ALLOWED = 1795600403;

    /**
     * Error: an SQL fragment contains a character sequence, keyword or table
     * which is refused
     */
    public const ERROR_RAW_SQL_DENIED = 1795600404;

    /**
     * Error: the configuration of a task contains an SQL fragment which is
     * not allowed (see ERROR_RAW_SQL_NOT_ALLOWED and ERROR_RAW_SQL_DENIED)
     */
    public const ERROR_CONFIGURATION_RAW_SQL = 1795600405;

    /**
     * Error: a class of a domain object (or of its repository) cannot be
     * resolved, so its table cannot be checked (DomainObjectTableCheck)
     */
    public const ERROR_CLASS_NOT_RESOLVED = 1795600406;

    /**
     * Error: TypoScript which is rendered by a component reads the database
     * with getData `DB:` or uses insertData
     */
    public const ERROR_GETDATA_DB = 1795600407;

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
     * Byte-wise (no /u): invalid UTF-8 cannot make the expression fail
     */
    private const IDENTIFIER_PATTERN = '/[A-Za-z0-9_$\x80-\xff]+/';

    private const FORBIDDEN_SQL_SEQUENCES = [';', '--', '#', '/*', '*/', '\\', '$'];

    /**
     * Quote characters of literals and quoted identifiers: an SQL fragment
     * must end outside of them, so that quoted values added to it stay literals
     */
    private const LITERAL_QUOTES = ['\'', '"', '`'];

    private const FORBIDDEN_SQL_TOKENS = [
        'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile',
        'dumpfile', 'infile', 'copy', 'lo_import', 'lo_export', 'pg_read_file',
        'pg_read_binary_file', 'pg_ls_dir', 'pg_stat_file', 'information_schema',
        'performance_schema', 'mysql', 'sys', 'pg_catalog', 'ts_stat', 'ts_rewrite',
        'pg_ls_waldir', 'pg_ls_logdir', 'pg_ls_tmpdir', 'load_extension',
    ];

    private const FORBIDDEN_SQL_TOKEN_PREFIXES = [
        'query_to_xml', 'table_to_xml', 'cursor_to_xml', 'database_to_xml',
        'schema_to_xml', 'dblink',
    ];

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
     * Tells whether raw SQL fragments are allowed:
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']`
     * must be `true` (bool). Read on each call.
     */
    public function isRawSqlAllowed(): bool
    {
        return ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] ?? false) === true;
    }

    /**
     * Checks a value which reaches the database as SQL text (all strings in
     * it, after rendering). Empty values are accepted. Otherwise raw SQL must
     * be allowed (allowRawSql) and no string may contain a refused character
     * sequence, keyword or protected table. These checks are a safety net,
     * they cannot recognise every harmful SQL.
     *
     * @param mixed $fragment
     * @param string $option name of the option, for the message
     * @throws InvalidConfigurationException
     */
    public function assertRawSqlAllowed($fragment, string $option): void
    {
        $strings = $this->collectStrings($fragment);
        if ($strings === []) {
            return;
        }
        if (!$this->isRawSqlAllowed()) {
            throw new InvalidConfigurationException(
                sprintf(
                    'The option "%s" contains SQL. SQL in the configuration is only used if '
                    . '$GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'allowRawSql\'] is true.',
                    $option
                ),
                self::ERROR_RAW_SQL_NOT_ALLOWED
            );
        }
        foreach ($strings as $string) {
            $forbidden = $this->findForbiddenSql($string);
            if ($forbidden !== null) {
                throw new InvalidConfigurationException(
                    sprintf('The SQL of the option "%s" was refused: it contains "%s".', $option, $forbidden),
                    self::ERROR_RAW_SQL_DENIED
                );
            }
        }
    }

    /**
     * @return string|null the refused part of the SQL fragment, null if none
     */
    public function findForbiddenSql(string $fragment): ?string
    {
        foreach (self::FORBIDDEN_SQL_SEQUENCES as $sequence) {
            if (str_contains($fragment, $sequence)) {
                return $sequence;
            }
        }
        $openQuote = $this->findOpenQuote($fragment);
        if ($openQuote !== null) {
            return $openQuote;
        }
        $unicodeIdentifier = preg_match('/U&\s*[\'"`]/i', $fragment, $match);
        if ($unicodeIdentifier === false) {
            return $fragment;
        }
        if ($unicodeIdentifier === 1) {
            return $match[0];
        }
        $tokens = $this->tokenize($fragment);
        if ($tokens === null) {
            return $fragment;
        }
        foreach ($tokens as $token) {
            $lowerToken = strtolower($token);
            if (in_array($lowerToken, self::FORBIDDEN_SQL_TOKENS, true)) {
                return $token;
            }
            foreach (self::FORBIDDEN_SQL_TOKEN_PREFIXES as $prefix) {
                if (str_starts_with($lowerToken, $prefix)) {
                    return $token;
                }
            }
            if ($this->isDenied($token)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * Non-blank strings (and other scalars) of a value, recursively
     *
     * @param mixed $value
     * @return list<string>
     */
    private function collectStrings($value): array
    {
        if (is_array($value)) {
            $strings = [];
            foreach ($value as $item) {
                array_push($strings, ...$this->collectStrings($item));
            }
            return $strings;
        }
        if (is_bool($value) || !is_scalar($value)) {
            return [];
        }
        $value = (string)$value;

        return trim($value) === '' ? [] : [$value];
    }

    /**
     * Identifiers of the value; identifiers with `$` (dollar quoting) are
     * added split at `$` too
     *
     * @return list<string>|null null if the expression fails (the value is refused)
     */
    private function tokenize(string $value): ?array
    {
        if (preg_match_all(self::IDENTIFIER_PATTERN, $value, $matches) === false) {
            return null;
        }
        $tokens = [];
        foreach ($matches[0] as $token) {
            $tokens[] = $token;
            if (str_contains($token, '$')) {
                foreach (explode('$', $token) as $part) {
                    if ($part !== '') {
                        $tokens[] = $part;
                    }
                }
            }
        }

        return $tokens;
    }

    /**
     * Refuses TypoScript which reads the database with getData (`DB:` in
     * `data`, `dataWrap`, `{...}` and similar) or uses `insertData` (which
     * can assemble a `DB:` expression from parts), or which has stdWrap
     * properties of `data`, `dataWrap` or `insertData` (`data.wrap`,
     * `insertData.wrap` and similar). For configuration which a component
     * renders with TypoScript.
     *
     * @param mixed $configuration
     * @param string $option name of the option, for the message
     * @throws InvalidConfigurationException
     */
    public function assertNoDatabaseGetData($configuration, string $option): void
    {
        $found = $this->findDatabaseGetData($configuration);
        if ($found === null) {
            return;
        }

        throw new InvalidConfigurationException(
            sprintf(
                'The TypoScript of the option "%s" was refused: it contains "%s". Reading the database with getData (DB:) is not allowed, nor are insertData and stdWrap properties of data, dataWrap or insertData.',
                $option,
                $found
            ),
            self::ERROR_GETDATA_DB
        );
    }

    /**
     * @param mixed $configuration
     * @return string|null the refused part (`DB:` or `insertData`), null if none
     */
    public function findDatabaseGetData($configuration): ?string
    {
        if (is_array($configuration)) {
            foreach ($configuration as $key => $value) {
                if (is_string($key) && ($found = $this->findGetDataProperties($key, $value)) !== null) {
                    return $found;
                }
                if (is_string($key)
                    && strtolower(rtrim($key, '.')) === 'insertdata'
                    && (is_array($value) ? (bool)($value['_typoScriptNodeValue'] ?? false) : (bool)$value)
                ) {
                    return 'insertData';
                }
                if (is_string($key) && ($found = $this->findDatabaseGetData($key)) !== null) {
                    return $found;
                }
                if (($found = $this->findDatabaseGetData($value)) !== null) {
                    return $found;
                }
            }
            return null;
        }
        if (!is_string($configuration)) {
            return null;
        }
        $result = preg_match('/(?<![A-Za-z0-9_])db\s*:/i', $configuration, $match);
        if ($result === false) {
            // fail closed
            return $configuration;
        }

        return $result === 1 ? $match[0] : null;
    }

    /**
     * stdWrap properties of `data`, `dataWrap` and `insertData` can assemble
     * a `DB:` expression (`data.wrap = D|...`) or turn insertData on
     * (`insertData.wrap = 1`) without a literal value. A non-empty sub-array
     * of these options is refused: `data.` as well as `data` with properties
     * besides `_typoScriptNodeValue`.
     *
     * @param mixed $value
     * @return string|null the refused option, null if none
     */
    private function findGetDataProperties(string $key, $value): ?string
    {
        if (!is_array($value) || $value === []) {
            return null;
        }
        $name = strtolower(rtrim($key, '.'));
        if (!in_array($name, ['data', 'datawrap', 'insertdata'], true)) {
            return null;
        }
        $properties = $value;
        unset($properties['_typoScriptNodeValue']);

        return $properties === [] ? null : rtrim($key, '.') . '.';
    }

    /**
     * Scans the fragment for literals and quoted identifiers (`'`, `"`,
     * backtick; a doubled quote inside is an escape).
     *
     * @return string|null the quote of a literal which is still open at the
     *   end of the fragment, null if the fragment ends outside any literal
     */
    private function findOpenQuote(string $fragment): ?string
    {
        $openQuote = null;
        $length = strlen($fragment);
        for ($position = 0; $position < $length; $position++) {
            $character = $fragment[$position];
            if ($openQuote === null) {
                if (in_array($character, self::LITERAL_QUOTES, true)) {
                    $openQuote = $character;
                }
                continue;
            }
            if ($character !== $openQuote) {
                continue;
            }
            if (($fragment[$position + 1] ?? '') === $openQuote) {
                $position++;
                continue;
            }
            $openQuote = null;
        }

        return $openQuote;
    }

    private function findDeniedTableInString(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $tokens = $this->tokenize($value);
        if ($tokens === null) {
            // fail closed
            return $value;
        }
        foreach ($tokens as $token) {
            if ($this->isDenied($token)) {
                return $token;
            }
        }

        return null;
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
