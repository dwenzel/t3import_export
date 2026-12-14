<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Security;

use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\Dto\TaskDemand;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Service\DataTransferProcessor;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Protected tables (@see TableAccessCheck) are neither read nor written
 */
class ProtectedTablesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/t3import_export'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getConnectionPool()->getConnectionForTable('be_users')
            ->insert('be_users', ['uid' => 1, 'pid' => 0, 'username' => 'editor', 'password' => 'hash']);
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'existing', 'doktype' => 1]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        parent::tearDown();
    }

    private function countRows(string $table): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, []);
    }

    /**
     * @return array<string, mixed>
     */
    private function getTaskSettings(string $where): array
    {
        return [
            'source' => [
                'class' => DataSourceDB::class,
                'config' => [
                    'table' => 'pages',
                    'where' => $where,
                ],
            ],
            'target' => [
                'class' => DataTargetDB::class,
                'config' => [
                    'table' => 'pages',
                    'ignoreIdentity' => '1',
                    'unsetKeys' => 'uid',
                ],
            ],
        ];
    }

    /**
     * @test
     */
    public function dataTargetDBDoesNotWriteProtectedTable(): void
    {
        $subject = GeneralUtility::makeInstance(DataTargetDB::class);
        try {
            $subject->persist(['pid' => 0, 'username' => 'admin2', 'admin' => 1], ['table' => 'be_users']);
            self::fail('Expected exception');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
        }

        self::assertSame(1, $this->countRows('be_users'));
    }

    /**
     * @test
     */
    public function dataSourceDBDoesNotReadProtectedTable(): void
    {
        $subject = GeneralUtility::makeInstance(DataSourceDB::class);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $subject->getRecords(['table' => 'be_users', 'fields' => 'username,password']);
    }

    /**
     * @test
     */
    public function taskWithSubqueryOnProtectedTableIsRefusedAsAWhole(): void
    {
        $settings = $this->getTaskSettings('uid IN (SELECT uid FROM be_users)');
        $settings['initializers'] = [
            '10' => [
                'class' => \CPSIT\T3importExport\Component\Initializer\TruncateTables::class,
                'config' => ['tables' => 'pages'],
            ],
        ];

        try {
            GeneralUtility::makeInstance(TransferTaskFactory::class)->get($settings, 'foo');
            self::fail('Expected exception');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_CONFIGURATION_DENIED, $exception->getCode());
            self::assertStringContainsString('be_users', $exception->getMessage());
        }

        self::assertSame(1, $this->countRows('pages'));
        self::assertSame(1, $this->countRows('be_users'));
    }

    /**
     * @test
     */
    public function tableAddedByExtensionConfigurationIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['pag*'];
        try {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_DENIED);
            GeneralUtility::makeInstance(TransferTaskFactory::class)->get($this->getTaskSettings('uid = 1'), 'foo');
        } finally {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        }
    }

    /**
     * @test
     */
    public function taskWithOtherTablesIsProcessed(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $task = GeneralUtility::makeInstance(TransferTaskFactory::class)
            ->get($this->getTaskSettings('uid = 1'), 'foo');
        $demand = GeneralUtility::makeInstance(TaskDemand::class);
        $demand->setTasks([$task]);
        $processor = GeneralUtility::makeInstance(DataTransferProcessor::class);

        $processor->buildQueue($demand);
        $processor->process($demand);

        self::assertSame(2, $this->countRows('pages'));
    }

    /**
     * @test
     */
    public function taskWithSqlIsRefusedWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL);

        GeneralUtility::makeInstance(TransferTaskFactory::class)->get($this->getTaskSettings('uid = 1'), 'foo');
    }

    /**
     * @test
     */
    public function stackedStatementIsRefusedWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        try {
            GeneralUtility::makeInstance(TransferTaskFactory::class)
                ->get($this->getTaskSettings('uid = 1; DELETE FROM pages'), 'foo');
            self::fail('Expected exception');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_RAW_SQL_DENIED, $exception->getCode());
        }

        self::assertSame(1, $this->countRows('pages'));
    }

    /**
     * @test
     */
    public function dataSourceDBRefusesWhereWithoutAllowRawSql(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        GeneralUtility::makeInstance(DataSourceDB::class)->getRecords(['table' => 'pages', 'where' => 'uid = 1']);
    }
}
