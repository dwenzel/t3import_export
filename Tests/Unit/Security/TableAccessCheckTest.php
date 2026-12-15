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
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\DynamicEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\LazyRelationEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\PlainDto;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\PlainNested;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\RelatedEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\TransientEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Repository\BackendUserRepository;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Repository\DynamicEntityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Reflection\ClassSchema;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

#[CoversClass(TableAccessCheck::class)]
final class TableAccessCheckTest extends TestCase
{
    private TableAccessCheck $subject;

    protected function setUp(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        $this->subject = new TableAccessCheck();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        GeneralUtility::purgeInstances();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function deniedTableDataProvider(): array
    {
        $tables = [];
        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            $tables[$table] = [$table];
        }

        return $tables + [
            'upper case' => ['BE_USERS'],
            'mixed case' => ['Fe_Sessions'],
            'surrounding white space' => [' be_users '],
            'backticks' => ['`be_users`'],
            'double quotes' => ['"be_users"'],
            'single quotes' => ["'be_users'"],
            'square brackets' => ['[be_users]'],
            'schema and table' => ['db.be_users'],
            'quoted schema and table' => ['`db`.`be_users`'],
            'cache table' => ['cache_pages'],
            'cache table upper case' => ['CACHE_HASH'],
            'cache table with schema' => ['db.cache_rootline'],
        ];
    }

    #[Test]
    #[DataProvider('deniedTableDataProvider')]
    public function isDeniedReturnsTrueForProtectedTables(string $table): void
    {
        self::assertTrue($this->subject->isDenied($table));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedTableDataProvider(): array
    {
        return [
            'pages' => ['pages'],
            'news' => ['tx_news_domain_model_news'],
            'suffix' => ['be_users_extra'],
            'prefix' => ['my_be_users'],
            'cache without underscore' => ['cachepages'],
            'contains cache_' => ['tx_cache_record'],
            'other cache table' => ['cache_myext'],
            'column cache_timeout' => ['cache_timeout'],
            'column cache_tags' => ['cache_tags'],
            'queue of the extension' => ['tx_t3importexport_queue_item'],
            'empty' => [''],
            'only quotes' => ['``'],
            'schema and allowed table' => ['db.pages'],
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
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            'tx_myext_secret',
            ' `TX_MYEXT_TOKEN` ',
            'tx_other_*',
        ];

        self::assertTrue($this->subject->isDenied('tx_myext_secret'));
        self::assertTrue($this->subject->isDenied('TX_MYEXT_SECRET'));
        self::assertTrue($this->subject->isDenied('tx_myext_token'));
        self::assertTrue($this->subject->isDenied('tx_other_a'));
        self::assertTrue($this->subject->isDenied('tx_other_'));
        self::assertFalse($this->subject->isDenied('tx_myext_secret_extra'));
        self::assertFalse($this->subject->isDenied('tx_other'));
        self::assertFalse($this->subject->isDenied('pages'));
        // the defaults stay denied
        self::assertTrue($this->subject->isDenied('be_users'));
        self::assertTrue($this->subject->isDenied('cache_pages'));
    }

    #[Test]
    public function furtherCacheTablesCanBeConfigured(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['cache_myext*'];

        self::assertTrue($this->subject->isDenied('cache_myext'));
        self::assertTrue($this->subject->isDenied('cache_myext_tags'));
        self::assertFalse($this->subject->isDenied('cache_timeout'));
    }

    #[Test]
    public function configuredTablesAreReadOnEachCall(): void
    {
        self::assertFalse($this->subject->isDenied('tx_myext_secret'));

        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_secret'];

        self::assertTrue($this->subject->isDenied('tx_myext_secret'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function settingThatCannotRemoveDefaultsDataProvider(): array
    {
        return [
            'empty list' => [[]],
            'not a list' => ['pages'],
            'null' => [null],
            'keys of the defaults' => [['be_users' => false, 'cache_pages' => false]],
            'negation' => [['!be_users', '-be_users']],
        ];
    }

    #[Test]
    #[DataProvider('settingThatCannotRemoveDefaultsDataProvider')]
    public function settingCannotRemoveDefaults(mixed $setting): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = $setting;

        foreach (TableAccessCheck::DEFAULT_DENIED_TABLES as $table) {
            self::assertTrue($this->subject->isDenied($table), $table);
        }
        self::assertTrue($this->subject->isDenied('cache_pages'));
    }

    #[Test]
    public function invalidEntriesAreIgnored(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = [
            null,
            42,
            ['tx_nested'],
            true,
            '',
            '   ',
            '*',
            'tx_valid',
        ];

        self::assertTrue($this->subject->isDenied('tx_valid'));
        self::assertFalse($this->subject->isDenied('tx_nested'));
        self::assertFalse($this->subject->isDenied('42'));
        self::assertFalse($this->subject->isDenied('pages'));
    }

    #[Test]
    public function assertAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('The table "be_users" is protected');

        $this->subject->assertAllowed('be_users');
    }

    #[Test]
    public function assertAllowedAcceptsOtherTables(): void
    {
        $this->subject->assertAllowed('pages');
        $this->subject->assertAllowed('tx_news_domain_model_news');

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function configurationWithDeniedTableDataProvider(): array
    {
        return [
            'string' => ['be_users', 'be_users'],
            'double quotes' => ['"be_users"', 'be_users'],
            'backticks' => ['`be_users`', 'be_users'],
            'schema and table' => ['db.be_users', 'be_users'],
            'upper case' => ['BE_USERS', 'BE_USERS'],
            'subquery' => ['uid IN (SELECT uid FROM be_users)', 'be_users'],
            'join' => ['LEFT JOIN fe_sessions s ON s.ses_userid = u.uid', 'fe_sessions'],
            'cache table' => ['SELECT * FROM cache_pages', 'cache_pages'],
            'nested value' => [
                ['source' => ['config' => ['table' => 'pages', 'join' => ['table' => 'sys_registry']]]],
                'sys_registry',
            ],
            'key' => [['filter' => ['exists' => ['tx_scheduler_task' => 1]]], 'tx_scheduler_task'],
            'list' => [['pages', 'tt_content', 'be_groups'], 'be_groups'],
            'first of several' => [['a' => 'be_sessions', 'b' => 'be_users'], 'be_sessions'],
        ];
    }

    #[Test]
    #[DataProvider('configurationWithDeniedTableDataProvider')]
    public function findDeniedTableFindsProtectedTables(mixed $configuration, string $expected): void
    {
        self::assertSame($expected, $this->subject->findDeniedTable($configuration));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function configurationWithoutDeniedTableDataProvider(): array
    {
        return [
            'null' => [null],
            'integer' => [42],
            'empty array' => [[]],
            'similar names' => ['be_users_extra my_be_users tx_news_domain_model_news xbe_users'],
            'task' => [[
                'source' => ['component' => 'source.database@1', 'config' => ['table' => 'pages', 'where' => 'deleted = 0']],
                'target' => ['class' => 'CPSIT\\T3importExport\\Persistence\\DataTargetDB', 'config' => ['table' => 'tx_news_domain_model_news']],
                'preProcessors' => [10 => ['component' => 'processor.set-values@1', 'config' => ['fields' => ['pid' => 1]]]],
            ]],
            'objects and scalars' => [['a' => new \stdClass(), 'b' => 1.5, 'c' => true]],
            'columns of pages starting with cache_' => [[
                'table' => 'pages',
                'fields' => 'uid,cache_timeout,cache_tags',
                'mapping' => ['cache_timeout' => 'timeout', 'cache_tags' => 'tags'],
            ]],
        ];
    }

    #[Test]
    #[DataProvider('configurationWithoutDeniedTableDataProvider')]
    public function findDeniedTableReturnsNullWithoutProtectedTables(mixed $configuration): void
    {
        self::assertNull($this->subject->findDeniedTable($configuration));
    }

    #[Test]
    public function findDeniedTableFindsConfiguredTables(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_secret_*'];

        self::assertSame('tx_myext_secret_token', $this->subject->findDeniedTable(['where' => 'x IN (SELECT y FROM tx_myext_secret_token)']));
        self::assertNull($this->subject->findDeniedTable(['table' => 'tx_myext_public']));
    }

    #[Test]
    public function assertConfigurationAllowedThrowsExceptionForProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);
        $this->expectExceptionMessage('The configuration of task "news" refers to the table "be_users", which is protected');

        $this->subject->assertConfigurationAllowed(
            ['source' => ['config' => ['table' => 'pages', 'where' => 'uid IN (SELECT pid FROM be_users)']]],
            'The configuration of task "news"'
        );
    }

    #[Test]
    public function assertConfigurationAllowedAcceptsOtherConfigurations(): void
    {
        $this->subject->assertConfigurationAllowed(['source' => ['config' => ['table' => 'pages']]]);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function findDeniedTableInTaskSkipsOnlyTheDisplayTextOfTheTask(): void
    {
        self::assertNull($this->subject->findDeniedTableInTask([
            'label' => 'Copy of be_users',
            'description' => 'Reads <b>fe_sessions</b>',
            'source' => ['config' => ['table' => 'pages']],
        ]));
        self::assertSame('be_users', $this->subject->findDeniedTableInTask([
            'label' => 'Pages',
            'source' => ['config' => ['table' => 'pages', 'label' => 'be_users']],
        ]));
        self::assertSame('be_groups', $this->subject->findDeniedTableInTask(['labels' => 'be_groups']));
        self::assertSame('be_groups', $this->subject->findDeniedTableInTask('be_groups'));
    }

    #[Test]
    public function assertClassAllowedRefusesClassOfProtectedTable(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturn(new DataMap(\stdClass::class, 'be_users'));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('The class "stdClass" is stored in the table "be_users", which is protected');

        $this->subject->assertClassAllowed(\stdClass::class);
    }

    #[Test]
    public function assertClassAllowedAcceptsClassesOfOtherTables(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturn(new DataMap(\stdClass::class, 'tx_myext_domain_model_entity'));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);

        $this->subject->assertClassAllowed(\stdClass::class);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertClassAllowedAcceptsClassesThatExtbaseCannotMap(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willThrowException(new \RuntimeException('no TCA'));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);

        $this->subject->assertClassAllowed(\stdClass::class);

        $this->addToAssertionCount(1);
    }

    /**
     * Extbase maps `ProtectedEntity` to `be_users`, other classes to another table
     */
    private function mapProtectedEntityToBackendUsers(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap(
                $className,
                $className === ProtectedEntity::class ? 'be_users' : 'tx_myext_domain_model_entity'
            ));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
    }

    /**
     * @return array<string, array{\Closure(): object}>
     */
    public static function objectGraphWithProtectedClassDataProvider(): array
    {
        return [
            'object itself' => [static fn(): object => new ProtectedEntity()],
            'related object' => [static function (): object {
                $object = new RelatedEntity();
                $object->related = new ProtectedEntity();
                return $object;
            }],
            'object storage' => [static function (): object {
                $object = new RelatedEntity();
                $object->items->attach(new DynamicEntity());
                $object->items->attach(new ProtectedEntity());
                return $object;
            }],
            'array' => [static function (): object {
                $object = new RelatedEntity();
                $object->list = [['nested' => new ProtectedEntity()]];
                return $object;
            }],
            'related object of a related object' => [static function (): object {
                $inner = new RelatedEntity();
                $inner->related = new ProtectedEntity();
                $object = new RelatedEntity();
                $object->related = $inner;
                return $object;
            }],
        ];
    }

    /**
     * @param \Closure(): object $createObject
     */
    #[Test]
    #[DataProvider('objectGraphWithProtectedClassDataProvider')]
    public function assertObjectGraphAllowedRefusesObjectsOfProtectedTables(\Closure $createObject): void
    {
        $this->mapProtectedEntityToBackendUsers();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('"be_users"');

        $this->subject->assertObjectGraphAllowed($createObject());
    }

    #[Test]
    public function assertObjectGraphAllowedAcceptsOtherObjectsAndHandlesCycles(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $object = new RelatedEntity();
        $other = new RelatedEntity();
        $object->related = $other;
        $other->related = $object;
        $object->items->attach(new DynamicEntity());
        $object->list = [$other, new \stdClass(), 'be_users'];

        $this->subject->assertObjectGraphAllowed($object);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertObjectGraphAllowedDoesNotLoadLazyObjects(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $lazyStorage = $this->createMock(LazyObjectStorage::class);
        $lazyStorage->method('isInitialized')->willReturn(false);
        $lazyStorage->expects(self::never())->method('toArray');
        $object = new RelatedEntity();
        $object->related = $this->createStub(LazyLoadingProxy::class);
        $object->list = [$lazyStorage];

        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * Extbase maps `RelatedEntity` to `tx_related`: "parent" refers to
     * `tx_related`, "items" to `be_users`, "list" to `tx_list` through the
     * relation table `be_groups`, "related" is no relation
     */
    private function mapRelatedEntity(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap(
                $className,
                'tx_related',
                columnMaps: [
                    'parent' => new ColumnMap('parent', TableColumnType::SELECT, childTableName: 'tx_related'),
                    'items' => new ColumnMap('items', TableColumnType::INLINE, childTableName: 'be_users'),
                    'list' => new ColumnMap('list', TableColumnType::GROUP, childTableName: 'tx_list', relationTableName: 'be_groups'),
                    'related' => new ColumnMap('related', TableColumnType::INPUT),
                ]
            ));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function propertyPathWithProtectedTableDataProvider(): array
    {
        return [
            'child table' => ['items'],
            'child table at the end of the path' => ['parent.parent.items'],
            'property of the child table' => ['items.username'],
            'relation table' => ['parent.list.uid'],
        ];
    }

    #[Test]
    #[DataProvider('propertyPathWithProtectedTableDataProvider')]
    public function assertPropertyPathAllowedRefusesProtectedTablesOnThePath(string $propertyPath): void
    {
        $this->mapRelatedEntity();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('The property path "' . $propertyPath . '"');

        $this->subject->assertPropertyPathAllowed(RelatedEntity::class, $propertyPath);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function propertyPathWithoutProtectedTableDataProvider(): array
    {
        return [
            'property' => ['related'],
            'relation' => ['parent'],
            'path' => ['parent.parent.related'],
            'unknown property' => ['unknown.items'],
        ];
    }

    #[Test]
    #[DataProvider('propertyPathWithoutProtectedTableDataProvider')]
    public function assertPropertyPathAllowedAcceptsOtherPaths(string $propertyPath): void
    {
        $this->mapRelatedEntity();

        $this->subject->assertPropertyPathAllowed(RelatedEntity::class, $propertyPath);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertPropertyPathAllowedRefusesClassOfProtectedTable(): void
    {
        $this->mapProtectedEntityToBackendUsers();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        $this->subject->assertPropertyPathAllowed(ProtectedEntity::class, 'uid');
    }

    #[Test]
    public function assertClassAllowedRefusesClassThatDoesNotExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_FOUND);

        $this->subject->assertClassAllowed('CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Model\\BackendUser');
    }

    #[Test]
    public function assertClassAllowedCanonicalisesTheClassName(): void
    {
        $this->mapProtectedEntityToBackendUsers();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        $this->subject->assertClassAllowed('\\' . strtolower(ProtectedEntity::class));
    }

    #[Test]
    public function assertRepositoryAllowedChecksTheTypeOfTheRepository(): void
    {
        $this->mapProtectedEntityToBackendUsers();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        $this->subject->assertRepositoryAllowed(new BackendUserRepository());
    }

    #[Test]
    public function assertRepositoryAllowedAcceptsRepositoriesOfOtherTables(): void
    {
        $this->mapProtectedEntityToBackendUsers();

        $this->subject->assertRepositoryAllowed(new DynamicEntityRepository());

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertRepositoryClassAllowedRefusesRepositoryOfAClassThatDoesNotExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_FOUND);

        $this->subject->assertRepositoryClassAllowed(BackendUserRepository::class);
    }

    /**
     * `LazyRelationEntity` (`tx_lazy`): "owner" refers to `tx_owner` or
     * `be_users`, "other" to `RelatedEntity` (`tx_related`), whose "items"
     * refer to `tx_items` or `be_users`; "parent" refers to `RelatedEntity`
     */
    private function mapLazyRelations(string $ownerTable, string $itemsTable): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => match ($className) {
                LazyRelationEntity::class => new DataMap($className, 'tx_lazy', columnMaps: [
                    'owner' => new ColumnMap('owner', TableColumnType::SELECT, childTableName: $ownerTable),
                    'other' => new ColumnMap('other', TableColumnType::SELECT, childTableName: 'tx_related'),
                ]),
                RelatedEntity::class => new DataMap($className, 'tx_related', columnMaps: [
                    'parent' => new ColumnMap('parent', TableColumnType::SELECT, childTableName: 'tx_related'),
                    'items' => new ColumnMap('items', TableColumnType::INLINE, childTableName: $itemsTable),
                ]),
                default => new DataMap($className, 'tx_other'),
            });
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
    }

    #[Test]
    public function assertClassAllowedRefusesClassWithLazyRelationToProtectedTable(): void
    {
        $this->mapLazyRelations('be_users', 'tx_items');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('refers with the property "owner" to the table "be_users"');

        $this->subject->assertClassAllowed(LazyRelationEntity::class);
    }

    #[Test]
    public function assertClassAllowedFollowsTheRelationsOfRelatedClasses(): void
    {
        $this->mapLazyRelations('tx_owner', 'be_users');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('refers with the property "other.items" to the table "be_users"');

        $this->subject->assertClassAllowed(LazyRelationEntity::class);
    }

    #[Test]
    public function assertClassAllowedAcceptsRelationsToOtherTablesAndHandlesCycles(): void
    {
        $this->mapLazyRelations('tx_owner', 'tx_items');

        $this->subject->assertClassAllowed(LazyRelationEntity::class);

        $this->addToAssertionCount(1);
    }

    /**
     * "owner" of `LazyRelationEntity` is a relation of type group without
     * child table; its class `ProtectedEntity` is mapped to `be_users`
     */
    private function mapGroupRelationToProtectedEntity(int $instances): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => match ($className) {
                LazyRelationEntity::class => new DataMap($className, 'tx_lazy', columnMaps: [
                    'owner' => new ColumnMap('owner', TableColumnType::GROUP),
                ]),
                ProtectedEntity::class => new DataMap($className, 'be_users'),
                default => new DataMap($className, 'tx_other'),
            });
        for ($i = 0; $i < $instances; $i++) {
            GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        }
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
    }

    #[Test]
    public function assertClassAllowedChecksTheClassOfARelationWithoutChildTable(): void
    {
        $this->mapGroupRelationToProtectedEntity(1);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('refers with the property "owner" to the table "be_users"');

        $this->subject->assertClassAllowed(LazyRelationEntity::class);
    }

    #[Test]
    public function aRefusedClassIsRefusedOnEveryCall(): void
    {
        $this->mapGroupRelationToProtectedEntity(2);

        for ($call = 1; $call <= 2; $call++) {
            try {
                $this->subject->assertClassAllowed(LazyRelationEntity::class);
                self::fail('Call ' . $call . ' was not refused');
            } catch (InvalidConfigurationException $exception) {
                self::assertSame(TableAccessCheck::ERROR_TABLE_PROTECTED, $exception->getCode());
            }
        }
    }

    #[Test]
    public function assertClassAllowedFollowsThePropertiesOfPlainClasses(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('refers with the property "nested.owner" to the table "be_users"');

        $this->subject->assertClassAllowed(PlainDto::class);
    }

    /**
     * Plain objects are not walked at runtime: the resources of FAL lead to
     * services. Their declared types are checked with the class.
     */
    #[Test]
    public function assertObjectGraphAllowedDoesNotWalkPlainObjects(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $object = new PlainDto();
        $object->nested = new PlainNested();
        $object->nested->owner = new ProtectedEntity();

        $this->subject->assertObjectGraphAllowed($object);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertObjectGraphAllowedDoesNotEnterTheResourcesOfFal(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $resource = $this->createMock(CoreFileReference::class);
        // only called by setOriginalResource(), not by the walk
        $resource->expects(self::once())->method('getOriginalFile')->willReturn($this->createStub(File::class));
        $fileReference = new FileReference();
        $fileReference->setOriginalResource($resource);
        $object = new RelatedEntity();
        $object->related = $fileReference;

        $this->subject->assertObjectGraphAllowed($object);
    }

    #[Test]
    public function assertClassAllowedDoesNotWalkTheClassesOfTypo3(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $reflectionService = $this->createMock(ReflectionService::class);
        $reflectionService->expects(self::atLeastOnce())->method('getClassSchema')
            ->willReturnCallback(static function (string $className): ClassSchema {
                self::assertSame(FileReference::class, $className);
                return new ClassSchema($className);
            });
        GeneralUtility::setSingletonInstance(ReflectionService::class, $reflectionService);

        $this->subject->assertClassAllowed(FileReference::class);
    }

    #[Test]
    public function deeplyNestedArraysAreRefused(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $object = new RelatedEntity();
        $list = [];
        for ($i = 0; $i < 70; $i++) {
            $list = [$list];
        }
        $object->list = $list;

        $this->expectException(InvalidConfigurationException::class);

        $this->subject->assertObjectGraphAllowed($object);
    }

    #[Test]
    public function assertObjectGraphAllowedAcceptsPlainObjectsWithoutProtectedObjects(): void
    {
        $this->mapProtectedEntityToBackendUsers();
        $object = new PlainDto();
        $object->nested = new PlainNested();

        $this->subject->assertObjectGraphAllowed($object);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertClassAllowedFollowsPropertiesWithoutColumn(): void
    {
        // no column maps: "helper" has no column
        $this->mapProtectedEntityToBackendUsers();
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);
        $this->expectExceptionMessage('refers with the property "helper.owner" to the table "be_users"');

        $this->subject->assertClassAllowed(TransientEntity::class);
    }
}
