<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Security;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\Dto\TaskDemand;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Service\DataTransferProcessor;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The database components refuse protected tables
 */
class ProtectedTablesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        // the configuration uses raw SQL (where)
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
    }

    private function countRecords(string $table): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, []);
    }

    private function expectProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"be_users" is protected');
    }

    #[Test]
    public function dataTargetDBDoesNotWriteIntoBeUsers(): void
    {
        $subject = $this->get(DataTargetDB::class);

        try {
            $subject->persist(['username' => 'foo', 'admin' => 1], ['table' => 'be_users']);
            self::fail('The record was written');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
        }

        self::assertSame(1, $this->countRecords('be_users'));
    }

    #[Test]
    public function dataTargetDBDoesNotUpdateBeUsers(): void
    {
        $subject = $this->get(DataTargetDB::class);

        try {
            $subject->persist(['__identity' => 1, 'admin' => 1], ['table' => '`BE_USERS`']);
            self::fail('The record was updated');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
        }

        $admin = $this->getConnectionPool()->getConnectionForTable('be_users')
            ->select(['admin'], 'be_users', ['uid' => 1])->fetchOne();
        self::assertSame(0, (int)$admin);
    }

    #[Test]
    public function dataSourceDBDoesNotReadBeUsers(): void
    {
        $this->expectProtectedTable();

        $this->get(DataSourceDB::class)->getRecords(['table' => 'be_users']);
    }

    #[Test]
    public function dataSourceDBRefusesSubqueryOnBeUsers(): void
    {
        $this->expectProtectedTable();

        $this->get(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'fields' => 'uid',
            'where' => 'uid IN (SELECT uid FROM be_users)',
        ]);
    }

    #[Test]
    public function dataSourceDBRefusesProtectedTableFromExpression(): void
    {
        $this->expectProtectedTable();

        $this->get(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'fields' => 'uid',
            'where' => ['expression' => "'uid IN (SELECT uid FROM ' ~ 'be_' ~ 'users)'"],
        ]);
    }

    #[Test]
    public function dataSourceDBReadsOtherTables(): void
    {
        $records = $this->get(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'fields' => 'uid',
            'where' => 'uid IN (SELECT uid FROM pages WHERE pid = 1)',
            'orderBy' => 'uid',
        ]);

        self::assertSame([['uid' => 2], ['uid' => 3]], $records);
    }

    #[Test]
    public function configuredTablesAreProtected(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_*', 'pages'];

        try {
            $this->get(DataTargetDB::class)->persist(['title' => 'foo'], ['table' => 'pages']);
            self::fail('The record was written');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
        } finally {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        }

        self::assertSame(3, $this->countRecords('pages'));
    }

    /**
     * The task updates pages and has a pre processor which reads be_users
     */
    private function getTaskSettings(): array
    {
        return [
            'source' => [
                'class' => DataSourceDB::class,
                'config' => ['table' => 'pages', 'fields' => 'title', 'where' => 'uid = 2'],
            ],
            'target' => [
                'class' => DataTargetDB::class,
                'config' => ['table' => 'pages'],
            ],
            'initializers' => [
                '10' => [
                    'class' => \CPSIT\T3importExport\Component\Initializer\UpdateTable::class,
                    'config' => ['table' => 'pages', 'where' => '1=1', 'setFields' => ['title' => 'changed']],
                ],
            ],
            'preProcessors' => [
                '10' => [
                    'class' => \CPSIT\T3importExport\Component\PreProcessor\LookUpDB::class,
                    'config' => [
                        'targetField' => 'title',
                        'select' => ['table' => 'pages', 'fields' => 'title', 'where' => 'uid IN (SELECT uid FROM be_users)'],
                    ],
                ],
            ],
        ];
    }

    #[Test]
    public function taskWithProtectedTableIsRefusedAsAWhole(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1795400352);
        $this->expectExceptionMessage('The configuration of the task "refused" uses the protected table "be_users"');

        try {
            $this->get(TransferTaskFactory::class)->get($this->getTaskSettings(), 'refused');
        } finally {
            self::assertSame(3, $this->countRecords('pages'), 'no page was written');
            $titles = $this->getConnectionPool()->getConnectionForTable('pages')
                ->select(['title'], 'pages', ['title' => 'changed'])->fetchAllAssociative();
            self::assertSame([], $titles, 'the initializer did not run');
        }
    }

    #[Test]
    public function setWithTaskWithProtectedTableIsRefusedAsAWhole(): void
    {
        $allowedTask = $this->getTaskSettings();
        unset($allowedTask['preProcessors']);
        $settings = [
            'import' => [
                'tasks' => [
                    'allowed' => $allowedTask,
                    'refused' => $this->getTaskSettings(),
                ],
            ],
        ];
        $transferSetFactory = $this->get(TransferSetFactory::class);
        $transferSetFactory->withSettings($settings);
        $processor = new DataTransferProcessor();

        try {
            $set = $transferSetFactory->get(['tasks' => 'allowed,refused'], 'set');
            $demand = new TaskDemand();
            $demand->setTasks($set->getTasks());
            $processor->buildQueue($demand);
            $processor->process($demand);
            self::fail('The set was not refused');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(1795400352, $exception->getCode());
        }

        $titles = $this->getConnectionPool()->getConnectionForTable('pages')
            ->select(['title'], 'pages', ['title' => 'changed'])->fetchAllAssociative();
        self::assertSame([], $titles, 'no task of the set did run');
    }

    #[Test]
    public function dataSourceDBRefusesWhereWithoutAllowRawSql(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        $this->get(DataSourceDB::class)->getRecords(['table' => 'pages', 'where' => 'pid = 1']);
    }

    #[Test]
    public function dataSourceDBReadsWithoutRawSqlAndWithoutAllowRawSql(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);

        $records = $this->get(DataSourceDB::class)->getRecords([
            'table' => 'pages',
            'fields' => 'uid, cache_timeout',
            'orderBy' => 'uid desc',
            'limit' => 1,
        ]);

        self::assertSame([['uid' => 3, 'cache_timeout' => 0]], $records);
    }

    #[Test]
    public function taskWithRawSqlIsRefusedWithoutAllowRawSql(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        $settings = $this->getTaskSettings();
        unset($settings['preProcessors']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1795400353);

        $this->get(TransferTaskFactory::class)->get($settings, 'rawSql');
    }

    #[Test]
    public function initializerRefusesUnsafeSqlWithAllowRawSql(): void
    {
        $records = [];

        try {
            $this->get(\CPSIT\T3importExport\Component\Initializer\DeleteFromTable::class)
                ->process(['table' => 'pages', 'where' => 'uid = 1; DELETE FROM pages'], $records);
            self::fail('The statement was run');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_RAW_SQL_REFUSED, $exception->getCode());
        }

        self::assertSame(3, $this->countRecords('pages'));
    }
}
