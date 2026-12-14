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

use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\Initializer\TruncateTables;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Component\PreProcessor\RenderContent;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Factory\FactoryFactory;
use CPSIT\T3importExport\Factory\FactoryInterface;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\Query\QueryFacade;
use CPSIT\T3importExport\Persistence\Query\QueryInterface;
use CPSIT\T3importExport\Persistence\Query\SelectJoinQuery;
use CPSIT\T3importExport\Persistence\Query\SelectQuery;
use CPSIT\T3importExport\Property\TypeConverter\PersistentObjectConverter;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\DummyDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RelatedDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RelatedDomainObjectRepository;
use CPSIT\T3importExport\Tests\Unit\Traits\MockDatabaseTrait;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\BackendUser;
use TYPO3\CMS\Extbase\Domain\Model\FrontendUser;
use TYPO3\CMS\Extbase\Object\ObjectManager;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Persistence\Generic\QuerySettingsInterface;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface as ExtbaseQueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * The database components refuse protected tables before the database is
 * used (TableAccessCheck); other tables are used as before.
 */
class ProtectedTablesInComponentsTest extends TestCase
{
    use MockDatabaseTrait;

    protected function setUp(): void
    {
        $this->mockConnectionService();
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']
        );
        parent::tearDown();
    }

    private function expectTableDenied(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
    }

    private function expectNoConnection(): void
    {
        $this->connectionPool->expects($this->never())->method('getConnectionForTable');
    }

    /**
     * @test
     */
    public function dataTargetDBRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();

        (new DataTargetDB($this->connectionPool, $this->connectionService))
            ->persist(['username' => 'foo'], [DataTargetDB::FIELD_TABLE => 'be_users']);
    }

    /**
     * @test
     */
    public function dataTargetDBRefusesTableOfExtensionConfiguration(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_foo_*'];
        $this->expectNoConnection();
        $this->expectTableDenied();

        (new DataTargetDB($this->connectionPool, $this->connectionService))
            ->persist(['title' => 'foo'], [DataTargetDB::FIELD_TABLE => 'tx_foo_secret']);
    }

    /**
     * @test
     */
    public function dataTargetDBWritesOtherTable(): void
    {
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with('tx_news_domain_model_news')
            ->willReturn($this->connection);
        $this->connection->expects($this->once())
            ->method('insert')
            ->with('tx_news_domain_model_news', ['title' => 'foo']);

        self::assertTrue(
            (new DataTargetDB($this->connectionPool, $this->connectionService))
                ->persist(['title' => 'foo'], [DataTargetDB::FIELD_TABLE => 'tx_news_domain_model_news'])
        );
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => '`be_sessions`']);
    }

    public function protectedQueryConfigurationDataProvider(): array
    {
        return [
            'table' => [SelectQuery::class, [QueryInterface::TABLE => 'be_users']],
            'table upper case' => [SelectQuery::class, [QueryInterface::TABLE => 'BE_USERS']],
            'schema.table' => [SelectQuery::class, [QueryInterface::TABLE => 'db.be_users']],
            'cache table' => [SelectQuery::class, [QueryInterface::TABLE => 'cache_pages']],
            'join table' => [
                SelectJoinQuery::class,
                [
                    QueryInterface::TABLE => 'pages',
                    QueryInterface::LEFT_JOIN => [
                        QueryInterface::FROM_ALIAS => 'p',
                        QueryInterface::TABLE => 'be_groups',
                        QueryInterface::ALIAS => 'g',
                        QueryInterface::JOIN_CONDITION => 'g.uid = p.perms_groupid',
                    ],
                ],
            ],
        ];
    }

    /**
     * @test
     * @dataProvider protectedQueryConfigurationDataProvider
     * @param class-string<SelectQuery|SelectJoinQuery> $queryClass
     */
    public function queriesRefuseProtectedTables(string $queryClass, array $configuration): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();

        (new $queryClass($this->connectionPool, $this->connectionService))->withConfiguration($configuration);
    }

    /**
     * @test
     */
    public function queryUsesOtherTable(): void
    {
        $queryBuilder = $this->getMockBuilder(QueryBuilder::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->connection->method('createQueryBuilder')->willReturn($queryBuilder);
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with('pages')
            ->willReturn($this->connection);

        $query = (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration([QueryInterface::TABLE => 'pages']);

        self::assertSame($queryBuilder, $query->build());
    }

    /**
     * @test
     */
    public function queryFacadeRefusesProtectedTable(): void
    {
        $this->expectTableDenied();

        (new QueryFacade())->getQueryResultByConfig(
            [QueryInterface::TYPE => QueryInterface::TYPE_SELECT, QueryInterface::TABLE => 'sys_registry']
        );
    }

    /**
     * @test
     */
    public function lookUpDBRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();
        $record = ['author' => 1];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            [
                'targetField' => 'author',
                'select' => [
                    'table' => 'be_users',
                    'where' => ['AND' => ['condition' => 'uid=', 'value' => 'author']],
                ],
            ],
            $record
        );
    }

    /**
     * @test
     */
    public function deleteFromTableRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();
        $records = [];

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'fe_sessions', 'where' => '1=1'], $records);
    }

    /**
     * @test
     */
    public function updateTableRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();
        $records = [];

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'setFields' => ['admin' => 1]], $records);
    }

    /**
     * @test
     */
    public function updateTableUpdatesOtherTable(): void
    {
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with('tx_foo')
            ->willReturn($this->connection);
        $this->connection->expects($this->once())
            ->method('update')
            ->with('tx_foo', ['hidden' => 1], ['1=1']);
        $records = [];

        self::assertTrue(
            (new UpdateTable($this->connectionPool, $this->connectionService))
                ->process(['table' => 'tx_foo', 'setFields' => ['hidden' => 1], 'types' => ['hidden' => 'int']], $records)
        );
    }

    /**
     * @test
     */
    public function insertMultipleRefusesProtectedTable(): void
    {
        $this->expectNoConnection();
        $this->expectTableDenied();
        $records = [];

        (new InsertMultiple($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_scheduler_task', 'fields' => 'uid', 'rows' => ['1']], $records);
    }

    /**
     * @test
     */
    public function truncateTablesRefusesProtectedTableBeforeTruncatingAnyTable(): void
    {
        $this->expectNoConnection();
        $this->connection->expects($this->never())->method('truncate');
        $this->expectTableDenied();
        $records = [];

        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process([TruncateTables::KEY_TABLES => 'tx_foo, sys_file_storage'], $records);
    }

    /**
     * @test
     */
    public function truncateTablesTruncatesOtherTables(): void
    {
        $this->connectionPool->expects($this->exactly(2))
            ->method('getConnectionForTable')
            ->willReturn($this->connection);
        $this->connection->expects($this->exactly(2))
            ->method('truncate')
            ->withConsecutive(['tx_foo'], ['tx_bar']);
        $records = [];

        self::assertTrue(
            (new TruncateTables($this->connectionPool, $this->connectionService))
                ->process([TruncateTables::KEY_TABLES => 'tx_foo, tx_bar'], $records)
        );
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesClassInProtectedTable(): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap'])
            ->getMock();
        // no relations
        $dataMapper->method('getDataMap')->willReturn(new DataMap('Foo', 'tx_foo'));
        $dataMapper->expects($this->once())
            ->method('convertClassNameToTableName')
            ->with(DummyDomainObject::class)
            ->willReturn('be_users');
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
        $this->expectTableDenied();

        (new DataSourceDynamicRepository())->getRecords(['class' => DummyDomainObject::class]);
    }

    /**
     * @test
     */
    public function transferTaskFactoryRefusesTaskWithProtectedTableInConfiguration(): void
    {
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->expects($this->never())->method('get');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_DENIED);
        $this->expectExceptionMessage('The task "foo" was refused: its configuration uses the protected table "be_users".');

        (new TransferTaskFactory($factoryFactory))->get(
            [
                'source' => [
                    'class' => DataSourceDB::class,
                    'config' => [
                        'table' => 'pages',
                        'where' => 'uid IN (SELECT uid FROM be_users)',
                    ],
                ],
                'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'tx_foo']],
            ],
            'foo'
        );
    }

    /**
     * @test
     */
    public function transferTaskFactoryDoesNotScanLabelAndDescriptionOfTheTask(): void
    {
        $componentFactory = $this->getMockBuilder(FactoryInterface::class)->getMock();
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->method('get')->willReturn($componentFactory);
        $componentFactory->method('get')->willReturnOnConsecutiveCalls(
            $this->getMockBuilder(DataTargetInterface::class)->getMock(),
            $this->getMockBuilder(DataSourceInterface::class)->getMock()
        );

        $task = (new TransferTaskFactory($factoryFactory))->get(
            [
                'label' => 'Export of be_users',
                'description' => 'Reads be_users',
                'source' => ['config' => ['table' => 'pages']],
                'target' => ['config' => ['table' => 'tx_foo']],
            ],
            'foo'
        );

        self::assertSame('Reads be_users', $task->getDescription());
    }

    /**
     * @test
     */
    public function transferTaskFactoryScansNestedLabels(): void
    {
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->expects($this->never())->method('get');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_DENIED);

        (new TransferTaskFactory($factoryFactory))->get(
            [
                'source' => ['config' => ['table' => 'pages', 'label' => 'be_users']],
                'target' => ['config' => ['table' => 'tx_foo']],
            ],
            'foo'
        );
    }

    private function allowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
    }

    private function expectRawSql(int $code): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode($code);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'where' => 'deleted = 0']);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesForbiddenSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'where' => 'deleted = 0; SELECT 1']);
    }

    /**
     * @test
     */
    public function queriesRefuseWhereWithoutAllowRawSql(): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration([QueryInterface::TABLE => 'pages', QueryInterface::WHERE => 'deleted = 0']);
    }

    /**
     * @test
     */
    public function queriesRefuseForbiddenJoinConditionWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        (new SelectJoinQuery($this->connectionPool, $this->connectionService))->withConfiguration([
            QueryInterface::TABLE => 'pages',
            QueryInterface::LEFT_JOIN => [
                QueryInterface::FROM_ALIAS => 'p',
                QueryInterface::TABLE => 'tt_content',
                QueryInterface::ALIAS => 'c',
                QueryInterface::JOIN_CONDITION => 'c.pid = p.uid -- x',
            ],
        ]);
    }

    /**
     * @test
     */
    public function queriesUseWhereWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $queryBuilder = $this->getMockBuilder(QueryBuilder::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->connection->method('createQueryBuilder')->willReturn($queryBuilder);
        $this->connectionPool->method('getConnectionForTable')->willReturn($this->connection);

        $query = (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration([QueryInterface::TABLE => 'pages', QueryInterface::WHERE => 'deleted = 0']);

        self::assertSame($queryBuilder, $query->build());
    }

    public function lookUpDBRawSqlDataProvider(): array
    {
        return [
            'where string' => [['where' => 'deleted = 0'], 'select.where'],
            'condition' => [['where' => ['AND' => ['condition' => 'deleted = 0 AND uid=', 'value' => 'id']]], 'select.where.AND.condition'],
            'prefix' => [['where' => ['OR' => ['prefix' => 'x', 'value' => 'id']]], 'select.where.OR.prefix'],
            'IN field' => [['where' => ['IN' => ['field' => 'uid', 'values' => ['field' => 'ids']]]], 'select.where.IN.field'],
            'join condition' => [['type' => 'selectJoin', 'leftJoin' => ['condition' => 'a.uid = b.pid']], 'select.leftJoin.condition'],
        ];
    }

    /**
     * @test
     * @dataProvider lookUpDBRawSqlDataProvider
     */
    public function lookUpDBRefusesSqlWithoutAllowRawSql(array $select, string $option): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('"' . $option . '"');
        $record = ['id' => 1, 'ids' => [1]];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'foo', 'select' => ['table' => 'pages'] + $select],
            $record
        );
    }

    /**
     * @test
     */
    public function lookUpDBRefusesForbiddenSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $record = ['id' => 1];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            [
                'targetField' => 'foo',
                'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'uid IN (SELECT 1 FROM sys.x) AND uid=', 'value' => 'id']]],
            ],
            $record
        );
    }

    /**
     * @test
     */
    public function deleteFromTableRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $records = [];

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => '1=1'], $records);
    }

    /**
     * @test
     */
    public function deleteFromTableRefusesForbiddenSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $records = [];

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => 'uid IN (SELECT 1 FROM information_schema.tables)'], $records);
    }

    public function taskWithRawSqlDataProvider(): array
    {
        return [
            'source without class' => [['source' => ['config' => ['table' => 'pages', 'where' => 'deleted = 0']]]],
            'source DataSourceDB' => [['source' => ['class' => DataSourceDB::class, 'config' => ['table' => 'pages', 'where' => 'deleted = 0']]]],
            'LookUpDB' => [[
                'preProcessors' => [10 => ['class' => LookUpDB::class, 'config' => ['select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'uid=']]]]]],
            ]],
            'DeleteFromTable' => [[
                'initializers' => [10 => ['class' => DeleteFromTable::class, 'config' => ['table' => 'tx_foo', 'where' => 'hidden = 1']]],
            ]],
        ];
    }

    /**
     * @test
     * @dataProvider taskWithRawSqlDataProvider
     */
    public function transferTaskFactoryRefusesTaskWithSqlWithoutAllowRawSql(array $settings): void
    {
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->expects($this->never())->method('get');
        $this->expectRawSql(TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL);
        $this->expectExceptionMessage('The task "foo" was refused.');

        (new TransferTaskFactory($factoryFactory))->get(
            $settings + ['source' => ['config' => ['table' => 'pages']], 'target' => ['config' => ['table' => 'tx_foo']]],
            'foo'
        );
    }

    /**
     * @test
     */
    public function transferTaskFactoryRefusesTaskWithForbiddenSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->expects($this->never())->method('get');
        $this->expectRawSql(TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL);

        (new TransferTaskFactory($factoryFactory))->get(
            [
                'source' => ['config' => ['table' => 'pages', 'where' => 'deleted = 0 /* x */']],
                'target' => ['config' => ['table' => 'tx_foo']],
            ],
            'foo'
        );
    }

    /**
     * @test
     */
    public function transferTaskFactoryCreatesTaskWithSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $componentFactory = $this->getMockBuilder(FactoryInterface::class)->getMock();
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->method('get')->willReturn($componentFactory);
        $componentFactory->method('get')->willReturnOnConsecutiveCalls(
            $this->getMockBuilder(DataTargetInterface::class)->getMock(),
            $this->getMockBuilder(DataSourceInterface::class)->getMock()
        );

        $task = (new TransferTaskFactory($factoryFactory))->get(
            [
                'source' => ['config' => ['table' => 'pages', 'where' => 'deleted = 0']],
                'target' => ['config' => ['table' => 'tx_foo']],
            ],
            'foo'
        );

        self::assertSame('foo', $task->getIdentifier());
    }

    /**
     * @test
     */
    public function persistentObjectConverterRefusesProtectedTargetType(): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap'])
            ->getMock();
        // no relations
        $dataMapper->method('getDataMap')->willReturn(new DataMap('Foo', 'tx_foo'));
        $dataMapper->method('convertClassNameToTableName')->willReturn('be_users');
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
        $this->expectTableDenied();

        (new PersistentObjectConverter())->convertFrom(1, DummyDomainObject::class);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesPropertyPathThroughProtectedTable(): void
    {
        $columnMap = new ColumnMap('cruser_id', 'owner');
        $columnMap->setChildTableName('be_users');
        $dataMap = $this->getMockBuilder(DataMap::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getColumnMap'])
            ->getMock();
        $dataMap->method('getColumnMap')->willReturnCallback(
            static fn (string $propertyName): ?ColumnMap => $propertyName === 'owner' ? $columnMap : null
        );
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap', 'getType'])
            ->getMock();
        $dataMapper->method('convertClassNameToTableName')->willReturn('tx_foo');
        $dataMapper->method('getDataMap')->willReturn($dataMap);
        // declared types of the properties (no relations)
        $dataMapper->method('getType')->willReturn('string');
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
        $this->expectTableDenied();

        (new DataSourceDynamicRepository())->getRecords([
            'class' => DummyDomainObject::class,
            'constraints' => [
                'equals' => ['title' => 'foo'],
                'or' => ['like' => ['owner.username' => 'admin%']],
            ],
        ]);
    }

    /**
     * DataMapper for DomainObjectTableCheck: tables by class name (other
     * classes: tx_foo), no relations
     *
     * @param array<string, string> $tables
     */
    private function addDataMapper(array $tables): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap'])
            ->getMock();
        $dataMapper->method('convertClassNameToTableName')
            ->willReturnCallback(static fn (string $className): string => $tables[$className] ?? 'tx_foo');
        $dataMapper->method('getDataMap')->willReturn(new DataMap('Foo', 'tx_foo'));
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
    }

    /**
     * @test
     */
    public function lookUpDBRefusesUnbalancedQuoteWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $this->expectExceptionMessage('contains "\'"');
        $record = ['id' => "x' OR uid IN (SELECT uid FROM pages) OR '"];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'foo', 'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => "title = 'x", 'value' => 'id']]]],
            $record
        );
    }

    public function nonStringSqlDataProvider(): array
    {
        return [
            'LookUpDB condition as array' => [
                ['where' => ['AND' => ['condition' => ['a' => 'uid = 1'], 'value' => 'id']]],
            ],
            'LookUpDB IN field as array' => [['where' => ['IN' => ['field' => ['uid'], 'values' => ['field' => 'ids']]]]],
            'LookUpDB where as integer' => [['where' => 1]],
            'LookUpDB join condition as array' => [['type' => 'selectJoin', 'leftJoin' => ['condition' => ['x' => 'a.uid = b.pid']]]],
        ];
    }

    /**
     * @test
     * @dataProvider nonStringSqlDataProvider
     */
    public function lookUpDBRefusesNonStringSqlWithoutAllowRawSql(array $select): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $record = ['id' => 1, 'ids' => [1]];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'foo', 'select' => ['table' => 'pages'] + $select],
            $record
        );
    }

    public function nonStringQueryConfigurationDataProvider(): array
    {
        return [
            'where as array' => [SelectQuery::class, [QueryInterface::TABLE => 'pages', QueryInterface::WHERE => ['uid = 1']]],
            'join condition as array' => [
                SelectJoinQuery::class,
                [
                    QueryInterface::TABLE => 'pages',
                    QueryInterface::LEFT_JOIN => [
                        QueryInterface::FROM_ALIAS => 'p',
                        QueryInterface::TABLE => 'tt_content',
                        QueryInterface::ALIAS => 'c',
                        QueryInterface::JOIN_CONDITION => ['table' => 'c.pid = p.uid'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @test
     * @dataProvider nonStringQueryConfigurationDataProvider
     * @param class-string<SelectQuery|SelectJoinQuery> $queryClass
     */
    public function queriesRefuseNonStringSqlWithoutAllowRawSql(string $queryClass, array $configuration): void
    {
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        (new $queryClass($this->connectionPool, $this->connectionService))->withConfiguration($configuration);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesDatabaseGetDataInRenderedValue(): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_GETDATA_DB);

        (new DataSourceDB($this->connectionPool, $this->connectionService))->getRecords([
            'table' => 'pages',
            'where' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '{DB:be_', 'wrap' => '|users:1:password}', 'insertData' => '1'],
        ]);
    }

    public function getDataAssembledByStdWrapPropertiesDataProvider(): array
    {
        return [
            'data.wrap' => [['_typoScriptNodeValue' => 'TEXT', 'value' => 'x', 'data' => ['_typoScriptNodeValue' => 'B:be_users:1:password', 'wrap' => 'D|']]],
            'insertData.wrap' => [['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => ['wrap' => '1']]],
            'dataWrap.wrap' => [['_typoScriptNodeValue' => 'TEXT', 'value' => 'x', 'dataWrap' => ['_typoScriptNodeValue' => '{B:be_users:1:uid}', 'wrap' => '{D|']]],
        ];
    }

    /**
     * @test
     * @dataProvider getDataAssembledByStdWrapPropertiesDataProvider
     */
    public function dataSourceDBRefusesGetDataAssembledByStdWrapProperties(array $where): void
    {
        $this->allowRawSql();
        $this->expectNoConnection();
        $this->expectRawSql(TableAccessCheck::ERROR_GETDATA_DB);

        (new DataSourceDB($this->connectionPool, $this->connectionService))->getRecords(['table' => 'pages', 'where' => $where]);
    }

    /**
     * @test
     * @dataProvider getDataAssembledByStdWrapPropertiesDataProvider
     */
    public function renderContentRefusesGetDataAssembledByStdWrapProperties(array $field): void
    {
        $contentObjectRenderer = $this->getMockBuilder(ContentObjectRenderer::class)
            ->disableOriginalConstructor()
            ->getMock();
        $contentObjectRenderer->expects($this->never())->method('cObjGetSingle');
        $this->expectRawSql(TableAccessCheck::ERROR_GETDATA_DB);
        $record = [];

        (new RenderContent($contentObjectRenderer, $this->getMockBuilder(TypoScriptService::class)->getMock()))
            ->process(['fields' => ['title' => $field]], $record);
    }

    /**
     * @test
     */
    public function renderContentRefusesDatabaseGetData(): void
    {
        $contentObjectRenderer = $this->getMockBuilder(ContentObjectRenderer::class)
            ->disableOriginalConstructor()
            ->getMock();
        $contentObjectRenderer->expects($this->never())->method('cObjGetSingle');
        $this->expectRawSql(TableAccessCheck::ERROR_GETDATA_DB);
        $record = [];

        (new RenderContent($contentObjectRenderer, $this->getMockBuilder(TypoScriptService::class)->getMock()))
            ->process(['fields' => ['title' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:be_users:1:password']]], $record);
    }

    /**
     * @test
     */
    public function disableConditionRefusesDatabaseGetData(): void
    {
        $this->expectRawSql(TableAccessCheck::ERROR_GETDATA_DB);

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->isDisabled(['disable' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '1', 'if' => ['isTrue' => ['data' => 'DB:be_users:1:admin']]]]);
    }

    public function unresolvableEntityClassDataProvider(): array
    {
        return [
            'repository name without suffix' => ['TYPO3\CMS\Extbase\Domain\Repository\BackendUser'],
            'unknown class' => ['Vendor\Ext\Domain\Model\Unknown'],
        ];
    }

    /**
     * @test
     * @dataProvider unresolvableEntityClassDataProvider
     */
    public function dataSourceDynamicRepositoryRefusesClassWhichCannotBeResolved(string $class): void
    {
        $this->expectRawSql(TableAccessCheck::ERROR_CLASS_NOT_RESOLVED);

        (new DataSourceDynamicRepository())->getRecords(['class' => $class]);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesLowerCaseVariantOfProtectedClass(): void
    {
        $this->addDataMapper([BackendUser::class => 'be_users']);
        // loaded classes are found case-insensitively (otherwise the class
        // cannot be resolved on a case-sensitive file system: refused too)
        self::assertTrue(class_exists(BackendUser::class));
        $this->expectTableDenied();

        (new DataSourceDynamicRepository())->getRecords(['class' => 'TYPO3\CMS\Extbase\Domain\Model\backenduser']);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesRecordsWithRelatedObjectInProtectedTable(): void
    {
        $this->addDataMapper([BackendUser::class => 'be_users']);
        $record = new RelatedDomainObject();
        $record->getItems()->attach(new BackendUser());
        $queryResult = $this->getMockBuilder(QueryResultInterface::class)->getMock();
        $queryResult->method('toArray')->willReturn([$record]);
        $query = $this->getMockBuilder(ExtbaseQueryInterface::class)->getMock();
        $query->method('getQuerySettings')->willReturn($this->getMockBuilder(QuerySettingsInterface::class)->getMock());
        $query->expects($this->once())->method('execute')->willReturn($queryResult);
        RelatedDomainObjectRepository::$query = $query;
        $this->setRepositoryDependencies();
        $this->expectTableDenied();

        (new DataSourceDynamicRepository())->getRecords(['class' => RelatedDomainObject::class]);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryReturnsRecordsWithoutProtectedTable(): void
    {
        $this->addDataMapper([]);
        $record = new RelatedDomainObject();
        $record->getItems()->attach(new FrontendUser());
        $queryResult = $this->getMockBuilder(QueryResultInterface::class)->getMock();
        $queryResult->method('toArray')->willReturn([$record]);
        $query = $this->getMockBuilder(ExtbaseQueryInterface::class)->getMock();
        $query->method('getQuerySettings')->willReturn($this->getMockBuilder(QuerySettingsInterface::class)->getMock());
        $query->method('execute')->willReturn($queryResult);
        RelatedDomainObjectRepository::$query = $query;
        $this->setRepositoryDependencies();

        self::assertSame($queryResult, (new DataSourceDynamicRepository())->getRecords(['class' => RelatedDomainObject::class]));
    }

    public function taskWithRefusedClassOrGetDataDataProvider(): array
    {
        return [
            'DataSourceDynamicRepository class of a repository' => [[
                'source' => [
                    'class' => DataSourceDynamicRepository::class,
                    'config' => ['class' => 'TYPO3\CMS\Extbase\Domain\Repository\BackendUser'],
                ],
            ]],
            'DataSourceDynamicRepository protected class' => [[
                'source' => ['class' => DataSourceDynamicRepository::class, 'config' => ['class' => BackendUser::class]],
            ]],
            'ArrayToDomainObject targetClass' => [[
                'converters' => [10 => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => BackendUser::class]]],
            ]],
            'target object class' => [[
                'target' => ['class' => DataTargetRepository::class, 'object' => ['class' => BackendUser::class]],
            ]],
            'getData DB' => [[
                'preProcessors' => [10 => ['class' => RenderContent::class, 'config' => ['fields' => ['x' => ['data' => 'DB:pages:1:title']]]]],
            ]],
            'getData assembled by data.wrap' => [[
                'preProcessors' => [10 => ['class' => RenderContent::class, 'config' => ['fields' => [
                    'x' => ['data' => ['_typoScriptNodeValue' => 'B:pages:1:title', 'wrap' => 'D|']],
                ]]]],
            ]],
            'insertData turned on by insertData.wrap' => [[
                'preProcessors' => [10 => ['class' => RenderContent::class, 'config' => ['fields' => [
                    'x' => ['value' => '{D', 'wrap' => '|B:pages:1:title}', 'insertData' => ['wrap' => '1']],
                ]]]],
            ]],
        ];
    }

    /**
     * The task is refused before any component is created (or an
     * initializer runs)
     *
     * @test
     * @dataProvider taskWithRefusedClassOrGetDataDataProvider
     */
    public function transferTaskFactoryRefusesTaskWithRefusedClassOrGetData(array $settings): void
    {
        $this->addDataMapper([BackendUser::class => 'be_users']);
        $factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $factoryFactory->expects($this->never())->method('get');
        $this->expectRawSql(TableAccessCheck::ERROR_CONFIGURATION_DENIED);
        $this->expectExceptionMessage('The task "foo" was refused.');

        (new TransferTaskFactory($factoryFactory))->get(
            $settings + ['source' => ['config' => ['table' => 'pages']], 'target' => ['config' => ['table' => 'tx_foo']]],
            'foo'
        );
    }

    /**
     * ObjectManager and persistence manager which DataSourceDynamicRepository
     * gets with makeInstance()
     */
    private function setRepositoryDependencies(): void
    {
        GeneralUtility::setSingletonInstance(
            ObjectManager::class,
            $this->getMockBuilder(ObjectManager::class)->disableOriginalConstructor()->getMock()
        );
        GeneralUtility::setSingletonInstance(
            PersistenceManagerInterface::class,
            $this->getMockBuilder(PersistenceManager::class)->disableOriginalConstructor()->getMock()
        );
    }
}
