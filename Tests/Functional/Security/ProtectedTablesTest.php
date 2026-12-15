<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Security;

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

use CPSIT\ImportExportCore\Configuration\ConfigurationHandler;
use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Command\ExportSetCommand;
use CPSIT\T3importExport\Command\ExportTaskCommand;
use CPSIT\T3importExport\Command\ValidateConfigurationCommand;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Security\TableCheckingTransferTaskFactory;
use CPSIT\T3importExport\Service\TransferService;
use CPSIT\T3importExport\Tests\Unit\Command\ArgvCommandTester;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tasks cannot read or write protected tables, see `TableAccessCheck`
 */
final class ProtectedTablesTest extends FunctionalTestCase
{
    private const string FIXTURE_DIRECTORY = 'Tests/Functional/Fixtures/ProtectedTables';

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [
            'EXT:t3import_export/' . self::FIXTURE_DIRECTORY,
        ];
        DeprecationUtility::reset();
        set_error_handler(static fn(): bool => true, E_USER_DEPRECATED);
    }

    #[\Override]
    protected function tearDown(): void
    {
        restore_error_handler();
        DeprecationUtility::reset();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
        parent::tearDown();
    }

    private static function fixtureFile(): string
    {
        return \dirname(__DIR__, 3) . '/' . self::FIXTURE_DIRECTORY . '/tasks.yaml';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $table): array
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable($table);

        return $connection->executeQuery(
            'SELECT * FROM ' . $connection->quoteIdentifier($table) . ' ORDER BY ' . $connection->quoteIdentifier('uid')
        )->fetchAllAssociative();
    }

    #[Test]
    public function taskFactoryOfTheContainerChecksTheTables(): void
    {
        self::assertInstanceOf(TableCheckingTransferTaskFactory::class, $this->get(TransferTaskFactory::class));
    }

    #[Test]
    public function dataTargetDBCannotWriteBackendUsers(): void
    {
        $rows = $this->rows('be_users');
        $target = $this->get(DataTargetDB::class);

        try {
            $target->persist(['username' => 'new', 'admin' => 1], ['table' => 'be_users']);
            self::fail('No exception thrown');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_PROTECTED, $exception->getCode());
        }
        $target->persistAll();

        self::assertSame($rows, $this->rows('be_users'));
    }

    #[Test]
    public function dataTargetDBCannotUpdateBackendUsers(): void
    {
        $rows = $this->rows('be_users');
        $target = $this->get(DataTargetDB::class);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        try {
            $target->persist(['__identity' => 1, 'admin' => 0], ['table' => 'BE_USERS']);
        } finally {
            self::assertSame($rows, $this->rows('be_users'));
        }
    }

    #[Test]
    public function dataTargetDBWritesOtherTables(): void
    {
        $target = $this->get(DataTargetDB::class);

        self::assertTrue($target->persist(['pid' => 1, 'title' => 'New page'], ['table' => 'pages']));
        $target->persistAll();

        self::assertContains('New page', array_column($this->rows('pages'), 'title'));
    }

    #[Test]
    public function dataSourceDBCannotReadBackendUsers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        $this->get(DataSourceDB::class)->getRecords(['table' => 'be_users']);
    }

    #[Test]
    public function dataSourceDBCannotReadBackendUsersInSubquery(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $this->get(DataSourceDB::class)->getRecords(['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']);
    }

    #[Test]
    public function dataSourceDBReadsOtherTables(): void
    {
        $records = $this->get(DataSourceDB::class)->getRecords(['table' => 'pages', 'fields' => ['uid', 'title'], 'where' => ['uid' => 1]]);

        self::assertSame(['Root'], array_column(\is_array($records) ? $records : iterator_to_array($records, false), 'title'));
    }

    #[Test]
    public function taskWithProtectedTableIsRefusedAsAWhole(): void
    {
        $pages = $this->rows('pages');

        try {
            $task = $this->get(TransferTaskFactory::class)->create('pagesToBackendUsers', [
                'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
                'initializers' => [10 => ['component' => 'initializer.update-table@1', 'config' => ['table' => 'pages', 'where' => 'uid > 0', 'setFields' => ['title' => 'changed']]]],
                'target' => ['class' => 'DataTargetDB', 'config' => ['table' => 'be_users']],
            ]);
            $this->get(TransferService::class)->run([$task]);
            self::fail('No exception thrown');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE, $exception->getCode());
            self::assertStringContainsString('task "pagesToBackendUsers"', $exception->getMessage());
        }

        self::assertSame($pages, $this->rows('pages'));
    }

    #[Test]
    public function displayTextOfTheTaskIsNotSearched(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('pages', [
            'label' => 'Pages, not be_users',
            'description' => 'Does not read fe_sessions',
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'target' => ['component' => 'target.null@1'],
        ]);

        self::assertSame('Pages, not be_users', $task->getLabel());
    }

    #[Test]
    public function taskWithConfiguredProtectedTableIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tt_*'];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $this->get(TransferTaskFactory::class)->create('content', [
            'source' => ['component' => 'source.database@1', 'config' => ['table' => 'tt_content']],
            'target' => ['component' => 'target.null@1'],
        ]);
    }

    #[Test]
    public function setWithTaskWithProtectedTableIsRefused(): void
    {
        $configurationHandler = $this->get(ConfigurationHandler::class);
        $configurationHandler->addConfiguration($this->get(YamlConfigurationLoader::class), self::fixtureFile());

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $this->get(TransferSetFactory::class)->get(['tasks' => 'pages,backendUsers'], 'withBackendUsers');
    }

    #[Test]
    public function exportTaskCommandRefusesTaskWithProtectedTable(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ExportTaskCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['task' => 'pagesOfBackendUsers', '--yaml-config' => self::fixtureFile()]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $exitCode, $display);
        self::assertStringContainsString('refers to the table "be_users", which is protected', $display);
        self::assertStringContainsString((string)TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE, $display);
    }

    #[Test]
    public function exportTaskCommandRunsOtherTasks(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ExportTaskCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['task' => 'pages', '--yaml-config' => self::fixtureFile()]);

        self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
    }

    #[Test]
    public function exportSetCommandRefusesSetWithProtectedTable(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ExportSetCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $tester->execute(['set' => 'withBackendUsers', '--yaml-config' => self::fixtureFile()]);
    }

    #[Test]
    public function validateCommandReportsTasksWithProtectedTables(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['--yaml-config' => [self::fixtureFile()]]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $exitCode, $display);
        foreach (['export.tasks.pagesOfBackendUsers', 'export.tasks.backendUsers', 'import.tasks.toBackendUsers'] as $task) {
            self::assertStringContainsString('[ERROR] ' . $task . ': The configuration of the task refers to the table "be_users", which is protected', $display);
        }
        self::assertStringNotContainsString('[ERROR] export.tasks.pages:', $display);
    }
}
