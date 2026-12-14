<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Security\TableAccessCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TableAccessCheckTest extends TestCase
{
    private TableAccessCheck $subject;
    private mixed $extensionConfiguration = null;

    protected function setUp(): void
    {
        $this->extensionConfiguration = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] ?? null;
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']
        );
        $this->subject = new TableAccessCheck();
    }

    protected function tearDown(): void
    {
        if ($this->extensionConfiguration === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] = $this->extensionConfiguration;
        }
    }

    private function configureDeniedTables(mixed $deniedTables): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = $deniedTables;
    }

    public static function deniedTableDataProvider(): array
    {
        $tables = [];
        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            $tables[$table] = [$table];
        }

        return $tables + [
            'upper case' => ['BE_USERS'],
            'mixed case' => ['Fe_Sessions'],
            'spaces' => ['  be_users  '],
            'backticks' => ['`be_users`'],
            'double quotes' => ['"be_users"'],
            'single quotes' => ["'be_users'"],
            'square brackets' => ['[be_users]'],
            'schema and table' => ['typo3.be_users'],
            'quoted schema and table' => ['`typo3`.`be_users`'],
            'cache table' => ['cache_pages'],
            'cache table upper case' => ['CACHE_hash'],
            'cache tags table' => ['cache_rootline_tags'],
        ];
    }

    #[Test]
    #[DataProvider('deniedTableDataProvider')]
    public function isDeniedReturnsTrueForProtectedTables(string $table): void
    {
        self::assertTrue($this->subject->isDenied($table));
    }

    public static function allowedTableDataProvider(): array
    {
        return [
            'empty' => [''],
            'pages' => ['pages'],
            'tt_content' => ['tt_content'],
            'fe_users' => ['fe_users'],
            'other table with prefix' => ['be_users_extra'],
            'other table with suffix' => ['my_be_users'],
            'extension table' => ['tx_news_domain_model_news'],
            'cache in the middle' => ['tx_foo_cache_bar'],
            'column cache_timeout' => ['cache_timeout'],
            'column cache_tags' => ['cache_tags'],
            'other cache table' => ['cache_myext'],
            'schema of allowed table' => ['typo3.pages'],
        ];
    }

    #[Test]
    #[DataProvider('allowedTableDataProvider')]
    public function isDeniedReturnsFalseForOtherTables(string $table): void
    {
        self::assertFalse($this->subject->isDenied($table));
    }

    #[Test]
    public function configuredTablesAreDenied(): void
    {
        $this->configureDeniedTables(['tx_myext_secret', ' TX_OTHER ', 'tx_myext_private_*']);

        self::assertTrue($this->subject->isDenied('tx_myext_secret'));
        self::assertTrue($this->subject->isDenied('tx_other'));
        self::assertTrue($this->subject->isDenied('tx_myext_private_data'));
        self::assertTrue($this->subject->isDenied('TX_MYEXT_PRIVATE_'));
        self::assertFalse($this->subject->isDenied('tx_myext_secret_extra'));
        self::assertFalse($this->subject->isDenied('tx_myext_public'));
    }

    #[Test]
    public function configuredTablesDoNotRemoveDefaultTables(): void
    {
        $this->configureDeniedTables(['tx_myext_secret']);

        self::assertTrue($this->subject->isDenied('be_users'));
        self::assertTrue($this->subject->isDenied('cache_pages'));
    }

    #[Test]
    public function invalidConfiguredEntriesAreIgnored(): void
    {
        $this->configureDeniedTables(['', '   ', '*', 42, null, ['pages'], true, 'tx_myext_secret']);

        self::assertFalse($this->subject->isDenied('pages'));
        self::assertFalse($this->subject->isDenied('42'));
        self::assertFalse($this->subject->isDenied('tt_content'));
        self::assertTrue($this->subject->isDenied('tx_myext_secret'));
        self::assertTrue($this->subject->isDenied('be_users'));
    }

    #[Test]
    public function configurationWhichIsNoArrayIsIgnored(): void
    {
        $this->configureDeniedTables('pages');

        self::assertFalse($this->subject->isDenied('pages'));
        self::assertTrue($this->subject->isDenied('be_users'));
    }

    #[Test]
    public function configurationIsReadOnEachCall(): void
    {
        self::assertFalse($this->subject->isDenied('tx_myext_secret'));

        $this->configureDeniedTables(['tx_myext_secret']);

        self::assertTrue($this->subject->isDenied('tx_myext_secret'));
    }

    #[Test]
    public function assertAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"be_users" is protected');

        $this->subject->assertAllowed('`BE_USERS`');
    }

    #[Test]
    public function assertAllowedAcceptsOtherTables(): void
    {
        $this->subject->assertAllowed('tx_news_domain_model_news');
        $this->subject->assertAllowed('');

        self::assertFalse($this->subject->isDenied('tx_news_domain_model_news'));
    }

    public static function configurationWithDeniedTableDataProvider(): array
    {
        return [
            'string' => ['be_users', 'be_users'],
            'table value' => [['target' => ['config' => ['table' => 'be_groups']]], 'be_groups'],
            'nested value' => [['a' => ['b' => ['c' => ['d' => 'sys_registry']]]], 'sys_registry'],
            'key' => [['select' => ['fe_sessions' => ['x' => 1]]], 'fe_sessions'],
            'double quotes' => [['table' => '"be_users"'], 'be_users'],
            'backticks' => [['table' => '`be_users`'], 'be_users'],
            'schema' => [['table' => 'db.be_users'], 'be_users'],
            'upper case' => [['table' => 'BE_USERS'], 'be_users'],
            'subquery' => [['where' => 'uid IN (SELECT uid FROM be_users)'], 'be_users'],
            'join condition' => [['join' => ['condition' => 'a.uid=sys_file_storage.uid']], 'sys_file_storage'],
            'fields' => [['fields' => 'uid, (SELECT password FROM be_users LIMIT 1) AS x'], 'be_users'],
            'cache table' => [['table' => 'cache_pages'], 'cache_pages'],
            'list of tables' => [['tables' => 'tx_foo, tx_scheduler_task'], 'tx_scheduler_task'],
        ];
    }

    #[Test]
    #[DataProvider('configurationWithDeniedTableDataProvider')]
    public function findDeniedTableReturnsProtectedTable(mixed $configuration, string $expected): void
    {
        self::assertSame($expected, $this->subject->findDeniedTable($configuration));
    }

    public static function configurationWithoutDeniedTableDataProvider(): array
    {
        return [
            'null' => [null],
            'integer' => [42],
            'empty array' => [[]],
            'empty string' => [''],
            'allowed tables' => [['table' => 'tx_news_domain_model_news', 'join' => ['table' => 'pages']]],
            'similar names' => [['table' => 'be_users_extra', 'where' => 'my_be_users.uid = 1 AND x.cache = 1']],
            'integer keys' => [[0 => 'pages', 1 => ['tt_content']]],
            'object' => [['object' => new \stdClass()]],
            'cache columns' => [['fields' => 'uid, cache_timeout, cache_tags', 'mapFields' => ['cache_timeout' => 'cacheTimeout']]],
            'invalid UTF-8' => [['title' => "\xff\xfe"]],
        ];
    }

    #[Test]
    #[DataProvider('configurationWithoutDeniedTableDataProvider')]
    public function findDeniedTableReturnsNullWithoutProtectedTable(mixed $configuration): void
    {
        self::assertNull($this->subject->findDeniedTable($configuration));
    }

    #[Test]
    public function findDeniedTableFindsConfiguredTables(): void
    {
        $this->configureDeniedTables(['tx_myext_secret', 'tx_myext_private_*']);

        self::assertSame('tx_myext_secret', $this->subject->findDeniedTable(['where' => 'uid IN (SELECT uid FROM tx_myext_secret)']));
        self::assertSame('tx_myext_private_data', $this->subject->findDeniedTable(['table' => 'tx_myext_private_data']));
        self::assertNull($this->subject->findDeniedTable(['table' => 'tx_myext_public']));
    }

    #[Test]
    public function findDeniedTableFindsProtectedTableNextToInvalidUtf8(): void
    {
        self::assertSame('be_users', $this->subject->findDeniedTable("uid IN (SELECT uid FROM be_users) \xff"));
        self::assertSame('be_users', $this->subject->findDeniedTable(["\xff" => 'be_users']));
    }

    #[Test]
    public function configuredCacheTablesAreDenied(): void
    {
        $this->configureDeniedTables(['cache_myext', 'cf_*']);

        self::assertTrue($this->subject->isDenied('cache_myext'));
        self::assertTrue($this->subject->isDenied('cf_myext_tags'));
        self::assertFalse($this->subject->isDenied('cache_timeout'));
    }

    #[Test]
    public function assertConfigurationAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertConfigurationAllowed(['where' => 'uid IN (SELECT uid FROM be_users)']);
    }

    public static function allowRawSqlValueDataProvider(): array
    {
        return [
            'not set' => [null, false],
            'false' => [false, false],
            'string' => ['1', false],
            'integer' => [1, false],
            'true' => [true, true],
        ];
    }

    #[Test]
    #[DataProvider('allowRawSqlValueDataProvider')]
    public function rawSqlIsOnlyAllowedWithTrue(mixed $value, bool $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = $value;

        self::assertSame($expected, $this->subject->isRawSqlAllowed());
    }

    #[Test]
    public function assertRawSqlAllowedAcceptsEmptyValueWithoutAllowRawSql(): void
    {
        $this->subject->assertRawSqlAllowed('where', null);
        $this->subject->assertRawSqlAllowed('where', '');
        $this->subject->assertRawSqlAllowed('where', []);

        self::assertFalse($this->subject->isRawSqlAllowed());
    }

    #[Test]
    public function assertRawSqlAllowedRefusesValueWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('"where"');

        $this->subject->assertRawSqlAllowed('where', 'pid = 1');
    }

    #[Test]
    public function assertRawSqlAllowedAcceptsValueWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->subject->assertRawSqlAllowed('where', 'pid = 1 AND title LIKE \'%foo%\' AND cache_timeout > 0');
        $this->subject->assertRawSqlAllowed('where', ['AND' => ['condition' => 'deleted = 0 AND uid = ', 'value' => 'uid']]);

        self::assertNull($this->subject->findUnsafeSql('uid IN (SELECT uid FROM pages WHERE executed = 1)'));
    }

    public static function unsafeSqlDataProvider(): array
    {
        return [
            'statement separator' => ['1=1; DROP TABLE pages', ';'],
            'line comment' => ['1=1 -- foo', '--'],
            'hash comment' => ['1=1 # foo', '#'],
            'block comment' => ['1=1 /* foo', '/*'],
            'end of block comment' => ['foo */ 1=1', '*/'],
            'unicode identifier' => ['uid IN (SELECT uid FROM u&"\\0062e_users")', 'U&'],
            'unicode identifier single quote' => ["U&'x'", 'U&'],
            'prepare' => ['1=1 OR PREPARE stmt FROM @s', 'prepare'],
            'execute' => ['Execute stmt', 'execute'],
            'deallocate' => ['deallocate x', 'deallocate'],
            'handler' => ['handler pages open', 'handler'],
            'load_file' => ["load_file('/etc/passwd')", 'load_file'],
            'outfile' => ['1 INTO OUTFILE x', 'outfile'],
            'dumpfile' => ['1 INTO DUMPFILE x', 'dumpfile'],
            'infile' => ['LOAD DATA INFILE x', 'infile'],
            'copy' => ['copy pages to x', 'copy'],
            'lo_import' => ["lo_import('x')", 'lo_import'],
            'lo_export' => ['lo_export(1)', 'lo_export'],
            'pg_read_file' => ["pg_read_file('x')", 'pg_read_file'],
            'pg_read_binary_file' => ["pg_read_binary_file('x')", 'pg_read_binary_file'],
            'pg_ls_dir' => ["pg_ls_dir('.')", 'pg_ls_dir'],
            'pg_stat_file' => ["pg_stat_file('x')", 'pg_stat_file'],
            'information_schema' => ['uid IN (SELECT 1 FROM information_schema.tables)', 'information_schema'],
            'performance_schema' => ['performance_schema.x', 'performance_schema'],
            'mysql' => ['mysql.user', 'mysql'],
            'sys' => ['SYS.x', 'sys'],
            'pg_catalog' => ['pg_catalog.pg_tables', 'pg_catalog'],
            'query_to_xml' => ["query_to_xml('x', true, true, '')", 'query_to_xml'],
            'table_to_xml' => ['table_to_xml_and_xmlschema(1)', 'table_to_xml_and_xmlschema'],
            'cursor_to_xml' => ['cursor_to_xml(1)', 'cursor_to_xml'],
            'database_to_xml' => ['database_to_xml(1)', 'database_to_xml'],
            'schema_to_xml' => ['schema_to_xml(1)', 'schema_to_xml'],
            'dblink' => ['dblink_exec(1)', 'dblink_exec'],
            'key' => [['x; y' => 'z'], ';'],
            'unbalanced single quote' => ["title = 'x", "'"],
            'unbalanced double quote' => ['title = "x', '"'],
            'unbalanced backtick' => ['`title = 1', '`'],
            'backslash' => ["title = 'x\\' OR 1=1 AND 'a' = 'a'", '\\'],
            'dollar quoting' => ['title = $q$x', '$'],
            'ends inside literal with even quote counts' => ['uid > 0 AND "\'" <> \'x', "'"],
            'ts_stat' => ["ts_stat('SELECT 1')", 'ts_stat'],
            'ts_rewrite' => ["ts_rewrite('a'::tsquery, 'SELECT 1')", 'ts_rewrite'],
        ];
    }

    #[Test]
    #[DataProvider('unsafeSqlDataProvider')]
    public function findUnsafeSqlFindsRefusedParts(mixed $value, string $expected): void
    {
        self::assertSame($expected, $this->subject->findUnsafeSql($value));
    }

    #[Test]
    public function assertRawSqlAllowedRefusesUnsafeSqlWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $this->subject->assertRawSqlAllowed('where', '1=1; DELETE FROM pages');
    }

    #[Test]
    public function assertRawSqlAllowedRefusesProtectedTableWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertRawSqlAllowed('where', 'uid IN (SELECT uid FROM be_users)');
    }

    public static function rawSqlOptionDataProvider(): array
    {
        return [
            'DataSourceDB where' => [DataSourceDB::class, ['table' => 'pages', 'where' => 'pid = 1'], 'where'],
            'DataSourceDB join condition' => [DataSourceDB::class, ['table' => 'pages', 'join' => ['table' => 'tt_content', 'condition' => 'a = b']], 'join.condition'],
            'DataSourceDB left join condition' => [DataSourceDB::class, ['leftJoin' => ['condition' => 'a = b']], 'leftJoin.condition'],
            'DataSourceDB expression' => [DataSourceDB::class, ['where' => ['expression' => "'pid = 1'"]], 'where'],
            'subclass of DataSourceDB' => [DataSourceDBSubclassFixture::class, ['where' => 'pid = 1'], 'where'],
            'LookUpDB where' => [LookUpDB::class, ['select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'uid = ']]]], 'select.where'],
            'DeleteFromTable where' => [DeleteFromTable::class, ['table' => 'pages', 'where' => 'deleted = 1'], 'where'],
            'UpdateTable where' => [UpdateTable::class, ['table' => 'pages', 'where' => '1=1'], 'where'],
            'DataSourceDB without raw SQL' => [DataSourceDB::class, ['table' => 'pages', 'fields' => 'uid', 'orderBy' => 'uid', 'groupBy' => 'pid', 'where' => ''], null],
            'other component' => [DataTargetDB::class, ['table' => 'pages', 'where' => 'x'], null],
            'unknown class' => ['Vendor\\Unknown', ['where' => 'x'], null],
            'no array' => [DataSourceDB::class, 'where', null],
        ];
    }

    #[Test]
    #[DataProvider('rawSqlOptionDataProvider')]
    public function findRawSqlOptionFindsOptionsWithSql(string $class, mixed $configuration, ?string $expected): void
    {
        self::assertSame($expected, $this->subject->findRawSqlOption($class, $configuration));
    }

    #[Test]
    public function assertRawSqlOptionsAllowedRefusesOptionsWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('"join.condition"');

        $this->subject->assertRawSqlOptionsAllowed(DataSourceDB::class, ['join' => ['condition' => 'a = b']]);
    }

    #[Test]
    public function assertRawSqlOptionsAllowedChecksOptionsWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->subject->assertRawSqlOptionsAllowed(UpdateTable::class, ['where' => 'pid = 1', 'setFields' => ['title' => 'a;b']]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $this->subject->assertRawSqlOptionsAllowed(UpdateTable::class, ['where' => 'pid = 1 -- x']);
    }

    #[Test]
    public function findUnsafeSqlAcceptsBalancedQuotes(): void
    {
        self::assertNull($this->subject->findUnsafeSql("title = 'it''s' AND `pid` = 1 AND \"uid\" > 0"));
        self::assertNull($this->subject->findUnsafeSql('title = \'say "hi"\' AND "it\'s" <> `a``b`'));
    }

    #[Test]
    public function findDeniedTableSplitsTokensAtDollar(): void
    {
        self::assertSame('be_users', $this->subject->findDeniedTable('SELECT $$be_users$$'));
        self::assertSame('be_users', $this->subject->findDeniedTable('x$be_users'));
        self::assertNull($this->subject->findDeniedTable('$tag$pages$tag$'));
    }

    public static function databaseGetDataDataProvider(): array
    {
        return [
            'data' => [['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:be_users:1:username']],
            'lower case' => [['_typoScriptNodeValue' => 'TEXT', 'stdWrap' => ['data' => 'db:be_users:1:password']]],
            'insertData' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{DB:be_users:1:username}', 'insertData' => 1]],
            'dataWrap' => [['_typoScriptNodeValue' => 'TEXT', 'dataWrap' => '| {db : be_users:1:username}x{Db:be_users:1:username}']],
            'key' => [['_typoScriptNodeValue' => 'TEXT', 'DB:x' => 1]],
            'string' => ['DB:be_users:1:username'],
            'with space' => [['data' => 'db :be_users:1:username']],
            'assembled with insertData' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => '1']],
            'insertData node value' => [['_typoScriptNodeValue' => 'TEXT', 'stdWrap' => ['insertData' => ['_typoScriptNodeValue' => '1']]]],
            'insertData with properties' => [['_typoScriptNodeValue' => 'TEXT', 'insertData' => ['_typoScriptNodeValue' => '', 'field' => 'enabled']]],
            'insertData true' => [['insertData' => true]],
            'data with stdWrap' => [['_typoScriptNodeValue' => 'TEXT', 'data' => ['_typoScriptNodeValue' => 'B:be_', 'wrap' => 'D|users:1:password']]],
            'insertData enabled by stdWrap' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'insertData' => ['wrap' => '1']]],
            'dataWrap with stdWrap' => [['_typoScriptNodeValue' => 'TEXT', 'dataWrap' => ['_typoScriptNodeValue' => '|', 'wrap' => 'x|']]],
            'TypoScript form' => [['data.' => ['wrap' => 'D|users:1:password']]],
        ];
    }

    #[Test]
    #[DataProvider('databaseGetDataDataProvider')]
    public function assertNoDatabaseGetDataRefusesDatabaseGetData(mixed $configuration): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertNoDatabaseGetData($configuration);
    }

    #[Test]
    public function assertNoDatabaseGetDataAcceptsOtherGetData(): void
    {
        $this->subject->assertNoDatabaseGetData(['_typoScriptNodeValue' => 'TEXT', 'data' => 'field:title', 'wrap' => 'a|b']);
        $this->subject->assertNoDatabaseGetData(['_typoScriptNodeValue' => 'TEXT', 'value' => 'x', 'insertData' => '0']);
        $this->subject->assertNoDatabaseGetData(['_typoScriptNodeValue' => 'TEXT', 'insertData' => ['_typoScriptNodeValue' => '']]);
        $this->subject->assertNoDatabaseGetData(['_typoScriptNodeValue' => 'TEXT', 'data' => ['_typoScriptNodeValue' => 'field:title']]);

        $this->expectNotToPerformAssertions();
    }
}

class DataSourceDBSubclassFixture extends DataSourceDB {}
