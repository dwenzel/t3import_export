<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

use CPSIT\T3importExport\Tests\Unit\Traits\MockReflectionServiceTrait;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Article;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Comment;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Board;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Note;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\PlainHolder;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference as ExtbaseFileReference;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\PlainNested;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Thread;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\ProtectedUser;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \CPSIT\T3importExport\Security\TableAccessCheck
 */
class TableAccessCheckTest extends TestCase
{
    use MockReflectionServiceTrait;

    private TableAccessCheck $subject;

    private mixed $backupExtConf = null;

    protected function setUp(): void
    {
        $this->backupExtConf = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] ?? null;
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        $this->subject = new TableAccessCheck();
        $this->mockReflectionService();
    }

    protected function tearDown(): void
    {
        if ($this->backupExtConf === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export'] = $this->backupExtConf;
        }
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    public static function deniedTableDataProvider(): array
    {
        $data = [];
        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            $data[$table] = [$table];
        }

        return $data + [
            'upper case' => ['BE_USERS'],
            'mixed case' => ['Fe_Sessions'],
            'whitespace' => ['  be_groups '],
            'backticks' => ['`be_users`'],
            'double quotes' => ['"be_users"'],
            'single quotes' => ["'be_users'"],
            'square brackets' => ['[be_users]'],
            'schema.table' => ['db.be_users'],
            'quoted schema.table' => ['`db`.`be_users`'],
            'cache table' => ['cache_pages'],
            'cache table upper case' => ['CACHE_HASH'],
        ];
    }

    /**
     * @dataProvider deniedTableDataProvider
     * @covers ::isDenied
     */
    public function testIsDeniedReturnsTrueForProtectedTables(string $table): void
    {
        self::assertTrue($this->subject->isDenied($table));
    }

    public static function allowedTableDataProvider(): array
    {
        return [
            'pages' => ['pages'],
            'tt_content' => ['tt_content'],
            'news' => ['tx_news_domain_model_news'],
            'suffix' => ['be_users_extra'],
            'prefix' => ['my_be_users'],
            'fe_users' => ['fe_users'],
            'empty' => [''],
            'quotes only' => ['``'],
            'cache without underscore' => ['cachetable'],
            'other cache_ name' => ['cache_timeout'],
            'cache_tags' => ['cache_tags'],
            'schema.table' => ['db.tx_foo'],
        ];
    }

    /**
     * @dataProvider allowedTableDataProvider
     * @covers ::isDenied
     */
    public function testIsDeniedReturnsFalseForOtherTables(string $table): void
    {
        self::assertFalse($this->subject->isDenied($table));
    }

    /**
     * @covers ::isDenied
     */
    public function testConfiguredTablesAndPrefixesAreDenied(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            'tx_myext_token',
            ' TX_MYEXT_SECRET_* ',
        ];

        self::assertTrue($this->subject->isDenied('tx_myext_token'));
        self::assertTrue($this->subject->isDenied('TX_MYEXT_TOKEN'));
        self::assertTrue($this->subject->isDenied('tx_myext_secret_a'));
        self::assertTrue($this->subject->isDenied('tx_myext_secret_'));
        self::assertFalse($this->subject->isDenied('tx_myext_token_log'));
        self::assertFalse($this->subject->isDenied('tx_myext_other'));
    }

    /**
     * @covers ::isDenied
     */
    public function testConfigurationIsReadOnEachCall(): void
    {
        self::assertFalse($this->subject->isDenied('tx_myext_token'));
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_token'];
        self::assertTrue($this->subject->isDenied('tx_myext_token'));
    }

    public static function configurationNotRemovingDefaultsDataProvider(): array
    {
        return [
            'empty list' => [[]],
            'string instead of list' => ['be_users'],
            'null' => [null],
            'other tables' => [['tx_foo']],
            'default table with negation' => [['!be_users', '-be_users']],
        ];
    }

    /**
     * @dataProvider configurationNotRemovingDefaultsDataProvider
     * @covers ::isDenied
     */
    public function testConfigurationCannotRemoveDefaults(mixed $deniedTables): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = $deniedTables;

        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            self::assertTrue($this->subject->isDenied($table), $table);
        }
        self::assertTrue($this->subject->isDenied('cache_pages'));
    }

    /**
     * @covers ::isDenied
     */
    public function testInvalidConfigurationEntriesAreIgnored(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            42,
            null,
            ['tx_foo'],
            '',
            '   ',
            '*',
            'tx_valid',
        ];

        self::assertTrue($this->subject->isDenied('tx_valid'));
        self::assertFalse($this->subject->isDenied('tx_foo'));
        self::assertFalse($this->subject->isDenied('pages'));
        self::assertFalse($this->subject->isDenied('42'));
    }

    /**
     * @covers ::assertAllowed
     */
    public function testAssertAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"be_users" is protected');

        $this->subject->assertAllowed('`be_users`');
    }

    /**
     * @covers ::assertAllowed
     * @doesNotPerformAssertions
     */
    public function testAssertAllowedAcceptsOtherTables(): void
    {
        $this->subject->assertAllowed('tx_news_domain_model_news');
    }

    public static function configurationWithDeniedTableDataProvider(): array
    {
        return [
            'string' => ['be_users', 'be_users'],
            'nested value' => [['source' => ['config' => ['table' => 'BE_USERS']]], 'BE_USERS'],
            'key' => [['target' => ['fe_sessions' => ['a' => 'b']]], 'fe_sessions'],
            'quoted' => [['where' => '"be_users".uid = 1'], 'be_users'],
            'backticks' => [['join' => ['table' => '`be_groups`']], 'be_groups'],
            'schema.table' => [['table' => 'db.sys_registry'], 'sys_registry'],
            'subquery' => [['where' => 'uid IN (SELECT uid FROM be_users)'], 'be_users'],
            'fields' => [['fields' => 'uid, (SELECT password FROM be_users LIMIT 1) AS x'], 'be_users'],
            'cache table' => [['tables' => 'tx_foo,cache_hash'], 'cache_hash'],
            'deep' => [[1 => [2 => [3 => [4 => 'x tx_scheduler_task y']]]], 'tx_scheduler_task'],
        ];
    }

    /**
     * @dataProvider configurationWithDeniedTableDataProvider
     * @covers ::findDeniedTable
     */
    public function testFindDeniedTableFindsProtectedTables(mixed $configuration, string $expected): void
    {
        self::assertSame($expected, $this->subject->findDeniedTable($configuration));
    }

    public static function configurationWithoutDeniedTableDataProvider(): array
    {
        return [
            'null' => [null],
            'int' => [42],
            'empty array' => [[]],
            'similar names' => [[
                'table' => 'be_users_extra',
                'where' => 'my_be_users.uid = tx_news_domain_model_news.author',
                'tx_news_domain_model_news' => ['fields' => 'uid,title'],
            ]],
            'class names' => [['class' => 'CPSIT\\T3importExport\\Persistence\\DataTargetDB']],
            'cache fields of pages' => [[
                'table' => 'pages',
                'fields' => 'uid,title,cache_timeout,cache_tags',
                'mapping' => ['cache_timeout' => ['mapTo' => 'cache_tags']],
            ]],
            'non-string values' => [['table' => 1, 'flag' => true, 'x' => 1.5, 'y' => null]],
        ];
    }

    /**
     * @dataProvider configurationWithoutDeniedTableDataProvider
     * @covers ::findDeniedTable
     */
    public function testFindDeniedTableReturnsNullWithoutProtectedTables(mixed $configuration): void
    {
        self::assertNull($this->subject->findDeniedTable($configuration));
    }

    /**
     * @covers ::findDeniedTable
     */
    public function testFindDeniedTableRespectsConfiguredTables(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_secret_*'];

        self::assertSame(
            'tx_myext_secret_tokens',
            $this->subject->findDeniedTable(['where' => 'uid IN (SELECT foo FROM tx_myext_secret_tokens)'])
        );
    }

    private function mockDataMapFactory(): void
    {
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => new DataMap(
                $className,
                $className === ProtectedUser::class ? 'be_users' : 'tx_foo_domain_model_article'
            )
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
    }

    public static function graphWithProtectedObjectDataProvider(): array
    {
        return [
            'main object' => [static fn (): object => new ProtectedUser()],
            'property' => [static function (): object {
                $article = new Article();
                $article->author = new ProtectedUser();
                return $article;
            }],
            'object storage' => [static function (): object {
                $article = new Article();
                $article->related->attach(new ProtectedUser());
                return $article;
            }],
            'array' => [static function (): object {
                $article = new Article();
                $article->list = ['a' => [new ProtectedUser()]];
                return $article;
            }],
            'nested and cyclic' => [static function (): object {
                $article = new Article();
                $parent = new Article();
                $parent->parent = $article;
                $article->parent = $parent;
                $parent->author = new ProtectedUser();
                return $article;
            }],
        ];
    }

    /**
     * @dataProvider graphWithProtectedObjectDataProvider
     * @covers ::assertDomainObjectGraphAllowed
     */
    public function testAssertDomainObjectGraphAllowedRefusesRelatedObjectOfProtectedTable(\Closure $objectFactory): void
    {
        $this->mockDataMapFactory();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertDomainObjectGraphAllowed($objectFactory());
    }

    /**
     * @covers ::assertDomainObjectGraphAllowed
     */
    public function testAssertDomainObjectGraphAllowedAcceptsOtherObjectsAndSkipsLazyObjects(): void
    {
        $this->mockDataMapFactory();
        $article = new Article();
        $parent = new Article();
        $parent->parent = $article;
        $article->parent = $parent;
        $article->author = new \stdClass();
        $article->related->attach(new Article());
        $article->list = [new Article(), 'be_users'];
        $article->lazy = $this->getMockBuilder(LazyLoadingProxy::class)
            ->disableOriginalConstructor()
            ->getMock();
        $lazyStorage = $this->getMockBuilder(LazyObjectStorage::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isInitialized', 'toArray'])
            ->getMock();
        $lazyStorage->method('isInitialized')->willReturn(false);
        $lazyStorage->expects($this->never())->method('toArray');
        $article->related = $lazyStorage;

        $this->subject->assertDomainObjectGraphAllowed($article);
        self::assertTrue(true, 'no exception');
    }

    public function testInvalidUtf8IsTokenisedByteWise(): void
    {
        self::assertNull($this->subject->findDeniedTable("\xff"));
        self::assertNull($this->subject->findDeniedTable(['a' => "\xff\xfe", "\xff" => 'b']));
        self::assertSame('be_users', $this->subject->findDeniedTable("\xff x FROM be_users \xff"));
        self::assertSame('be_users', $this->subject->findDeniedTable(["\xff" => ['be_users' => 1]]));
    }

    public static function rawSqlAllowedValueDataProvider(): array
    {
        return [
            'not set' => [null, false],
            'true' => [true, true],
            'string 1' => ['1', false],
            'int 1' => [1, false],
            'string true' => ['true', false],
        ];
    }

    /**
     * @dataProvider rawSqlAllowedValueDataProvider
     */
    public function testIsRawSqlAllowedOnlyForBooleanTrue(mixed $value, bool $expected): void
    {
        if ($value !== null) {
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = $value;
        }

        self::assertSame($expected, $this->subject->isRawSqlAllowed());
    }

    public function testAssertRawSqlAllowedAcceptsEmptyValuesWithoutAllowRawSql(): void
    {
        foreach ([null, '', '  ', []] as $value) {
            $this->subject->assertRawSqlAllowed('where', $value);
        }
        self::assertFalse($this->subject->isRawSqlAllowed());
    }

    public function testAssertRawSqlAllowedRefusesSqlWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        $this->subject->assertRawSqlAllowed('where', 'uid = 1');
    }

    public static function allowedSqlDataProvider(): array
    {
        return [
            'comparison' => ['uid = 1 AND deleted = 0'],
            'similar words' => ['sys_language_uid = 0 AND copyright <> \'\' AND executed = 1 AND sysdate > 0'],
            'condition' => ['tx_foo.uid = tx_bar.foo'],
            'invalid utf-8' => ["title = '\xff'"],
        ];
    }

    /**
     * @dataProvider allowedSqlDataProvider
     */
    public function testAssertRawSqlAllowedAcceptsSqlWithAllowRawSql(string $sql): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->subject->assertRawSqlAllowed('where', $sql);
        self::assertTrue($this->subject->isRawSqlAllowed());
    }

    public static function deniedSqlDataProvider(): array
    {
        return [
            'statement separator' => ['uid = 1; DELETE FROM pages'],
            'line comment' => ['uid = 1 -- x'],
            'hash comment' => ['uid = 1 # x'],
            'block comment' => ['uid = 1 /* x */'],
            'end of block comment' => ['uid = 1 */'],
            'unicode identifier' => ['uid IN (SELECT uid FROM u&"\0062e_users")'],
            'unicode identifier with space' => ["uid = U& 'x'"],
            'prepare' => ['PREPARE s FROM @q'],
            'execute' => ['uid = 1 OR Execute(x)'],
            'deallocate' => ['DEALLOCATE x'],
            'handler' => ['HANDLER x'],
            'load_file' => ['title = LOAD_FILE(\'/etc/passwd\')'],
            'outfile' => ['1 INTO OUTFILE x'],
            'dumpfile' => ['1 INTO DUMPFILE x'],
            'infile' => ['INFILE'],
            'copy' => ['COPY x'],
            'lo_import' => ['lo_import(1)'],
            'lo_export' => ['lo_export(1)'],
            'pg_read_file' => ['pg_read_file(1)'],
            'pg_read_binary_file' => ['pg_read_binary_file(1)'],
            'pg_ls_dir' => ['pg_ls_dir(1)'],
            'pg_stat_file' => ['pg_stat_file(1)'],
            'information_schema' => ['uid IN (SELECT 1 FROM information_schema.tables)'],
            'performance_schema' => ['performance_schema.x'],
            'mysql' => ['mysql.user'],
            'sys' => ['sys.x'],
            'pg_catalog' => ['pg_catalog.pg_user'],
            'query_to_xml' => ['query_to_xml(x)'],
            'query_to_xml_and_xmlschema' => ['query_to_xml_and_xmlschema(x)'],
            'table_to_xml' => ['table_to_xml(x)'],
            'cursor_to_xml' => ['cursor_to_xml(x)'],
            'database_to_xml' => ['database_to_xml(x)'],
            'schema_to_xml' => ['schema_to_xml(x)'],
            'dblink' => ['dblink_exec(x)'],
        ];
    }

    /**
     * @dataProvider deniedSqlDataProvider
     */
    public function testAssertRawSqlAllowedRefusesDeniedSqlWithAllowRawSql(string $sql): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        $this->subject->assertRawSqlAllowed('where', $sql);
    }

    public function testAssertRawSqlAllowedRefusesProtectedTableWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertRawSqlAllowed('where', 'uid IN (SELECT uid FROM be_users)');
    }

    public function testAssertRawSqlAllowedChecksConditionsOfLookUpWhere(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $where = [
            'AND' => ['condition' => 'uid = ', 'value' => 'a;b', 'prefix' => '#'],
            'IN' => ['field' => 'uid;', 'values' => ['field' => 'x']],
        ];
        self::assertSame(['uid = ', 'uid;'], $this->subject->getRawSqlFragments($where));
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        $this->subject->assertRawSqlAllowed('select.where', $where);
    }

    public function testFindRawSqlOptionsReturnsSqlOptionsOfKnownComponents(): void
    {
        $settings = [
            'label' => 'x',
            'source' => ['config' => ['table' => 'tx_foo', 'where' => 'uid = 1', 'fields' => 'uid']],
            'target' => ['class' => 'CPSIT\\T3importExport\\Persistence\\DataTargetDB', 'config' => ['where' => 'x']],
            'preProcessors' => [
                '10' => ['class' => 'CPSIT\\T3importExport\\Component\\PreProcessor\\LookUpDB', 'config' => ['select' => ['where' => ['AND' => ['condition' => 'a=']], 'join' => ['condition' => 'a = b']]]],
                '20' => ['class' => 'CPSIT\\T3importExport\\Component\\PreProcessor\\RenderContent', 'config' => ['fields' => ['x' => ['select' => ['where' => 'x']]]]],
            ],
            'initializers' => [
                '10' => ['class' => '\\CPSIT\\T3importExport\\Component\\Initializer\\DeleteFromTable', 'config' => ['where' => '1=1']],
                '20' => ['class' => 'CPSIT\\T3importExport\\Component\\Initializer\\UpdateTable', 'config' => ['where' => '']],
            ],
        ];

        self::assertSame(
            [
                'source.config.where' => 'uid = 1',
                'initializers.10.config.where' => '1=1',
                'preProcessors.10.config.select.where' => ['AND' => ['condition' => 'a=']],
                'preProcessors.10.config.select.join.condition' => 'a = b',
            ],
            $this->subject->findRawSqlOptions($settings)
        );
    }

    private function mockPathMapping(): void
    {
        $articleMap = new DataMap(Article::class, 'tx_foo_domain_model_article');
        $authorColumn = new ColumnMap('author');
        $authorColumn->setChildTableName('be_users');
        $articleMap->addColumnMap('author', $authorColumn);
        $parentColumn = new ColumnMap('parent');
        $parentColumn->setChildTableName('tx_foo_domain_model_article');
        $articleMap->addColumnMap('parent', $parentColumn);
        $relatedColumn = new ColumnMap('related');
        $relatedColumn->setChildTableName('tx_foo_domain_model_article');
        $relatedColumn->setRelationTableName('tx_foo_article_mm');
        $articleMap->addColumnMap('related', $relatedColumn);
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => $className === Article::class
                ? $articleMap
                : new DataMap($className, $className === ProtectedUser::class ? 'be_users' : 'tx_other')
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        $dataMapper = $this->createMock(DataMapper::class);
        $dataMapper->method('getType')->willReturnCallback(
            static fn (string $className, string $propertyName): string => $propertyName === 'author'
                ? ProtectedUser::class
                : Article::class
        );
        for ($i = 0; $i < 5; $i++) {
            GeneralUtility::addInstance(DataMapper::class, $dataMapper);
        }
    }

    public static function protectedPropertyPathDataProvider(): array
    {
        return [
            'relation' => ['author'],
            'relation of relation' => ['parent.author'],
            'field of relation' => ['parent.author.username'],
            'deep' => ['related.parent.author.uid'],
        ];
    }

    /**
     * @dataProvider protectedPropertyPathDataProvider
     */
    public function testAssertPropertyPathAllowedRefusesPathToProtectedTable(string $path): void
    {
        $this->mockPathMapping();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertPropertyPathAllowed(Article::class, $path);
    }

    public function testAssertPropertyPathAllowedAcceptsOtherPaths(): void
    {
        $this->mockPathMapping();
        foreach (['title', 'parent.title', 'related.parent.title', 'unknown.author'] as $path) {
            $this->subject->assertPropertyPathAllowed(Article::class, $path);
        }
        self::assertTrue(true, 'no exception');
    }

    public static function addendumFourDeniedSqlDataProvider(): array
    {
        return [
            'unbalanced single quote' => ["title = 'x"],
            'unbalanced double quote' => ['title = "x'],
            'unbalanced backtick' => ['`title = 1'],
            'backslash' => ["title = 'a\\' OR 1=1"],
            'dollar quoting' => ['title = $$x$$'],
            'ts_stat' => ['uid IN (SELECT 1 FROM ts_stat(x))'],
            'ts_rewrite' => ['ts_rewrite(x)'],
        ];
    }

    /**
     * @dataProvider addendumFourDeniedSqlDataProvider
     */
    public function testAddendumFourSqlIsRefused(string $sql): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        $this->subject->assertRawSqlAllowed('where', $sql);
    }

    public function testBalancedQuotesAreAccepted(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->subject->assertRawSqlAllowed('where', "title = 'O''Brien' AND \"a\" = `b`");
        self::assertTrue(true, 'no exception');
    }

    public function testProtectedTableInDollarQuotedTokenIsFound(): void
    {
        self::assertSame('$x$be_users$x$', $this->subject->findDeniedTable('SELECT $x$be_users$x$'));
    }

    public function testConditionTableIsRawSqlFragment(): void
    {
        self::assertSame(['1=1'], $this->subject->getRawSqlFragments(['table' => '1=1']));
    }

    public static function getDataDbDataProvider(): array
    {
        return [
            'data' => [['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:be_users:1:password']],
            'lower case with space' => [['_typoScriptNodeValue' => 'TEXT', 'data' => 'db :be_users:1:password']],
            'insertData' => [['_typoScriptNodeValue' => 'TEXT', 'value' => 'x {DB:be_users:1:password}', 'insertData' => '1']],
            'dataWrap' => [['_typoScriptNodeValue' => 'TEXT', 'dataWrap' => '{db:be_users:1:password}']],
        ];
    }

    /**
     * @dataProvider getDataDbDataProvider
     */
    public function testAssertNoDatabaseGetDataRefusesDB(array $typoScript): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertNoDatabaseGetData('where', $typoScript);
    }

    public function testAssertNoDatabaseGetDataAcceptsOtherGetData(): void
    {
        $this->subject->assertNoDatabaseGetData('where', ['_typoScriptNodeValue' => 'TEXT', 'data' => 'date:U', 'wrap' => 'mydb:|']);
        self::assertTrue(true, 'no exception');
    }

    public function testAssertClassAllowedRefusesUnknownClass(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_RESOLVED);

        $this->subject->assertClassAllowed('Vendor\\Ext\\Domain\\Repository\\BackendUser');
    }

    public function testAssertClassAllowedReturnsDeclaredClassName(): void
    {
        $this->mockDataMapFactory();
        self::assertSame(Article::class, $this->subject->assertClassAllowed('\\' . strtoupper(Article::class)));
    }

    public static function componentConfigurationDataProvider(): array
    {
        return [
            'converter target class' => [
                ['converters' => ['10' => ['class' => 'CPSIT\\T3importExport\\Component\\Converter\\ArrayToDomainObject', 'config' => ['targetClass' => ProtectedUser::class]]]],
                TableAccessCheck::ERROR_TABLE_DENIED,
            ],
            'object class of the default target' => [
                ['target' => ['object' => ['class' => ProtectedUser::class]]],
                TableAccessCheck::ERROR_TABLE_DENIED,
            ],
            'repository source with repository namespace' => [
                ['source' => ['class' => 'CPSIT\\T3importExport\\Persistence\\DataSourceDynamicRepository', 'config' => ['class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Security\\Domain\\Repository\\Member']]],
                TableAccessCheck::ERROR_CLASS_NOT_RESOLVED,
            ],
            'getData DB in the default source' => [
                ['source' => ['config' => ['where' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:be_users:1:uid']]]],
                TableAccessCheck::ERROR_GETDATA_DB,
            ],
        ];
    }

    /**
     * @dataProvider componentConfigurationDataProvider
     */
    public function testAssertComponentConfigurationAllowedRefuses(array $settings, int $code): void
    {
        $this->mockDataMapFactory();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode($code);

        $this->subject->assertComponentConfigurationAllowed($settings);
    }

    public function testAssertComponentConfigurationAllowedAcceptsOtherClasses(): void
    {
        $this->mockDataMapFactory();
        $this->subject->assertComponentConfigurationAllowed([
            'source' => ['class' => 'CPSIT\\T3importExport\\Persistence\\DataSourceDynamicRepository', 'config' => ['class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Security\\Domain\\Model\\Member']],
            'target' => ['object' => ['class' => Article::class]],
            'converters' => ['10' => ['class' => 'CPSIT\\T3importExport\\Component\\Converter\\ArrayToDomainObject', 'config' => ['targetClass' => Article::class]]],
        ]);
        self::assertTrue(true, 'no exception');
    }

    public static function classWithRelationToProtectedTableDataProvider(): array
    {
        return [
            'lazy relation' => [Comment::class],
            'relation of a related model' => [Thread::class],
        ];
    }

    /**
     * @dataProvider classWithRelationToProtectedTableDataProvider
     */
    public function testAssertClassAllowedRefusesRelationsToProtectedTable(string $className): void
    {
        $this->mockDataMapFactory();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertClassAllowed($className);
    }

    public function testAssertClassAllowedRefusesColumnMapToProtectedTable(): void
    {
        $articleMap = new DataMap(Article::class, 'tx_foo_domain_model_article');
        $column = new ColumnMap('author');
        $column->setRelationTableName('be_groups');
        $articleMap->addColumnMap('author', $column);
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => $className === Article::class
                ? $articleMap
                : new DataMap($className, 'tx_other')
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertClassAllowed(Article::class);
    }

    public function testNewSafetyNetWordsAreRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        foreach (['pg_ls_waldir()', 'pg_ls_logdir()', 'PG_LS_TMPDIR()', 'load_extension(x)'] as $sql) {
            try {
                $this->subject->assertRawSqlAllowed('where', $sql);
                self::fail('Expected exception for ' . $sql);
            } catch (InvalidConfigurationException $exception) {
                self::assertSame(TableAccessCheck::ERROR_RAW_SQL_DENIED, $exception->getCode(), $sql);
            }
        }
    }

    public static function insertDataDataProvider(): array
    {
        return [
            'assembled at render time' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => '1']],
            'object form' => [['_typoScriptNodeValue' => 'TEXT', 'insertData' => ['_typoScriptNodeValue' => '1', 'x' => 'y']]],
            'other case' => [['_typoScriptNodeValue' => 'TEXT', 'InsertData' => 1]],
            'nested' => [['_typoScriptNodeValue' => 'COA', '10' => ['_typoScriptNodeValue' => 'TEXT', 'stdWrap' => ['insertData' => 'true']]]],
            'object without value' => [['_typoScriptNodeValue' => 'TEXT', 'insertData' => ['if' => 'x']]],
        ];
    }

    /**
     * @dataProvider insertDataDataProvider
     */
    public function testAssertNoDatabaseGetDataRefusesInsertData(array $typoScript): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertNoDatabaseGetData('where', $typoScript);
    }

    public function testAssertNoDatabaseGetDataAcceptsDisabledInsertData(): void
    {
        $this->subject->assertNoDatabaseGetData('where', ['_typoScriptNodeValue' => 'TEXT', 'insertData' => '0']);
        $this->subject->assertNoDatabaseGetData('where', ['_typoScriptNodeValue' => 'TEXT', 'insertData' => '']);
        self::assertTrue(true, 'no exception');
    }

    public static function renderedComponentConfigurationDataProvider(): array
    {
        return [
            'RenderContent with insertData' => [['preProcessors' => ['10' => [
                'class' => 'CPSIT\\T3importExport\\Component\\PreProcessor\\RenderContent',
                'config' => ['fields' => ['title' => ['_typoScriptNodeValue' => 'TEXT', 'field' => 'title', 'insertData' => '1']]],
            ]]]],
            'RenderContent with DB' => [['preProcessors' => ['10' => [
                'class' => 'CPSIT\\T3importExport\\Component\\PreProcessor\\RenderContent',
                'config' => ['fields' => ['title' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:pages:1:title']]],
            ]]]],
            'disable of a converter' => [['converters' => ['10' => [
                'class' => 'Foo',
                'config' => ['disable' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'db:pages:1:hidden']],
            ]]]],
            'disable of the target' => [['target' => [
                'config' => ['disable' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'insertData' => '1']],
            ]]],
        ];
    }

    /**
     * @dataProvider renderedComponentConfigurationDataProvider
     */
    public function testAssertComponentConfigurationAllowedRefusesGetDataInRenderedTypoScript(array $settings): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertComponentConfigurationAllowed($settings);
    }

    public static function assembledGetDataDataProvider(): array
    {
        return [
            'data assembled with data.wrap' => [['_typoScriptNodeValue' => 'TEXT', 'data' => ['_typoScriptNodeValue' => 'B:be_', 'wrap' => 'D|users:1:password']]],
            'insertData switched on with insertData.wrap' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => ['_typoScriptNodeValue' => '0', 'wrap' => '1']]],
            'insertData. without value' => [['_typoScriptNodeValue' => 'TEXT', 'insertData.' => ['wrap' => '1']]],
            'dataWrap with properties' => [['_typoScriptNodeValue' => 'TEXT', 'stdWrap' => ['dataWrap' => ['_typoScriptNodeValue' => '{field:x}', 'wrap' => 'x']]]],
        ];
    }

    /**
     * @dataProvider assembledGetDataDataProvider
     */
    public function testAssertNoDatabaseGetDataRefusesPropertiesOfGetDataProperties(array $typoScript): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertNoDatabaseGetData('fields', $typoScript);
    }

    public function testAssertComponentConfigurationAllowedRefusesAssembledGetDataInDisable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->subject->assertComponentConfigurationAllowed(['finishers' => ['10' => [
            'class' => 'Foo',
            'config' => ['disable' => ['_typoScriptNodeValue' => 'TEXT', 'data' => ['_typoScriptNodeValue' => 'B:be_', 'wrap' => 'D|users:1:admin']]],
        ]]]);
    }

    public function testAssertClassAllowedFollowsGroupRelationWithoutChildTable(): void
    {
        $boardMap = new DataMap(Board::class, 'tx_foo_domain_model_board');
        $column = new ColumnMap('top_thread');
        $boardMap->addColumnMap('topThread', $column);
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => match ($className) {
                Board::class => $boardMap,
                ProtectedUser::class => new DataMap($className, 'be_users'),
                default => new DataMap($className, 'tx_other'),
            }
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertClassAllowed(Board::class);
    }

    public function testAssertClassAllowedRefusesTheSameClassAgain(): void
    {
        $this->mockDataMapFactory();
        $refusals = 0;
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->subject->assertClassAllowed(Thread::class);
            } catch (InvalidConfigurationException $exception) {
                self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
                $refusals++;
            }
        }

        self::assertSame(2, $refusals);
    }

    public function testAssertRawSqlAllowedRefusesFragmentWhichEndsInsideALiteral(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        $this->subject->assertRawSqlAllowed('where', 'uid > 0 AND "\'" <> \'x');
    }

    public function testAssertRawSqlAllowedAcceptsQuotesInsideLiterals(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->subject->assertRawSqlAllowed('where', 'title = \'it\'\'s\' AND note <> \'"\' AND `pid` = 1');
        self::assertTrue(true, 'no exception');
    }

    public function testAssertClassAllowedRefusesNestedPlainClassWithProtectedModel(): void
    {
        $this->mockDataMapFactory();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertClassAllowed(PlainHolder::class);
    }

    public function testAssertPropertyTypesAllowedRefusesNestedPlainClassWithProtectedModel(): void
    {
        $this->mockDataMapFactory();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertPropertyTypesAllowed(PlainHolder::class, ['title', 'nested']);
    }

    public function testAssertDomainObjectGraphAllowedDoesNotEnterPlainObjects(): void
    {
        $this->mockDataMapFactory();
        $nested = new PlainNested();
        $nested->setUser(new ProtectedUser());
        $holder = new PlainHolder();
        $holder->nested = $nested;

        $this->subject->assertDomainObjectGraphAllowed($holder);
        self::assertTrue(true, 'plain objects are covered by the class check, not at runtime');
    }

    public function testAssertDomainObjectGraphAllowedDoesNotEnterResourcesOfFileReferences(): void
    {
        $this->mockDataMapFactory();
        $resource = $this->createMock(CoreFileReference::class);
        $resource->expects($this->never())->method($this->anything());
        $fileReference = new ExtbaseFileReference();
        $reflection = new \ReflectionProperty(ExtbaseFileReference::class, 'originalResource');
        $reflection->setValue($fileReference, $resource);
        $article = new Article();
        $article->author = $fileReference;

        $start = microtime(true);
        $this->subject->assertDomainObjectGraphAllowed($article);
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    public function testAssertDomainObjectGraphAllowedRefusesTooDeeplyNestedArrays(): void
    {
        $this->mockDataMapFactory();
        $list = [];
        for ($i = 0; $i < 70; $i++) {
            $list = [$list];
        }
        $article = new Article();
        $article->list = $list;
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertDomainObjectGraphAllowed($article);
    }

    public function testAssertPropertyTypesAllowedSkipsClassesWhichCannotBeResolved(): void
    {
        $reflectionService = $this->createMock(ReflectionService::class);
        $reflectionService->method('getClassSchema')->willThrowException(new \RuntimeException('unusual annotation'));
        GeneralUtility::setSingletonInstance(ReflectionService::class, $reflectionService);

        $this->subject->assertPropertyTypesAllowed(PlainHolder::class, ['nested']);
        self::assertTrue(true, 'no exception');
    }

    public function testAssertClassAllowedFollowsTransientPropertyWithoutColumnMap(): void
    {
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => new DataMap(
                $className,
                $className === ProtectedUser::class ? 'be_users' : 'tx_foo_domain_model_note'
            )
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertClassAllowed(Note::class);
    }
}
