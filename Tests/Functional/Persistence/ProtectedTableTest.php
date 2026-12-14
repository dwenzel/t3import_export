<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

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

use CPSIT\T3importExport\Component\PreProcessor\MapFields;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RelatedDomainObject;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\BackendUser;
use TYPO3\CMS\Extbase\Domain\Model\FrontendUser;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The database components do not read or write protected tables
 * (TableAccessCheck); a task with such a table in its configuration is not
 * created.
 *
 * Run with the functional test configuration of the testing framework, e.g.
 * typo3DatabaseDriver=pdo_sqlite .Build/bin/phpunit
 *   -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/FunctionalTests.xml
 *   Tests/Functional/Persistence
 */
class ProtectedTableTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/t3import_export'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getConnectionPool()->getConnectionForTable('be_users')
            ->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'editor', 'admin' => 0]);
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Page']);
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']
        );
        parent::tearDown();
    }

    /**
     * @test
     */
    public function dataTargetDBDoesNotWriteBackendUsers(): void
    {
        $dataTarget = GeneralUtility::makeInstance(DataTargetDB::class);

        foreach ([['username' => 'new'], ['__identity' => 1, 'admin' => 1]] as $record) {
            try {
                $dataTarget->persist($record, [DataTargetDB::FIELD_TABLE => 'be_users']);
                self::fail('The record was written into be_users.');
            } catch (InvalidConfigurationException $exception) {
                self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
            }
        }

        $rows = $this->getConnectionPool()->getConnectionForTable('be_users')
            ->select(['uid', 'admin'], 'be_users')->fetchAllAssociative();
        self::assertSame([['uid' => 1, 'admin' => 0]], $this->toIntegers($rows));
    }

    /**
     * @test
     */
    public function dataTargetDBDoesNotWriteTableOfExtensionConfiguration(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['pages'];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        GeneralUtility::makeInstance(DataTargetDB::class)
            ->persist(['title' => 'New'], [DataTargetDB::FIELD_TABLE => 'pages']);
    }

    /**
     * @test
     */
    public function dataTargetDBWritesOtherTables(): void
    {
        $dataTarget = GeneralUtility::makeInstance(DataTargetDB::class);

        self::assertTrue($dataTarget->persist(['pid' => 0, 'title' => 'New'], [DataTargetDB::FIELD_TABLE => 'pages']));
        self::assertTrue($dataTarget->persist(['__identity' => 1, 'title' => 'Changed'], [DataTargetDB::FIELD_TABLE => 'pages']));

        $titles = $this->getConnectionPool()->getConnectionForTable('pages')
            ->select(['title'], 'pages', [], [], ['uid' => 'ASC'])->fetchFirstColumn();
        self::assertSame(['Changed', 'New'], $titles);
    }

    public function protectedSourceConfigurationDataProvider(): array
    {
        return [
            'table' => [['table' => 'be_users']],
            'quoted table' => [['table' => '`be_users`']],
            'upper case table' => [['table' => 'BE_USERS']],
            'subquery in where' => [['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']],
            'subquery in fields' => [['table' => 'pages', 'fields' => 'uid, (SELECT username FROM be_users LIMIT 1) AS title']],
        ];
    }

    /**
     * @test
     * @dataProvider protectedSourceConfigurationDataProvider
     */
    public function dataSourceDBDoesNotReadBackendUsers(array $configuration): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords($configuration);
    }

    /**
     * @test
     */
    public function dataSourceDBReadsOtherTables(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $records = GeneralUtility::makeInstance(DataSourceDB::class)
            ->getRecords(['table' => 'pages', 'fields' => 'uid,title', 'where' => 'uid IN (SELECT uid FROM pages)']);

        self::assertSame([['uid' => 1, 'title' => 'Page']], $this->toIntegers($records));
    }

    /**
     * @test
     */
    public function dataSourceDBDoesNotUseWhereWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords(['table' => 'pages', 'where' => 'uid = 1']);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesForbiddenSqlWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_DENIED);

        GeneralUtility::makeInstance(DataSourceDB::class)
            ->getRecords(['table' => 'pages', 'where' => 'uid IN (SELECT 1 FROM information_schema.tables)']);
    }

    /**
     * @test
     */
    public function dataSourceDBReadsWithoutWhere(): void
    {
        $records = GeneralUtility::makeInstance(DataSourceDB::class)
            ->getRecords(['table' => 'pages', 'fields' => 'uid,title']);

        self::assertSame([['uid' => 1, 'title' => 'Page']], $this->toIntegers($records));
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesRenderedWhereWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        GeneralUtility::makeInstance(DataSourceDB::class)
            ->getRecords(['table' => 'pages', 'where' => ['_typoScriptNodeValue' => 'TEXT', 'value' => 'uid = 1']]);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesDatabaseGetData(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'where' => ['_typoScriptNodeValue' => 'TEXT', 'value' => 'title = ', 'dataWrap' => '|{DB:be_users:1:username}'],
        ]);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesGetDataAssembledByDataWrap(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'where' => [
                '_typoScriptNodeValue' => 'TEXT',
                'value' => 'title = ',
                'dataWrap' => ['_typoScriptNodeValue' => '|{B:be_users:1:username}', 'wrap' => '|'],
                'data' => ['_typoScriptNodeValue' => 'B:be_users:1:username', 'wrap' => 'D|'],
            ],
        ]);
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesInsertDataTurnedOnByWrap(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'where' => [
                '_typoScriptNodeValue' => 'TEXT',
                'value' => 'title = {D',
                'wrap' => '|B:be_users:1:username}',
                'insertData' => ['wrap' => '1'],
            ],
        ]);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesRepositoryName(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_RESOLVED);

        GeneralUtility::makeInstance(DataSourceDynamicRepository::class)
            ->getRecords(['class' => 'TYPO3\\CMS\\Extbase\\Domain\\Repository\\BackendUser']);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryRefusesBackendUsers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        GeneralUtility::makeInstance(DataSourceDynamicRepository::class)->getRecords(['class' => BackendUser::class]);
    }

    /**
     * @test
     */
    public function dataSourceDynamicRepositoryReadsFrontendUsers(): void
    {
        $records = GeneralUtility::makeInstance(DataSourceDynamicRepository::class)
            ->getRecords(['class' => FrontendUser::class]);

        self::assertCount(0, $records);
    }

    /**
     * @test
     */
    public function taskWithSqlIsRefusedWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL);

        GeneralUtility::makeInstance(TransferTaskFactory::class)->get(
            [
                'source' => ['config' => ['table' => 'pages', 'where' => 'uid = 1']],
                'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'pages']],
            ],
            'pages'
        );
    }

    /**
     * @test
     */
    public function taskWithProtectedTableInConfigurationIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_DENIED);

        GeneralUtility::makeInstance(TransferTaskFactory::class)->get(
            [
                'source' => [
                    'class' => DataSourceDB::class,
                    'config' => ['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)'],
                ],
                'target' => [
                    'class' => DataTargetDB::class,
                    'config' => ['table' => 'pages'],
                ],
            ],
            'pages'
        );
    }

    /**
     * @test
     */
    public function taskWithoutProtectedTableIsCreated(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        // the columns cache_timeout and cache_tags of pages are not protected
        $this->createTaskWithCacheColumns();
    }

    private function createTaskWithCacheColumns(): void
    {
        $task = GeneralUtility::makeInstance(TransferTaskFactory::class)->get(
            [
                'source' => [
                    'class' => DataSourceDB::class,
                    'config' => [
                        'table' => 'pages',
                        'fields' => 'uid, title, cache_timeout, cache_tags',
                        'where' => 'uid IN (SELECT uid FROM pages)',
                    ],
                ],
                'target' => [
                    'class' => DataTargetDB::class,
                    'config' => ['table' => 'pages', 'allowedFields' => 'title,cache_timeout,cache_tags'],
                ],
                'preProcessors' => [
                    10 => [
                        'class' => MapFields::class,
                        'config' => ['fields' => ['cache_timeout' => 'cache_timeout', 'cache_tags' => 'cache_tags']],
                    ],
                ],
            ],
            'pages'
        );

        self::assertInstanceOf(DataSourceDB::class, $task->getSource());
        self::assertInstanceOf(DataTargetDB::class, $task->getTarget());
        self::assertInstanceOf(MapFields::class, $task->getPreProcessors()[10]);
    }

    /**
     * @test
     */
    public function dataTargetRepositoryDoesNotSaveObjectWithRelatedBackendUser(): void
    {
        $repository = $this->getMockBuilder(Repository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $repository->expects(self::never())->method('add');
        $dataTarget = new DataTargetRepository(RelatedDomainObject::class, $repository);
        $object = new RelatedDomainObject();
        $object->setOwner(new BackendUser());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $dataTarget->persist($object);
    }

    /**
     * @test
     */
    public function dataTargetRepositoryChecksRelatedFrontendUser(): void
    {
        $repository = $this->getMockBuilder(Repository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $repository->expects(self::once())->method('add');
        $dataTarget = new DataTargetRepository(RelatedDomainObject::class, $repository);
        $object = new RelatedDomainObject();
        $object->getItems()->attach(new FrontendUser());

        $dataTarget->persist($object);
    }

    /**
     * Database drivers return integers as strings or as integers
     */
    private function toIntegers(array $rows): array
    {
        foreach ($rows as &$row) {
            foreach ($row as $key => $value) {
                if (is_numeric($value)) {
                    $row[$key] = (int)$value;
                }
            }
        }

        return $rows;
    }
}
