<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Command;

use CPSIT\ImportExportCore\Configuration\ConfigurationHandlerInterface;
use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\ImportExportCore\Exception\ParseException;
use CPSIT\T3importExport\Command\ImportSetCommand;
use CPSIT\T3importExport\Command\Option\YamlConfigFileOption;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Domain\Model\Dto\TaskDemand;
use CPSIT\T3importExport\Domain\Model\TransferSet;
use CPSIT\T3importExport\Resource\YamlConfigFileGuard;
use CPSIT\T3importExport\Service\DataTransferProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2022 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/
class ImportSetCommandTest extends TestCase
{
    protected const SET_IDENTIFIER = 'bar';
    protected const VALID_SET_CONFIGURATION = [
        'foo',
    ];
    protected const VALID_SETTINGS = [
        'settings' => [
            ImportSetCommand::SETTINGS_KEY => [
                'sets' => [
                    self::SET_IDENTIFIER => self::VALID_SET_CONFIGURATION,
                ],
            ],
        ],
    ];

    protected ImportSetCommand $subject;
    protected ConfigurationHandlerInterface|MockObject $configurationHandler;
    protected TaskDemand|MockObject $taskDemand;
    protected TransferSetFactory|MockObject $transferSetFactory;
    protected DataTransferProcessor|MockObject $dataTransferProcessor;
    protected array $settings = [];
    protected TransferSet|MockObject $transferSet;

    protected mixed $configuredDirectories;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configuredDirectories = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] ?? null;
        $this->transferSet = $this->createMock(TransferSet::class);
        $this->transferSetFactory = $this->createMock(TransferSetFactory::class);

        $this->transferSetFactory->method('get')
            ->willReturn($this->transferSet);

        /** @var ConfigurationHandlerInterface configurationHandler */
        $this->configurationHandler = $this->createMock(ConfigurationHandlerInterface::class);
        $this->configurationHandler->method('getFullConfiguration')
            ->willReturn(self::VALID_SETTINGS);

        $this->taskDemand = $this->createMock(TaskDemand::class);
        GeneralUtility::addInstance(TaskDemand::class, $this->taskDemand);
        $this->dataTransferProcessor = $this->createMock(DataTransferProcessor::class);

        $this->subject = new ImportSetCommand(
            $this->transferSetFactory,
            $this->dataTransferProcessor,
            $this->configurationHandler
        );
    }

    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = $this->configuredDirectories;
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function testMethodProcessOfDataTransferProcessorIsNotCallWithDryRun(): void
    {
        $this->dataTransferProcessor->expects(self::never())
            ->method('process');
        $this->subject->process(self::SET_IDENTIFIER, true);
    }

    #[Test]
    public function yamlConfigOptionIsRegistered(): void
    {
        $definition = $this->subject->getDefinition();

        self::assertTrue($definition->hasOption(YamlConfigFileOption::NAME));
        self::assertTrue($definition->hasShortcut(YamlConfigFileOption::SHORTCUT));
    }

    #[Test]
    public function executeFailsIfYamlConfigurationCannotBeLoaded(): void
    {
        $directory = Environment::getVarPath() . '/tests/import-set-command-' . uniqid('', true);
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . '/invalid.yaml', 'import: [');
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [$directory];
        GeneralUtility::addInstance(
            YamlConfigurationLoader::class,
            $this->createMock(YamlConfigurationLoader::class)
        );
        $this->configurationHandler->method('addConfiguration')
            ->willThrowException(new ParseException('Error parsing YAML file'));
        $this->dataTransferProcessor->expects(self::never())->method('process');

        $output = new BufferedOutput();
        try {
            $status = $this->subject->run(
                new ArgvInput(['typo3', self::SET_IDENTIFIER, '--' . YamlConfigFileOption::NAME . '=' . $directory . '/invalid.yaml']),
                $output
            );
        } finally {
            GeneralUtility::rmdir($directory, true);
        }

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Error loading YAML configuration', $output->fetch());
    }

    #[Test]
    public function executeLoadsYamlConfigurationFromConfiguredDirectory(): void
    {
        $directory = Environment::getVarPath() . '/tests/import-set-command-' . uniqid('', true);
        GeneralUtility::mkdir_deep($directory . '/sets');
        file_put_contents($directory . '/sets/import.yaml', 'import: {}');
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [$directory];
        $loader = $this->createMock(YamlConfigurationLoader::class);
        GeneralUtility::addInstance(YamlConfigurationLoader::class, $loader);
        $this->configurationHandler->expects(self::once())->method('addConfiguration')
            ->with($loader, realpath($directory . '/sets/import.yaml'));

        try {
            $status = $this->subject->run(
                new ArgvInput(['typo3', self::SET_IDENTIFIER, '--' . YamlConfigFileOption::NAME . '=' . $directory . '/sets/import.yaml']),
                new BufferedOutput()
            );
        } finally {
            GeneralUtility::rmdir($directory, true);
        }

        self::assertSame(Command::SUCCESS, $status);
    }

    #[Test]
    public function executeRefusesYamlConfigurationIfNotRunFromConsole(): void
    {
        $this->configurationHandler->expects(self::never())->method('addConfiguration');
        $this->dataTransferProcessor->expects(self::never())->method('process');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_NOT_RUN_FROM_CONSOLE);

        // the scheduler runs commands with an ArrayInput
        (new CommandTester($this->subject))->execute([
            'set' => self::SET_IDENTIFIER,
            '--' . YamlConfigFileOption::NAME => 'import.yaml',
        ]);
    }

    #[Test]
    public function executeRefusesYamlConfigurationOutsideConfiguredDirectories(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [Environment::getVarPath() . '/tests'];
        $this->configurationHandler->expects(self::never())->method('addConfiguration');
        $this->dataTransferProcessor->expects(self::never())->method('process');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject->run(
            new ArgvInput(['typo3', self::SET_IDENTIFIER, '--' . YamlConfigFileOption::NAME . '=' . __FILE__]),
            new BufferedOutput()
        );
    }

    #[Test]
    public function executeRefusesYamlConfigurationWithStreamWrapper(): void
    {
        $this->configurationHandler->expects(self::never())->method('addConfiguration');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_PATH_NOT_ALLOWED);

        $this->subject->run(
            new ArgvInput(['typo3', self::SET_IDENTIFIER, '--' . YamlConfigFileOption::NAME . '=ftp://example.org/import.yaml']),
            new BufferedOutput()
        );
    }
}
