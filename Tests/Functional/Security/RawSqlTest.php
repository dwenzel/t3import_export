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

use CPSIT\T3importExport\Command\ExportTaskCommand;
use CPSIT\T3importExport\Command\ValidateConfigurationCommand;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Command\ArgvCommandTester;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * SQL in task configuration needs the opt-in `allowRawSql`, see
 * `TableAccessCheck::assertRawSqlAllowed()`
 */
final class RawSqlTest extends FunctionalTestCase
{
    private const string FIXTURE_DIRECTORY = 'Tests/Functional/Fixtures/RawSql';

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
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        parent::tearDown();
    }

    private static function fixtureFile(): string
    {
        return \dirname(__DIR__, 3) . '/' . self::FIXTURE_DIRECTORY . '/tasks.yaml';
    }

    /**
     * @return array{int, string} exit code and output (white space collapsed)
     */
    private function exportTask(string $task): array
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ExportTaskCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);
        $exitCode = $tester->execute(['task' => $task, '--yaml-config' => self::fixtureFile()]);

        return [$exitCode, (string)preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    #[Test]
    public function taskWithSqlIsRefusedWithoutOptIn(): void
    {
        [$exitCode, $display] = $this->exportTask('rawWhere');

        self::assertSame(Command::FAILURE, $exitCode, $display);
        self::assertStringContainsString('sets the option(s) "where", which pass SQL to the database', $display);
        self::assertStringContainsString((string)TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED, $display);
    }

    #[Test]
    public function taskWithSqlRunsWithOptIn(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        [$exitCode, $display] = $this->exportTask('rawWhere');

        self::assertSame(Command::SUCCESS, $exitCode, $display);
    }

    #[Test]
    public function stackedStatementIsRefusedWithOptIn(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;

        [$exitCode, $display] = $this->exportTask('stackedStatement');

        self::assertSame(Command::FAILURE, $exitCode, $display);
        self::assertStringContainsString('contains ";"', $display);
        self::assertStringContainsString((string)TableAccessCheck::ERROR_RAW_SQL_REFUSED, $display);
    }

    #[Test]
    public function taskWithStructuredOptionsRunsWithoutOptIn(): void
    {
        [$exitCode, $display] = $this->exportTask('structured');

        self::assertSame(Command::SUCCESS, $exitCode, $display);
    }

    #[Test]
    public function validateCommandReportsSqlWithoutOptIn(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['--yaml-config' => [self::fixtureFile()]]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $exitCode, $display);
        self::assertStringContainsString('export.tasks.rawWhere', $display);
        self::assertStringContainsString('which pass SQL to the database', $display);
    }
}
