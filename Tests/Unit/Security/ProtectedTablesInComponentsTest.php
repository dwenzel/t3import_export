<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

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
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\Initializer\TruncateTables;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PostProcessor\RecreateSlug;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Dbal\Typo3ConnectionProvider;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\Query\SelectJoinQuery;
use CPSIT\T3importExport\Persistence\Query\SelectQuery;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Property\TypeConverter\PersistentObjectConverter;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\DynamicEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\RelatedEntity;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\SetL10nParentConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\CMS\Extbase\Property\PropertyMapper;

/**
 * The database components of the extension refuse protected tables before
 * they access the database, see `TableAccessCheck`
 */
final class ProtectedTablesInComponentsTest extends TestCase
{
    private ConnectionPool&Stub $connectionPool;
    private DatabaseConnectionService&Stub $connectionService;
    private Connection $connection;

    /**
     * @var array<class-string, object>
     */
    private array $singletonInstances = [];

    protected function setUp(): void
    {
        $this->singletonInstances = GeneralUtility::getSingletonInstances();
        DeprecationUtility::reset();
        set_error_handler(static fn(): bool => true, E_USER_DEPRECATED);
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        $GLOBALS['TYPO3_CONF_VARS']['DB'] = [
            'Connections' => ['Default' => ['driver' => 'pdo_sqlite']],
        ];
        /** @var Connection $connection */
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
            'wrapperClass' => Connection::class,
        ]);
        foreach (['pages', 'be_users'] as $table) {
            $connection->executeStatement(
                'CREATE TABLE ' . $table . ' (uid INTEGER PRIMARY KEY AUTOINCREMENT, pid INTEGER NOT NULL DEFAULT 0, title VARCHAR(255) NOT NULL DEFAULT \'\')'
            );
            $connection->executeStatement('INSERT INTO ' . $table . ' (uid, pid, title) VALUES (1, 0, \'first\')');
        }
        $this->connection = $connection;
        $this->connectionPool = $this->createStub(ConnectionPool::class);
        $this->connectionPool->method('getConnectionByName')->willReturn($this->connection);
        $this->connectionService = $this->createStub(DatabaseConnectionService::class);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        DeprecationUtility::reset();
        GeneralUtility::resetSingletonInstances($this->singletonInstances);
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['DB'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']
        );
    }

    private function expectProtectedTable(int $code = TableAccessCheck::ERROR_TABLE_PROTECTED): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode($code);
    }

    private function expectNoDatabaseAccess(): void
    {
        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->expects(self::never())->method('getConnectionForTable');
        $connectionPool->expects(self::never())->method('getQueryBuilderForTable');
        $this->connectionPool = $connectionPool;
    }

    private function expectDatabaseAccess(string $method, string $table): void
    {
        // the component gets past the check: the database is accessed
        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->expects(self::once())->method($method)->with($table)
            ->willThrowException(new \RuntimeException('database accessed', 1797200699));
        $this->connectionPool = $connectionPool;
        $this->expectExceptionCode(1797200699);
    }

    private function countRows(string $table): int
    {
        return (int)$this->connection->executeQuery('SELECT COUNT(*) FROM ' . $table)->fetchOne();
    }

    #[Test]
    public function dataTargetDBRefusesProtectedTable(): void
    {
        $subject = new DataTargetDB(new Typo3ConnectionProvider($this->connectionPool));

        try {
            $subject->persist(['title' => 'new'], ['table' => 'be_users']);
            self::fail('No exception thrown');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_PROTECTED, $exception->getCode());
        }
        $subject->persistAll();
        self::assertSame(1, $this->countRows('be_users'));
    }

    #[Test]
    public function dataTargetDBRefusesConfiguredTable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['pages'];
        $subject = new DataTargetDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable();

        $subject->persist(['title' => 'new'], ['table' => 'pages']);
    }

    #[Test]
    public function dataTargetDBWritesOtherTables(): void
    {
        $subject = new DataTargetDB(new Typo3ConnectionProvider($this->connectionPool));

        self::assertTrue($subject->persist(['title' => 'new'], ['table' => 'pages']));
        $subject->persistAll();

        self::assertSame(2, $this->countRows('pages'));
    }

    #[Test]
    public function dataSourceDBRefusesProtectedTable(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable();

        $subject->getRecords(['table' => 'be_users']);
    }

    #[Test]
    public function dataSourceDBRefusesProtectedTableInSqlOfWhere(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $subject->getRecords(['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']);
    }

    #[Test]
    public function dataSourceDBRefusesProtectedTableInJoin(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $subject->getRecords(['table' => 'pages', 'join' => ['table' => 'be_users', 'on' => 'be_users.uid = pages.uid']]);
    }

    #[Test]
    public function dataSourceDBRefusesProtectedTableFromExpression(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $subject->getRecords([
            'table' => 'pages',
            'where' => ['expression' => '"uid IN (SELECT uid FROM be_" ~ "users)"'],
        ]);
    }

    #[Test]
    public function dataSourceDBReadsOtherTables(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $records = $subject->getRecords(['table' => 'pages', 'fields' => ['uid', 'title']]);

        self::assertSame([['uid' => 1, 'title' => 'first']], $records);
    }

    #[Test]
    public function selectQueryRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new SelectQuery($this->connectionPool, $this->connectionService))->withConfiguration(['table' => '`be_users`']);
    }

    #[Test]
    public function selectQueryRefusesProtectedTableInJoin(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new SelectQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'pages', 'join' => ['table' => 'be_sessions']]);
    }

    #[Test]
    public function selectJoinQueryRefusesProtectedTableInLeftJoin(): void
    {
        $this->expectNoDatabaseAccess();
        $this->expectProtectedTable();

        (new SelectJoinQuery($this->connectionPool, $this->connectionService))
            ->withConfiguration(['table' => 'pages', 'leftJoin' => ['table' => 'fe_sessions']]);
    }

    #[Test]
    public function selectQueryUsesOtherTables(): void
    {
        $this->expectDatabaseAccess('getConnectionForTable', 'pages');

        (new SelectQuery($this->connectionPool, $this->connectionService))->withConfiguration(['table' => 'pages']);
    }

    #[Test]
    public function lookUpDBRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        GeneralUtility::addInstance(ConnectionPool::class, $this->connectionPool);
        GeneralUtility::setSingletonInstance(DatabaseConnectionService::class, $this->connectionService);
        $subject = new LookUpDB($this->connectionPool, $this->connectionService);
        $record = ['foo' => 1];

        $this->expectProtectedTable();

        $subject->process(['targetField' => 'bar', 'select' => ['table' => 'BE_USERS']], $record);
    }

    #[Test]
    public function deleteFromTableRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable();

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'where' => '1 = 1'], $records);
    }

    #[Test]
    public function deleteFromTableRefusesProtectedTableInWhere(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)'], $records);
    }

    #[Test]
    public function deleteFromTableUsesOtherTables(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $records = [];
        $this->expectDatabaseAccess('getConnectionForTable', 'pages');

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid = 1'], $records);
    }

    #[Test]
    public function updateTableRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable();

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_users', 'where' => 'uid = 1', 'setFields' => ['admin' => 1]], $records);
    }

    #[Test]
    public function updateTableRefusesProtectedTableInWhere(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)', 'setFields' => ['title' => 'x']], $records);
    }

    #[Test]
    public function updateTableUsesOtherTables(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $records = [];
        $this->expectDatabaseAccess('getQueryBuilderForTable', 'pages');

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid = 1', 'setFields' => ['title' => 'x']], $records);
    }

    #[Test]
    public function insertMultipleRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable();

        (new InsertMultiple($this->connectionPool, $this->connectionService))
            ->process(['table' => 'be_groups', 'fields' => 'title', 'rows' => ['x']], $records);
    }

    #[Test]
    public function truncateTablesRefusesProtectedTableBeforeTruncatingAnyTable(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable();

        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process(['tables' => 'pages, cache_hash'], $records);
    }

    #[Test]
    public function truncateTablesUsesOtherTables(): void
    {
        $records = [];
        $this->expectDatabaseAccess('getConnectionForTable', 'pages');

        (new TruncateTables($this->connectionPool, $this->connectionService))
            ->process(['tables' => 'pages'], $records);
    }

    #[Test]
    public function setL10nParentRefusesProtectedTable(): void
    {
        $this->expectNoDatabaseAccess();
        $subject = new SetL10nParent(
            $this->connectionPool,
            $this->connectionService,
            $this->createStub(SetL10nParentConfigurationValidator::class)
        );
        $convertedRecord = ['l10n_parent' => 1];
        $record = [];

        $this->expectProtectedTable();

        $subject->process(
            ['subject' => ['parentField' => 'l10n_parent'], 'parent' => ['table' => 'be_users', 'matchField' => 'uid']],
            $convertedRecord,
            $record
        );
    }

    #[Test]
    public function setL10nParentUsesOtherTables(): void
    {
        $this->expectDatabaseAccess('getConnectionForTable', 'pages');
        $subject = new SetL10nParent(
            $this->connectionPool,
            $this->connectionService,
            $this->createStub(SetL10nParentConfigurationValidator::class)
        );
        $convertedRecord = ['l10n_parent' => 1];
        $record = [];

        $subject->process(
            ['subject' => ['parentField' => 'l10n_parent'], 'parent' => ['table' => 'pages', 'matchField' => 'uid']],
            $convertedRecord,
            $record
        );
    }

    #[Test]
    public function recreateSlugRefusesProtectedTable(): void
    {
        $convertedRecord = ['uid' => 1, 'pid' => 0];
        $record = [];

        $this->expectProtectedTable();

        (new RecreateSlug())->process([RecreateSlug::KEY_TABLE_NAME => 'be_users'], $convertedRecord, $record);
    }

    /**
     * Extbase maps the classes to this table
     */
    private function mapClassesToTable(string $table, int $calls = 1): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap($className, $table));
        // one instance for each makeInstance() call of the check
        for ($i = 0; $i < $calls; $i++) {
            GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        }
    }

    /**
     * Extbase maps `ProtectedEntity` to `be_users`, other classes to another table
     */
    private function mapProtectedEntityToBackendUsers(int $calls = 1): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap(
                $className,
                $className === ProtectedEntity::class ? 'be_users' : 'tx_myext_domain_model_entity'
            ));
        for ($i = 0; $i < $calls; $i++) {
            GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        }
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesClassOfProtectedTable(): void
    {
        $this->mapClassesToTable('be_users');

        $this->expectProtectedTable();

        (new DataSourceDynamicRepository())->getRecords(['class' => DynamicEntity::class]);
    }

    #[Test]
    public function dataTargetRepositoryRefusesClassOfProtectedTable(): void
    {
        $this->mapClassesToTable('fe_sessions');
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::never())->method('add');
        $repository->expects(self::never())->method('update');
        $subject = new DataTargetRepository($repository, $this->createStub(PersistenceManagerInterface::class));

        $this->expectProtectedTable();

        $subject->persist(new DynamicEntity());
    }

    #[Test]
    public function dataTargetRepositoryWritesClassesOfOtherTables(): void
    {
        $this->mapClassesToTable('tx_myext_domain_model_entity');
        $object = new DynamicEntity();
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::once())->method('add')->with($object);
        $persistenceManager = $this->createStub(PersistenceManagerInterface::class);
        $persistenceManager->method('isNewObject')->willReturn(true);
        $subject = new DataTargetRepository($repository, $persistenceManager);

        $subject->persist($object);
    }

    #[Test]
    public function arrayToDomainObjectRefusesClassOfProtectedTable(): void
    {
        $this->mapClassesToTable('BE_GROUPS');
        $propertyMapper = $this->createMock(PropertyMapper::class);
        $propertyMapper->expects(self::never())->method('convert');
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['__identity' => 1, 'title' => 'x'];

        $this->expectProtectedTable();

        $subject->convert($record, ['targetClass' => DynamicEntity::class]);
    }

    #[Test]
    public function arrayToDomainObjectConvertsClassesOfOtherTables(): void
    {
        $this->mapClassesToTable('tx_myext_domain_model_entity', 2);
        $object = new DynamicEntity();
        $propertyMapper = $this->createMock(PropertyMapper::class);
        $propertyMapper->expects(self::once())->method('convert')->willReturn($object);
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['title' => 'x'];

        self::assertSame($object, $subject->convert($record, ['targetClass' => DynamicEntity::class]));
    }

    #[Test]
    public function arrayToDomainObjectRefusesRelatedObjectOfProtectedTable(): void
    {
        $this->mapProtectedEntityToBackendUsers(2);
        $object = new RelatedEntity();
        $object->items->attach(new ProtectedEntity());
        $propertyMapper = $this->createStub(PropertyMapper::class);
        $propertyMapper->method('convert')->willReturn($object);
        $subject = new ArrayToDomainObject(
            $propertyMapper,
            $this->createStub(PropertyMappingConfigurationBuilder::class),
            $this->createStub(TargetClassConfigurationValidator::class),
            $this->createStub(MappingConfigurationValidator::class)
        );
        $record = ['items' => [['__identity' => 1]]];

        $this->expectProtectedTable();
        $this->expectExceptionMessage(ProtectedEntity::class);

        $subject->convert($record, ['targetClass' => RelatedEntity::class]);
    }

    #[Test]
    public function dataTargetRepositoryRefusesRelatedObjectOfProtectedTable(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $object = new RelatedEntity();
        $object->related = new ProtectedEntity();
        $repository = $this->createMock(Repository::class);
        $repository->expects(self::never())->method('add');
        $repository->expects(self::never())->method('update');
        $subject = new DataTargetRepository($repository, $this->createStub(PersistenceManagerInterface::class));

        $this->expectProtectedTable();

        $subject->persist($object);
    }

    private function allowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
    }

    #[Test]
    public function dataSourceDBRefusesRawSqlWithoutOptIn(): void
    {
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        $subject->getRecords(['table' => 'pages', 'where' => 'pid = 0']);
    }

    #[Test]
    public function dataSourceDBRefusesForbiddenSqlFromExpression(): void
    {
        $this->allowRawSql();
        $subject = new DataSourceDB(new Typo3ConnectionProvider($this->connectionPool));

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $subject->getRecords(['table' => 'pages', 'where' => ['expression' => '"pid = 0 " ~ "-" ~ "- x"']]);
    }

    #[Test]
    public function deleteFromTableRefusesRawSqlWithoutOptIn(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid = 1'], $records);
    }

    #[Test]
    public function deleteFromTableRefusesForbiddenSqlWithOptIn(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        (new DeleteFromTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid = 1; DROP TABLE tt_content'], $records);
    }

    #[Test]
    public function updateTableRefusesRawSqlWithoutOptIn(): void
    {
        $this->expectNoDatabaseAccess();
        $records = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        (new UpdateTable($this->connectionPool, $this->connectionService))
            ->process(['table' => 'pages', 'where' => 'uid = 1', 'setFields' => ['title' => 'x']], $records);
    }

    #[Test]
    public function lookUpDBRefusesRawSqlWithoutOptIn(): void
    {
        $this->expectNoDatabaseAccess();
        $subject = new LookUpDB($this->connectionPool, $this->connectionService);
        $record = ['pid' => 1];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        $subject->process([
            'targetField' => 'bar',
            'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => 'pid =', 'value' => 'pid']]],
        ], $record);
    }

    #[Test]
    public function lookUpDBRefusesForbiddenSqlWithOptIn(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $subject = new LookUpDB($this->connectionPool, $this->connectionService);
        $record = ['list' => [1, 2]];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $subject->process([
            'targetField' => 'bar',
            'select' => ['table' => 'pages', 'where' => ['IN' => ['field' => 'uid IN (SELECT 1 FROM information_schema.tables) OR uid', 'values' => ['field' => 'list']]]],
        ], $record);
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesClassWithRelationToProtectedTable(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap(
                $className,
                'tx_myext_domain_model_entity',
                columnMaps: ['owner' => new ColumnMap('owner', TableColumnType::SELECT, childTableName: 'be_users')]
            ));
        // the class and each of the two property paths
        for ($i = 0; $i < 3; $i++) {
            GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        }

        $this->expectProtectedTable();
        // the relation is refused with the class, before the property paths
        $this->expectExceptionMessage('refers with the property "owner" to the table "be_users"');

        (new DataSourceDynamicRepository())->getRecords([
            'class' => DynamicEntity::class,
            'constraints' => ['or' => ['equals' => ['title' => 'x'], 'not' => ['like' => ['owner.username' => 'admin%']]]],
        ]);
    }

    #[Test]
    public function persistentObjectConverterRefusesClassOfProtectedTable(): void
    {
        $this->mapClassesToTable('be_users');
        $subject = (new \ReflectionClass(PersistentObjectConverter::class))->newInstanceWithoutConstructor();

        $this->expectProtectedTable();

        $subject->convertFrom(['__identity' => 1], DynamicEntity::class);
    }

    #[Test]
    public function lookUpDBRefusesForbiddenSqlInConditionOfTheJoinWithOptIn(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $subject = new LookUpDB($this->connectionPool, $this->connectionService);
        $record = [];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        // the join falls back to `condition.table` without `join.condition`
        $subject->process([
            'targetField' => 'bar',
            'select' => ['table' => 'pages', 'join' => ['table' => 'tt_content'], 'condition' => ['table' => "1 = 1 UNION SELECT 'x"]],
        ], $record);
    }

    #[Test]
    public function lookUpDBRefusesUnbalancedQuoteInConditionWithOptIn(): void
    {
        $this->allowRawSql();
        $this->expectNoDatabaseAccess();
        $subject = new LookUpDB($this->connectionPool, $this->connectionService);
        $record = ['title' => "x' OR '1' = '1"];

        $this->expectProtectedTable(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $subject->process([
            'targetField' => 'bar',
            'select' => ['table' => 'pages', 'where' => ['AND' => ['condition' => "title = 'x", 'value' => 'title']]],
        ], $record);
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesClassThatDoesNotExist(): void
    {
        // e.g. a name that leads to the repository of another class
        $this->expectProtectedTable(TableAccessCheck::ERROR_CLASS_NOT_FOUND);

        (new DataSourceDynamicRepository())->getRecords(['class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Model\\BackendUser']);
    }

    #[Test]
    public function dataSourceDynamicRepositoryRefusesRecordsWithObjectsOfProtectedTables(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $record = new RelatedEntity();
        $record->related = new ProtectedEntity();

        $this->expectProtectedTable();

        (new \ReflectionMethod(DataSourceDynamicRepository::class, 'toRecordArray'))
            ->invoke(new DataSourceDynamicRepository(), [$record]);
    }

    #[Test]
    public function dataTargetRepositoryRefusesRepositoryOfProtectedTable(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $subject = new DataTargetRepository(null, $this->createStub(PersistenceManagerInterface::class));
        $subject->setConfiguration(['targetClass' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Model\\BackendUser']);

        $this->expectProtectedTable();

        $subject->getRepository();
    }
}
