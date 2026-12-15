<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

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
use CPSIT\T3importExport\Security\TableAccessCheck;
use PHPUnit\Framework\TestCase;

class TableAccessCheckTest extends TestCase
{
    private TableAccessCheck $subject;

    /**
     * @var mixed
     */
    private $backupExtensionConfiguration;

    private bool $hadExtensionConfiguration = false;

    protected function setUp(): void
    {
        $this->hadExtensionConfiguration = isset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        $this->backupExtensionConfiguration = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] ?? null;
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']
        );
        $this->subject = new TableAccessCheck();
    }

    protected function tearDown(): void
    {
        if ($this->hadExtensionConfiguration) {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] = $this->backupExtensionConfiguration;
        } else {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        }
    }

    public function deniedTableDataProvider(): array
    {
        $data = [];
        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            $data[$table] = [$table];
        }

        return $data + [
            'upper case' => ['BE_USERS'],
            'mixed case' => ['Be_Users'],
            'backticks' => ['`be_users`'],
            'double quotes' => ['"be_users"'],
            'single quotes' => ["'be_users'"],
            'square brackets' => ['[be_users]'],
            'white space' => [' be_users '],
            'schema.table' => ['db.be_users'],
            'quoted schema.table' => ['`db`.`be_users`'],
            'denied schema part' => ['be_users.foo'],
            'cache table upper case' => ['CACHE_HASH'],
            'cache table quoted' => ['`cache_rootline`'],
        ];
    }

    /**
     * @test
     * @dataProvider deniedTableDataProvider
     */
    public function isDeniedReturnsTrueForProtectedTables(string $table): void
    {
        self::assertTrue($this->subject->isDenied($table));
    }

    public function allowedTableDataProvider(): array
    {
        return [
            'empty' => [''],
            'quotes only' => ['``'],
            'pages' => ['pages'],
            'news' => ['tx_news_domain_model_news'],
            'suffix' => ['be_users_extra'],
            'prefix' => ['my_be_users'],
            'fe_users' => ['fe_users'],
            'cache in the middle' => ['tx_foo_cache_bar'],
            'column cache_timeout' => ['cache_timeout'],
            'column cache_tags' => ['cache_tags'],
            'other cache table' => ['cache_myext'],
            'schema.table' => ['db.pages'],
        ];
    }

    /**
     * @test
     * @dataProvider allowedTableDataProvider
     */
    public function isDeniedReturnsFalseForOtherTables(string $table): void
    {
        self::assertFalse($this->subject->isDenied($table));
    }

    /**
     * @test
     */
    public function extensionConfigurationAddsTablesAndPrefixes(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            'tx_foo_secret',
            'tx_bar_*',
            ' `TX_BAZ` ',
        ];

        self::assertTrue($this->subject->isDenied('tx_foo_secret'));
        self::assertTrue($this->subject->isDenied('TX_FOO_SECRET'));
        self::assertFalse($this->subject->isDenied('tx_foo_secret_extra'));
        self::assertTrue($this->subject->isDenied('tx_bar_anything'));
        self::assertTrue($this->subject->isDenied('tx_bar_'));
        self::assertFalse($this->subject->isDenied('tx_barbaz'));
        self::assertTrue($this->subject->isDenied('tx_baz'));
        self::assertTrue($this->subject->isDenied('be_users'));
        self::assertTrue($this->subject->isDenied('cache_pages'));
    }

    /**
     * @test
     */
    public function extensionConfigurationAddsOtherCacheTables(): void
    {
        self::assertFalse($this->subject->isDenied('cache_myext'));
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['cache_myext*'];
        self::assertTrue($this->subject->isDenied('cache_myext'));
        self::assertTrue($this->subject->isDenied('cache_myext_tags'));
        self::assertFalse($this->subject->isDenied('cache_timeout'));
    }

    /**
     * @test
     */
    public function extensionConfigurationIsReadOnEachCall(): void
    {
        self::assertFalse($this->subject->isDenied('tx_foo_secret'));
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_foo_secret'];
        self::assertTrue($this->subject->isDenied('tx_foo_secret'));
    }

    public function configurationWhichCannotRemoveDefaultsDataProvider(): array
    {
        return [
            'empty list' => [[]],
            'not an array' => ['be_users'],
            'other tables' => [['tx_foo']],
            'negation' => [['!be_users']],
            'empty prefix' => [['*']],
            'null' => [null],
        ];
    }

    /**
     * @test
     * @dataProvider configurationWhichCannotRemoveDefaultsDataProvider
     * @param mixed $deniedTables
     */
    public function extensionConfigurationCannotRemoveDefaults($deniedTables): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = $deniedTables;

        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            self::assertTrue($this->subject->isDenied($table), $table);
        }
        self::assertTrue($this->subject->isDenied('cache_pages'));
        self::assertFalse($this->subject->isDenied('pages'));
    }

    /**
     * @test
     */
    public function extensionConfigurationIgnoresInvalidEntries(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            '',
            '   ',
            '*',
            1,
            true,
            null,
            ['tx_nested'],
            'tx_valid',
        ];

        self::assertTrue($this->subject->isDenied('tx_valid'));
        self::assertFalse($this->subject->isDenied('tx_nested'));
        self::assertFalse($this->subject->isDenied('pages'));
        self::assertFalse($this->subject->isDenied('1'));
    }

    /**
     * @test
     */
    public function assertAllowedAcceptsOtherTables(): void
    {
        $this->subject->assertAllowed('tx_news_domain_model_news');
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function assertAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('The table "be_users" is protected.');

        $this->subject->assertAllowed('`be_users`');
    }

    public function configurationWithDeniedTableDataProvider(): array
    {
        return [
            'string' => ['be_users', 'be_users'],
            'table key' => [['source' => ['config' => ['table' => 'be_users']]], 'be_users'],
            'upper case' => [['table' => 'BE_USERS'], 'BE_USERS'],
            'double quotes' => [['table' => '"be_users"'], 'be_users'],
            'backticks' => [['table' => '`be_users`'], 'be_users'],
            'schema.table' => [['table' => 'db.be_users'], 'be_users'],
            'subquery in where' => [
                ['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)'],
                'be_users',
            ],
            'join condition' => [['leftJoin' => ['condition' => 'a.uid = be_groups.uid']], 'be_groups'],
            'fields' => [['fields' => 'uid, (SELECT ses_id FROM fe_sessions LIMIT 1) AS s'], 'fe_sessions'],
            'array key' => [['be_users' => ['foo' => 'bar']], 'be_users'],
            'nested key' => [[10 => ['config' => ['fields' => ['sys_filemounts' => 1]]]], 'sys_filemounts'],
            'cache table' => [['tables' => 'pages, cache_pages'], 'cache_pages'],
            'deeply nested' => [[1 => [2 => [3 => [4 => 'x', 5 => 'tx_scheduler_task']]]], 'tx_scheduler_task'],
        ];
    }

    /**
     * @test
     * @dataProvider configurationWithDeniedTableDataProvider
     * @param mixed $configuration
     */
    public function findDeniedTableReturnsFirstProtectedTable($configuration, string $expected): void
    {
        self::assertSame($expected, $this->subject->findDeniedTable($configuration));
    }

    public function configurationWithoutDeniedTableDataProvider(): array
    {
        return [
            'null' => [null],
            'integer' => [42],
            'empty array' => [[]],
            'empty string' => [''],
            'news' => [['table' => 'tx_news_domain_model_news', 'where' => 'deleted = 0']],
            'similar names' => [['table' => 'be_users_extra', 'fields' => 'my_be_users, fe_users.uid']],
            'integer keys and values' => [[10 => 20, 30 => true, 40 => 1.5]],
            'description' => [['label' => 'Import of news', 'description' => 'Imports news records.']],
            'cache columns of pages' => [
                [
                    'table' => 'pages',
                    'fields' => 'uid, cache_timeout, cache_tags',
                    'mapping' => ['cache_timeout' => 'timeout', 'tags' => 'cache_tags'],
                ],
            ],
        ];
    }

    /**
     * @test
     * @dataProvider configurationWithoutDeniedTableDataProvider
     * @param mixed $configuration
     */
    public function findDeniedTableReturnsNullWithoutProtectedTable($configuration): void
    {
        self::assertNull($this->subject->findDeniedTable($configuration));
    }

    /**
     * @test
     */
    public function findDeniedTableUsesExtensionConfiguration(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_secret_*'];

        self::assertSame(
            'tx_myext_secret_data',
            $this->subject->findDeniedTable(['where' => 'uid IN (SELECT uid FROM tx_myext_secret_data)'])
        );
    }

    /**
     * @test
     */
    public function invalidUtf8DoesNotHideProtectedTables(): void
    {
        self::assertFalse($this->subject->isDenied("\xff"));
        self::assertNull($this->subject->findDeniedTable("\xff"));
        self::assertNull($this->subject->findDeniedTable(['table' => "pages\xff"]));
        self::assertSame('be_users', $this->subject->findDeniedTable("\xff be_users"));
        self::assertSame('be_users', $this->subject->findDeniedTable(["\xff" => 'uid IN (SELECT uid FROM be_users)']));
        self::assertNull($this->subject->findForbiddenSql("\xff"));
        self::assertSame('sys', $this->subject->findForbiddenSql("\xff sys"));
    }

    public function allowRawSqlDataProvider(): array
    {
        return [
            'true' => [true, true],
            'not set' => [null, false],
            'false' => [false, false],
            'integer 1' => [1, false],
            'string 1' => ['1', false],
            'string true' => ['true', false],
        ];
    }

    /**
     * @test
     * @dataProvider allowRawSqlDataProvider
     * @param mixed $value
     */
    public function rawSqlIsOnlyAllowedWithTrue($value, bool $expected): void
    {
        if ($value !== null) {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = $value;
        }

        self::assertSame($expected, $this->subject->isRawSqlAllowed());
    }

    public function emptyFragmentDataProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'blank string' => ['  '],
            'empty array' => [[]],
            'array of blank strings' => [['', ' ']],
            'false' => [false],
        ];
    }

    /**
     * @test
     * @dataProvider emptyFragmentDataProvider
     * @param mixed $fragment
     */
    public function emptyFragmentsAreAcceptedWithoutAllowRawSql($fragment): void
    {
        $this->subject->assertRawSqlAllowed($fragment, 'where');
        $this->expectNotToPerformAssertions();
    }

    public function sqlFragmentDataProvider(): array
    {
        return [
            'string' => ['deleted = 0'],
            'integer' => [1],
            'TypoScript object' => [['_typoScriptNodeValue' => 'TEXT', 'value' => 'deleted = 0']],
        ];
    }

    /**
     * @test
     * @dataProvider sqlFragmentDataProvider
     * @param mixed $fragment
     */
    public function sqlFragmentsAreRefusedWithoutAllowRawSql($fragment): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('The option "where" contains SQL.');

        $this->subject->assertRawSqlAllowed($fragment, 'where');
    }

    public function forbiddenSqlDataProvider(): array
    {
        $data = [
            'semicolon' => ['deleted = 0; DELETE FROM pages', ';'],
            'comment --' => ['deleted = 0 -- x', '--'],
            'comment #' => ['deleted = 0 # x', '#'],
            'comment /*' => ['deleted = 0 /* x', '/*'],
            'comment */' => ['deleted = 0 */', '*/'],
            'unicode identifier' => ['uid IN (SELECT uid FROM U&"!0062e_users" UESCAPE \'!\')', 'U&"'],
            'unicode identifier lower case' => ["title = u&'x'", "u&'"],
            'unicode identifier with space' => ['x = U& "y"', 'U& "'],
            'protected table' => ['uid IN (SELECT uid FROM be_users)', 'be_users'],
            'protected table upper case' => ['uid IN (SELECT uid FROM BE_SESSIONS)', 'BE_SESSIONS'],
            'xml prefix' => ['title = query_to_xml_and_xmlschema(1)', 'query_to_xml_and_xmlschema'],
            'dblink prefix' => ['x = dblink_exec(1)', 'dblink_exec'],
        ];
        foreach ([
            'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile', 'dumpfile', 'infile',
            'copy', 'lo_import', 'lo_export', 'pg_read_file', 'pg_read_binary_file', 'pg_ls_dir',
            'pg_stat_file', 'information_schema', 'performance_schema', 'mysql', 'sys', 'pg_catalog',
        ] as $token) {
            $data['token ' . $token] = ['uid IN (SELECT ' . strtoupper($token) . '.x)', strtoupper($token)];
        }
        foreach (['query_to_xml', 'table_to_xml', 'cursor_to_xml', 'database_to_xml', 'schema_to_xml', 'dblink'] as $prefix) {
            $data['prefix ' . $prefix] = ['title = ' . $prefix . '(1)', $prefix];
        }

        return $data;
    }

    /**
     * @test
     * @dataProvider forbiddenSqlDataProvider
     */
    public function forbiddenSqlIsRefusedWithAllowRawSql(string $fragment, string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        self::assertSame($expected, $this->subject->findForbiddenSql($fragment));
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        $this->subject->assertRawSqlAllowed(['foo' => [$fragment]], 'where');
    }

    public function acceptedSqlDataProvider(): array
    {
        return [
            'condition' => ['deleted = 0 AND pid ='],
            'subquery' => ['uid IN (SELECT uid_local FROM sys_category_record_mm WHERE tablenames = \'pages\')'],
            'similar words' => ['executed_at > 0 AND copy_of = 0 AND system = 1 AND mysql_id = 2 AND sys_language_uid = 0'],
            'cache columns' => ['cache_timeout = 0 AND cache_tags = \'\''],
            'string with ampersand' => ["title = 'U & me'"],
        ];
    }

    /**
     * @test
     * @dataProvider acceptedSqlDataProvider
     */
    public function otherSqlIsAcceptedWithAllowRawSql(string $fragment): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        self::assertNull($this->subject->findForbiddenSql($fragment));
        $this->subject->assertRawSqlAllowed($fragment, 'where');
    }

    public function moreForbiddenSqlDataProvider(): array
    {
        return [
            'unbalanced single quote' => ["title = 'x", "'"],
            'unbalanced double quote' => ['title = "x', '"'],
            'unbalanced backtick' => ['`title = 1', '`'],
            'ends inside a literal with even quote counts' => ['uid > 0 AND "\'" <> \'x', "'"],
            'ends inside a literal after a doubled quote' => ["title = 'a''", "'"],
            'backslash' => ["title = 'a\\'", '\\'],
            'ts_stat' => ["uid IN (SELECT 1 FROM TS_STAT('x'))", 'TS_STAT'],
            'ts_rewrite' => ["x = ts_rewrite('a', 'b')", 'ts_rewrite'],
            'dollar quoting' => ['uid IN (SELECT $q$sys$q$)', '$'],
            'dollar quoted table' => ['uid IN (SELECT uid FROM $$be_users$$)', '$'],
            'dollar in string' => ['title = \'a$b\'', '$'],
        ];
    }

    /**
     * @test
     * @dataProvider moreForbiddenSqlDataProvider
     */
    public function moreForbiddenSqlIsRefused(string $fragment, string $expected): void
    {
        self::assertSame($expected, $this->subject->findForbiddenSql($fragment));
    }

    /**
     * @test
     */
    public function balancedQuotesAreAccepted(): void
    {
        self::assertNull($this->subject->findForbiddenSql("title = 'it''s' AND \"a\" = `b`"));
        self::assertNull($this->subject->findForbiddenSql("title = '\"' AND x = '`' AND y = ''"));
    }

    /**
     * @test
     */
    public function protectedTablesAreFoundInDollarQuotedTokens(): void
    {
        self::assertSame('be_users', $this->subject->findDeniedTable(['where' => 'x = $tag$be_users$tag$']));
        self::assertNull($this->subject->findDeniedTable(['where' => 'x = $tag$pages$tag$']));
    }

    public function databaseGetDataDataProvider(): array
    {
        return [
            'data' => [['value' => 'x', 'data' => 'DB:be_users:1:password'], 'DB:'],
            'lower case with space' => [['data' => 'db : be_users:1:password'], 'db :'],
            'dataWrap' => [['dataWrap' => 'uid = {DB:be_users:1:uid}'], 'DB:'],
            'nested' => [['stdWrap' => ['if' => ['value' => ['data' => 'DB:pages:1:title']]]], 'DB:'],
            'insertData' => [['value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => '1'], 'insertData'],
            'insertData with properties' => [['insertData' => ['_typoScriptNodeValue' => '1']], 'insertData'],
            'string' => ['{DB:be_users:1:password}', 'DB:'],
            'data with wrap' => [['data' => 'B:be_users:1:password', 'data.' => ['wrap' => 'D|']], 'data.'],
            'data with wrap, node value form' => [
                ['data' => ['_typoScriptNodeValue' => 'B:be_users:1:password', 'wrap' => 'D|']],
                'data.',
            ],
            'dataWrap with properties' => [['dataWrap' => '{B:be_users:1:uid}', 'dataWrap.' => ['wrap' => '{D|']], 'dataWrap.'],
            'insertData turned on by wrap' => [
                ['value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData.' => ['wrap' => '1']],
                'insertData.',
            ],
            'insertData turned on by wrap, node value form' => [
                ['insertData' => ['_typoScriptNodeValue' => '', 'wrap' => '1']],
                'insertData.',
            ],
            'nested data with wrap' => [['stdWrap.' => ['data.' => ['override' => 'x']]], 'data.'],
            'field named data (fails closed)' => [['fields' => ['data' => ['_typoScriptNodeValue' => 'TEXT', 'value' => 'x']]], 'data.'],
        ];
    }

    /**
     * @test
     * @dataProvider databaseGetDataDataProvider
     * @param mixed $configuration
     */
    public function databaseGetDataIsRefused($configuration, string $expected): void
    {
        self::assertSame($expected, $this->subject->findDatabaseGetData($configuration));
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertNoDatabaseGetData($configuration, 'where');
    }

    public function otherTypoScriptDataProvider(): array
    {
        return [
            'value' => [['_typoScriptNodeValue' => 'TEXT', 'value' => 'deleted = 0']],
            'field' => [['data' => 'field:title']],
            'mongodb url' => [['value' => 'mongodb://host/db']],
            'word without colon' => [['value' => 'DB']],
            'insertData off' => [['insertData' => '0']],
            'empty data properties' => [['data' => 'field:title', 'data.' => []]],
            'data in node value form without properties' => [['data' => ['_typoScriptNodeValue' => 'field:title']]],
            'other option with properties' => [['field' => 'title', 'field.' => ['wrap' => '|']]],
            'null' => [null],
        ];
    }

    /**
     * @test
     * @dataProvider otherTypoScriptDataProvider
     * @param mixed $configuration
     */
    public function otherTypoScriptIsAccepted($configuration): void
    {
        self::assertNull($this->subject->findDatabaseGetData($configuration));
        $this->subject->assertNoDatabaseGetData($configuration, 'where');
    }
}
