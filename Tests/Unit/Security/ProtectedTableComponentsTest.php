<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

use CPSIT\T3importExport\Tests\Unit\Traits\MockReflectionServiceTrait;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\Initializer\TruncateTables;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference;
use CPSIT\T3importExport\Component\PostProcessor\RecreateSlug;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Component\PreProcessor\RenderContent;
use TYPO3\CMS\Core\TypoScript\TypoScriptService;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Messaging\MessageContainer;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\Factory\FileReferenceFactory;
use CPSIT\T3importExport\Persistence\Query\SelectJoinQuery;
use CPSIT\T3importExport\Persistence\Query\SelectQuery;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Property\TypeConverter\PersistentObjectConverter;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Article;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Domain\Model\Member;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\ProtectedUser;
use CPSIT\T3importExport\Tests\Unit\Traits\MockDatabaseTrait;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use CPSIT\T3importExport\Validation\Configuration\SetL10nParentConfigurationValidator;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;
use TYPO3\CMS\Core\Resource\Index\FileIndexRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

/**
 * The database components refuse protected tables before they access the
 * database (@see TableAccessCheck)
 */
class ProtectedTableComponentsTest extends TestCase
{
    use MockReflectionServiceTrait;

    use MockDatabaseTrait;

    protected function setUp(): void
    {
        $this->mockConnectionService();
        $this->mockReflectionService();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function expectRefusal(): void
    {
        $this->connectionPool->expects($this->never())->method('getConnectionForTable');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
    }

    public function testDeleteFromTableRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        $records = [];
        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'where' => '1=1'], $records);
    }

    public function testInsertMultipleRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        $records = [];
        (new InsertMultiple($this->connectionPool, $this->connectionService))
            ->process(['table' => 'BE_GROUPS', 'fields' => 'title', 'rows' => ['10' => 'foo']], $records);
    }

    public function testTruncateTablesRefusesListWithProtectedTable(): void
    {
        $this->connection->expects($this->never())->method('truncate');
        $this->expectRefusal();
        $records = [];
        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process(['tables' => 'tx_foo, cache_pages'], $records);
    }

    public function testTruncateTablesTruncatesOtherTables(): void
    {
        $this->connectionPool->expects($this->exactly(2))
            ->method('getConnectionForTable')
            ->willReturn($this->connection);
        $this->connection->expects($this->exactly(2))->method('truncate');
        $records = [];
        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process(['tables' => 'tx_foo, my_be_users'], $records);
    }

    public function testUpdateTableRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        $records = [];
        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => '`fe_sessions`', 'where' => '1=1', 'setFields' => ['a' => 'b']], $records);
    }

    public function testDataTargetDBRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        (new DataTargetDB($this->connectionPool, $this->connectionService))
            ->persist(['username' => 'foo'], ['table' => 'be_users']);
    }

    public function testDataTargetDBPersistsIntoOtherTable(): void
    {
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with('tx_foo')
            ->willReturn($this->connection);
        $this->connection->expects($this->once())
            ->method('insert')
            ->with('tx_foo', ['title' => 'foo']);
        self::assertTrue(
            (new DataTargetDB($this->connectionPool, $this->connectionService))
                ->persist(['title' => 'foo'], ['table' => 'tx_foo'])
        );
    }

    public function testDataSourceDBRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'db.be_users']);
    }

    public function testLookUpDBRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        $record = ['foo' => 'bar'];
        (new LookUpDB($this->connectionPool, $this->connectionService))
            ->process(['select' => ['table' => 'sys_registry'], 'targetField' => 'foo'], $record);
    }

    public static function queryConfigurationDataProvider(): array
    {
        return [
            'select table' => [SelectQuery::class, ['table' => 'be_users']],
            'join table' => [SelectQuery::class, ['table' => 'tx_foo', 'join' => ['table' => 'be_users', 'condition' => '1=1']]],
            'left join table' => [
                SelectJoinQuery::class,
                ['table' => 'tx_foo', 'leftJoin' => ['table' => 'be_users', 'fromAlias' => 'a', 'alias' => 'b', 'condition' => '1=1']],
            ],
        ];
    }

    /**
     * @dataProvider queryConfigurationDataProvider
     */
    public function testQueryRefusesProtectedTable(string $queryClass, array $configuration): void
    {
        $this->expectRefusal();
        (new $queryClass($this->connectionPool, $this->connectionService))
            ->withConfiguration($configuration);
    }

    public function testQueryAcceptsOtherTables(): void
    {
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')
            ->willReturn($this->createMock(QueryRestrictionContainerInterface::class));
        $this->connection->method('createQueryBuilder')->willReturn($queryBuilder);
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with('tx_foo')
            ->willReturn($this->connection);

        $query = (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'tx_foo', 'join' => ['table' => 'be_users_extra']]);

        self::assertSame($queryBuilder, $query->build());
    }

    public function testSetL10nParentRefusesProtectedTable(): void
    {
        $this->expectRefusal();
        $convertedRecord = ['parent' => 5];
        $record = [];
        (new SetL10nParent(
            $this->connectionPool,
            $this->connectionService,
            $this->createMock(SetL10nParentConfigurationValidator::class)
        ))->process(
            [
                'subject' => ['parentField' => 'parent'],
                'parent' => ['table' => 'be_groups', 'matchField' => 'uid', 'identityField' => 'uid'],
            ],
            $convertedRecord,
            $record
        );
    }

    public function testGenerateFileReferenceRefusesProtectedTable(): void
    {
        $fileIndexRepository = $this->createMock(FileIndexRepository::class);
        $fileIndexRepository->expects($this->never())->method('findOneByUid');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $convertedRecord = ['image' => 1, '__identity' => 2];
        $record = [];
        (new GenerateFileReference(
            $this->createMock(PersistenceManagerInterface::class),
            $this->createMock(FileReferenceFactory::class),
            $fileIndexRepository,
            new MessageContainer()
        ))->process(
            ['sourceField' => 'image', 'targetField' => 'avatar', 'tableName' => 'be_users'],
            $convertedRecord,
            $record
        );
    }

    public function testRecreateSlugRefusesProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $convertedRecord = ['title' => 'foo'];
        $record = [];
        (new RecreateSlug())->process(['tableName' => 'sys_file_storage'], $convertedRecord, $record);
    }

    public function testDataSourceDynamicRepositoryRefusesClassOfProtectedTable(): void
    {
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->expects($this->once())
            ->method('buildDataMap')
            ->with(Member::class)
            ->willReturn(new DataMap(Member::class, 'be_users'));
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        (new DataSourceDynamicRepository())->getRecords(['class' => Member::class]);
    }

    private function expectSqlRefusal(int $code): void
    {
        $this->connectionPool->expects($this->never())->method('getConnectionForTable');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode($code);
    }

    private function allowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
    }

    public function testDeleteFromTableRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $records = [];
        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => '1=1'], $records);
    }

    public function testDeleteFromTableRefusesDeniedSql(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $records = [];
        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => '1=1; DROP TABLE tx_bar'], $records);
    }

    public function testUpdateTableRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $records = [];
        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => '1=1', 'setFields' => ['a' => 'b']], $records);
    }

    public function testUpdateTableRefusesDeniedSql(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $records = [];
        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'tx_foo', 'where' => 'uid IN (SELECT 1 FROM information_schema.tables)', 'setFields' => ['a' => 'b']], $records);
    }

    public function testDataSourceDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'tx_foo', 'where' => 'uid = 1']);
    }

    public function testDataSourceDBRefusesDeniedJoinCondition(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        (new DataSourceDB($this->connectionPool, $this->connectionService))
            ->getRecords(['table' => 'tx_foo', 'join' => ['table' => 'tx_bar', 'condition' => 'a = b -- x']]);
    }

    public function testLookUpDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $record = ['foo' => 'bar'];
        (new LookUpDB($this->connectionPool, $this->connectionService))
            ->process(['select' => ['table' => 'tx_foo', 'where' => ['AND' => ['condition' => 'uid=', 'value' => 'foo']]], 'targetField' => 'foo'], $record);
    }

    public function testLookUpDBRefusesDeniedCondition(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $record = ['foo' => 'bar'];
        (new LookUpDB($this->connectionPool, $this->connectionService))
            ->process(['select' => ['table' => 'tx_foo', 'where' => ['AND' => ['condition' => 'uid=sleep(1)#', 'value' => 'foo']]], 'targetField' => 'foo'], $record);
    }

    public function testQueryRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'tx_foo', 'where' => 'uid = 1']);
    }

    public function testQueryRefusesDeniedLeftJoinCondition(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        (new SelectJoinQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'tx_foo', 'leftJoin' => ['table' => 'tx_bar', 'condition' => 'a = b; SELECT 1']]);
    }

    public function testQueryAcceptsWhereWithAllowRawSql(): void
    {
        $this->allowRawSql();
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')
            ->willReturn($this->createMock(QueryRestrictionContainerInterface::class));
        $this->connection->method('createQueryBuilder')->willReturn($queryBuilder);
        $this->connectionPool->method('getConnectionForTable')->willReturn($this->connection);

        $query = (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'tx_foo', 'where' => "title = 'a;b'"]);

        self::assertSame($queryBuilder, $query->build());
    }

    private function mockDataMapFactoryForFixtures(): void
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

    public function testPersistentObjectConverterRefusesTargetTypeOfProtectedTable(): void
    {
        $this->mockDataMapFactoryForFixtures();
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $persistenceManager->expects($this->never())->method('getObjectByIdentifier');
        $subject = new PersistentObjectConverter();
        $subject->injectPersistenceManager($persistenceManager);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $subject->convertFrom(1, ProtectedUser::class);
    }

    public function testPersistentObjectConverterFetchesObjectsOfOtherTables(): void
    {
        $this->mockDataMapFactoryForFixtures();
        $article = new Article();
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);
        $persistenceManager->method('getObjectByIdentifier')->willReturn($article);
        $subject = new PersistentObjectConverter();
        $subject->injectPersistenceManager($persistenceManager);

        self::assertSame($article, $subject->convertFrom(1, Article::class));
    }

    public function testDataSourceDynamicRepositoryRefusesConstraintPathToProtectedTable(): void
    {
        $memberMap = new DataMap(Member::class, 'tx_foo_domain_model_member');
        $authorColumn = new ColumnMap('author');
        $authorColumn->setChildTableName('be_users');
        $memberMap->addColumnMap('author', $authorColumn);
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturn($memberMap);
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        (new DataSourceDynamicRepository())->getRecords([
            'class' => Member::class,
            'constraints' => ['OR' => ['equals' => ['title' => 'x'], 'NOT' => ['like' => ['author.username' => 'admin%']]]],
        ]);
    }

    public static function unresolvableEntityClassDataProvider(): array
    {
        return [
            'repository namespace instead of model' => ['CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Security\\Domain\\Repository\\Member'],
            'unknown class' => ['Vendor\\Ext\\Domain\\Model\\Unknown'],
            'class without repository' => [Article::class],
        ];
    }

    /**
     * @dataProvider unresolvableEntityClassDataProvider
     */
    public function testDataSourceDynamicRepositoryRefusesClassesWhichCannotBeResolved(string $className): void
    {
        $this->mockDataMapFactoryForFixtures();
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_RESOLVED);

        (new DataSourceDynamicRepository())->getRecords(['class' => $className]);
    }

    public function testDataSourceDBRefusesGetDataDB(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_GETDATA_DB);
        (new DataSourceDB($this->connectionPool, $this->connectionService))->getRecords([
            'table' => 'tx_foo',
            'fields' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'db : be_users:1:password'],
        ]);
    }

    public function testLookUpDBRefusesUnbalancedQuoteInCondition(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        $record = ['foo' => 'bar'];
        (new LookUpDB($this->connectionPool, $this->connectionService))
            ->process(['select' => ['table' => 'tx_foo', 'where' => ['AND' => ['condition' => "title = 'x", 'value' => 'foo']]], 'targetField' => 'foo'], $record);
    }

    public function testQueryRefusesDeniedConditionTable(): void
    {
        $this->allowRawSql();
        $this->expectSqlRefusal(TableAccessCheck::ERROR_RAW_SQL_DENIED);
        (new SelectQuery($this->connectionPool, $this->connectionService))->withConfiguration([
            'table' => 'tx_foo',
            'join' => ['table' => 'tx_bar'],
            'condition' => ['table' => '1=1; PREPARE s FROM @a'],
        ]);
    }

    private function createRenderContent(): RenderContent
    {
        $contentObjectRenderer = $this->createMock(ContentObjectRenderer::class);
        $contentObjectRenderer->expects($this->never())->method('getContentObject');

        return new RenderContent($contentObjectRenderer, $this->createMock(TypoScriptService::class));
    }

    public function testRenderContentRefusesInsertData(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);
        $record = ['title' => 'foo'];

        $this->createRenderContent()->process(
            ['fields' => ['title' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => '1']]],
            $record
        );
    }

    public function testDisableRefusesGetDataDB(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        $this->createRenderContent()->isDisabled(
            ['disable' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:be_users:1:admin']],
            []
        );
    }

    public function testDataSourceDBRefusesInsertData(): void
    {
        $this->expectSqlRefusal(TableAccessCheck::ERROR_GETDATA_DB);
        (new DataSourceDB($this->connectionPool, $this->connectionService))->getRecords([
            'table' => 'tx_foo',
            'fields' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:be_users:1:password}', 'insertData' => '1'],
        ]);
    }
}
