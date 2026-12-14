<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\Initializer\TruncateTables;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference;
use CPSIT\T3importExport\Component\PostProcessor\RecreateSlug;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\Factory\FileReferenceFactory;
use CPSIT\T3importExport\Persistence\Query\QueryFacade;
use CPSIT\T3importExport\Persistence\Query\SelectJoinQuery;
use CPSIT\T3importExport\Persistence\Query\SelectQuery;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Property\TypeConverter\PersistentObjectConverter;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\Article;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedRecord;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\SetL10nParentConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Index\FileIndexRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\RepositoryInterface;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Database components refuse protected tables (see TableAccessCheck)
 */
class ProtectedTableComponentsTest extends TestCase
{
    private ConnectionPool&MockObject $connectionPool;
    private DatabaseConnectionService&MockObject $connectionService;

    protected function setUp(): void
    {
        $this->connectionPool = $this->createMock(ConnectionPool::class);
        $this->connectionService = $this->createMock(DatabaseConnectionService::class);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function expectProtectedTable(string $table = 'be_users'): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"' . $table . '" is protected');
    }

    private function expectNoDatabaseAccess(): void
    {
        $this->connectionPool->expects(self::never())->method('getConnectionForTable');
        $this->connectionPool->expects(self::never())->method('getQueryBuilderForTable');
        $this->connectionService->expects(self::never())->method('getDatabase');
    }

    private function mapClassToTable(string $tableName, bool $relationToProtectedTable = false): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static function (string $className) use ($tableName, $relationToProtectedTable): DataMap {
                if ($className === ProtectedRecord::class) {
                    return new DataMap($className, 'be_users');
                }
                $dataMap = new DataMap($className, $tableName);
                if (!$relationToProtectedTable) {
                    return $dataMap;
                }
                $editors = new ColumnMap('editors');
                $editors->setChildTableName('be_users');
                $dataMap->addColumnMap('editors', $editors);

                return $dataMap;
            });
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
    }

    private function allowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
    }

    private function expectRawSqlNotAllowed(string $option): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('"' . $option . '"');
    }

    public static function protectedTableNameDataProvider(): array
    {
        return [
            'be_users' => ['be_users', 'be_users'],
            'quoted upper case' => ['`BE_USERS`', 'be_users'],
            'cache table' => ['cache_pages', 'cache_pages'],
        ];
    }

    #[Test]
    #[DataProvider('protectedTableNameDataProvider')]
    public function dataTargetDBRefusesProtectedTable(string $table, string $expected): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable($expected);

        (new DataTargetDB($this->connectionPool, $this->connectionService))
            ->persist(['username' => 'foo'], ['table' => $table]);
    }

    #[Test]
    public function dataTargetDBRefusesProtectedTableOfSkippedRecord(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new DataTargetDB($this->connectionPool, $this->connectionService))
            ->persist(['foo' => ''], ['table' => 'be_users', 'skip' => ['ifEmpty' => ['field' => 'foo']]]);
    }

    #[Test]
    public function dataTargetDBWritesOtherTables(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connectionPool->expects(self::once())->method('getConnectionForTable')->with('tx_foo')->willReturn($connection);
        $this->connectionService->expects(self::never())->method('getDatabase');
        $connection->expects(self::once())->method('insert')->with('tx_foo', ['title' => 'foo']);

        self::assertTrue(
            (new DataTargetDB($this->connectionPool, $this->connectionService))
                ->persist(['title' => 'foo'], ['table' => 'tx_foo'])
        );
    }

    public static function dataSourceDBConfigurationDataProvider(): array
    {
        return [
            'table' => [['table' => 'be_users']],
            'schema and table' => [['table' => 'typo3.be_users']],
            'subquery in where' => [['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']],
            'join' => [['table' => 'pages', 'join' => ['table' => 'be_users', 'condition' => 'pages.cruser_id = be_users.uid']]],
        ];
    }

    #[Test]
    #[DataProvider('dataSourceDBConfigurationDataProvider')]
    public function dataSourceDBRefusesProtectedTable(array $configuration): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new DataSourceDB($this->connectionPool, $this->connectionService))->getRecords($configuration);
    }

    public static function queryConfigurationDataProvider(): array
    {
        return [
            'table' => [SelectQuery::class, ['table' => 'be_users']],
            'join' => [SelectQuery::class, ['table' => 'pages', 'join' => ['table' => 'be_users']]],
            'left join' => [SelectJoinQuery::class, ['table' => 'pages', 'leftJoin' => ['table' => '"be_users"']]],
        ];
    }

    /**
     * @param class-string<SelectQuery|SelectJoinQuery> $queryClass
     */
    #[Test]
    #[DataProvider('queryConfigurationDataProvider')]
    public function queriesRefuseProtectedTable(string $queryClass, array $configuration): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new $queryClass($this->connectionPool, $this->connectionService))->withConfiguration($configuration);
    }

    #[Test]
    public function queryFacadeRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new QueryFacade())->getQueryResultByConfig(['type' => 'select', 'table' => 'be_users']);
    }

    #[Test]
    public function lookUpDBRefusesProtectedTable(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $record = ['foo' => 1];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'bar', 'select' => ['table' => 'be_users', 'where' => ['AND' => ['condition' => 'uid=', 'value' => 'foo']]]],
            $record
        );
    }

    #[Test]
    public function deleteFromTableRefusesProtectedTable(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $records = [];

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'where' => '1=1'], $records);
    }

    #[Test]
    public function insertMultipleRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $records = [];

        (new InsertMultiple($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'fields' => 'username', 'rows' => ['foo']], $records);
    }

    #[Test]
    public function updateTableRefusesProtectedTable(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $records = [];

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'where' => '1=1', 'setFields' => ['admin' => 1]], $records);
    }

    #[Test]
    public function truncateTablesRefusesProtectedTableAndTruncatesNoTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable('sys_registry');
        $records = [];

        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process(['tables' => 'tx_foo, sys_registry'], $records);
    }

    #[Test]
    public function truncateTablesTruncatesOtherTables(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->connectionPool->expects(self::exactly(2))->method('getConnectionForTable')->willReturn($connection);
        $this->connectionService->expects(self::never())->method('getDatabase');
        $connection->expects(self::exactly(2))->method('truncate');
        $records = [];

        self::assertTrue(
            (new TruncateTables($this->connectionPool, $this->connectionService))
                ->process(['tables' => 'tx_foo, tx_bar'], $records)
        );
    }

    #[Test]
    public function setL10nParentRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $convertedRecord = ['parent' => 5];
        $record = [];

        (new SetL10nParent($this->connectionPool, $this->connectionService, new SetL10nParentConfigurationValidator()))
            ->process(
                ['subject' => ['parentField' => 'parent'], 'parent' => ['table' => 'be_users', 'matchField' => 'uid']],
                $convertedRecord,
                $record
            );
    }

    #[Test]
    public function recreateSlugRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();
        $convertedRecord = ['pid' => 1];
        $record = [];

        (new RecreateSlug())->process(['tableName' => 'be_users'], $convertedRecord, $record);
    }

    #[Test]
    public function generateFileReferenceRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $persistenceManager->expects(self::never())->method(self::anything());
        $fileIndexRepository = $this->getMockBuilder(FileIndexRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $fileIndexRepository->expects(self::never())->method('findOneByUid');
        $subject = new GenerateFileReference(
            $persistenceManager,
            $this->createStub(FileReferenceFactory::class),
            $fileIndexRepository,
            $this->createStub(MessageContainer::class)
        );
        $convertedRecord = ['__identity' => 1];
        $record = ['image' => 3];

        $this->expectProtectedTable();

        $subject->process(
            ['sourceField' => 'image', 'targetField' => 'avatar', 'tableName' => 'be_users'],
            $convertedRecord,
            $record
        );
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesClassOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('be_users');
        $this->expectProtectedTable();

        (new DataSourceDynamicRepository())->getRecords(['class' => ProtectedTableEntityFixture::class]);
    }

    #[Test]
    public function dataTargetRepositoryRefusesObjectOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('be_users');
        $repository = $this->createMock(RepositoryInterface::class);
        $repository->expects(self::never())->method(self::anything());
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $persistenceManager->expects(self::never())->method(self::anything());

        $this->expectProtectedTable();

        (new DataTargetRepository($repository, $persistenceManager))->persist(new ProtectedTableEntityFixture());
    }

    #[Test]
    public function arrayToDomainObjectRefusesClassOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('be_users');
        $propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convert'])
            ->getMock();
        $propertyMapper->expects(self::never())->method('convert');
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['__identity' => 1];

        $this->expectProtectedTable();

        $subject->convert($record, ['targetClass' => ProtectedTableEntityFixture::class]);
    }

    #[Test]
    public function arrayToDomainObjectConvertsClassOfOtherTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_foo_domain_model_bar');
        $object = new ProtectedTableEntityFixture();
        $propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convert'])
            ->getMock();
        $propertyMapper->expects(self::once())->method('convert')->willReturn($object);
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['title' => 'foo'];

        self::assertSame($object, $subject->convert($record, ['targetClass' => ProtectedTableEntityFixture::class]));
    }

    #[Test]
    public function dataSourceDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('where');

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'where' => 'pid = 1']);
    }

    #[Test]
    public function dataSourceDBRefusesUnsafeSqlWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'join' => ['table' => 'tt_content', 'condition' => 'a.uid = b.pid; DELETE FROM pages']]);
    }

    #[Test]
    public function queriesRefuseWhereWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('where');

        (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'pages', 'where' => 'pid = 1']);
    }

    #[Test]
    public function lookUpDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('select.where');
        $record = ['foo' => 1];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'bar', 'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'uid=', 'value' => 'foo']]]],
            $record
        );
    }

    #[Test]
    public function lookUpDBRefusesUnsafeConditionWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);
        $record = ['foo' => 1];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'bar', 'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'uid IN (SELECT 1 FROM information_schema.tables) AND uid=', 'value' => 'foo']]]],
            $record
        );
    }

    #[Test]
    public function deleteFromTableRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('where');
        $records = [];

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'deleted = 1'], $records);
    }

    #[Test]
    public function updateTableRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('where');
        $records = [];

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => '1=1', 'setFields' => ['title' => 'foo']], $records);
    }

    #[Test]
    public function dataTargetRepositoryRefusesRelatedObjectOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article');
        $repository = $this->createMock(RepositoryInterface::class);
        $repository->expects(self::never())->method(self::anything());
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $persistenceManager->expects(self::never())->method(self::anything());
        $article = new Article();
        $article->setOwner(new ProtectedRecord());

        $this->expectProtectedTable();

        (new DataTargetRepository($repository, $persistenceManager))->persist($article);
    }

    #[Test]
    public function arrayToDomainObjectRefusesMappedObjectWithRelatedObjectOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article');
        $article = new Article();
        $editors = new ObjectStorage();
        $editors->attach(new ProtectedRecord());
        $article->setEditors($editors);
        $propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convert'])
            ->getMock();
        $propertyMapper->expects(self::once())->method('convert')->willReturn($article);
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['title' => 'foo'];

        $this->expectProtectedTable();

        $subject->convert($record, ['targetClass' => Article::class]);
    }

    #[Test]
    public function arrayToDomainObjectRefusesRecordWithPropertyOfProtectedTableBeforeMapping(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article', true);
        $propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convert'])
            ->getMock();
        $propertyMapper->expects(self::never())->method('convert');
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['title' => 'foo', 'parent' => ['__identity' => 3, 'editors' => [['__identity' => 1]]]];

        $this->expectProtectedTable();

        $subject->convert($record, ['targetClass' => Article::class]);
    }

    #[Test]
    public function dataSourceDBRefusesConditionTableWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('condition');

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'join' => ['table' => 'tt_content'], 'condition' => ['table' => 'pages.uid = tt_content.pid']]);
    }

    #[Test]
    public function queriesCheckConditionTableWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'pages', 'join' => ['table' => 'tt_content'], 'condition' => ['table' => "pages.uid = tt_content.pid AND title = 'x"]]);
    }

    #[Test]
    public function lookUpDBRefusesUnbalancedQuoteInConditionWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);
        $this->expectExceptionMessage('"\'"');
        $record = ['foo' => "x' OR uid IN (SELECT uid FROM pages) OR '"];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'bar', 'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => "title = 'x", 'value' => 'foo']]]],
            $record
        );
    }

    #[Test]
    public function lookUpDBRefusesConditionTableWithoutAllowRawSql(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectRawSqlNotAllowed('select.condition');
        $record = [];

        (new LookUpDB($this->connectionPool, $this->connectionService))->process(
            ['targetField' => 'bar', 'select' => ['table' => 'pages', 'condition' => ['table' => 'a = b']]],
            $record
        );
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesClassNameWhichOnlyLeadsToARepository(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(DomainObjectTableCheck::ERROR_CLASS_NOT_RESOLVED);

        (new DataSourceDynamicRepository())->getRecords([
            'class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Repository\\ProtectedRecord',
        ]);
    }

    #[Test]
    public function persistentObjectConverterRefusesTargetTypeOfProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article');

        $this->expectProtectedTable();

        (new PersistentObjectConverter())->convertFrom('1', ProtectedRecord::class);
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesPropertyPathToProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->mapClassToTable('tx_test_article', true);

        $this->expectProtectedTable();

        (new DataSourceDynamicRepository())->getRecords([
            'class' => Article::class,
            'constraints' => ['or' => ['equals' => ['editors.title' => 'foo']]],
        ]);
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesModelWithLazyRelationToProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        // Article has the relation editors to be_users, not loaded
        $this->mapClassToTable('tx_test_article', true);

        $this->expectProtectedTable();

        (new DataSourceDynamicRepository())->getRecords(['class' => Article::class]);
    }
}

class ProtectedTableEntityFixture extends AbstractEntity {}
