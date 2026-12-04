<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Command;

use CPSIT\ImportExportCore\Configuration\ConfigurationHandler;
use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
use CPSIT\ImportExportCore\DependencyInjection\ContainerFactory;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Pipeline\FinisherInterface;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use CPSIT\ImportExportCore\Service\YamlConfigurationParser;
use CPSIT\T3importExport\Command\ValidateConfigurationCommand;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Tests\Unit\Schema\ComponentSchemaTest;
use CPSIT\T3importExport\Validation\Configuration\TaskConfigurationCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ValidateConfigurationCommand::class)]
class ValidateConfigurationCommandTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/Configuration/';

    private ConfigurationHandler $configurationHandler;
    private YamlConfigurationLoader $loader;
    private ComponentSchemaRegistry $schemas;
    private TaskConfigurationCheck $check;

    protected function setUp(): void
    {
        $registry = ContainerFactory::create()->get(ComponentRegistryInterface::class);
        self::assertInstanceOf(ComponentRegistry::class, $registry);
        $registry->register(FinisherInterface::class, 'finisher.clear-cache@1', ClearCache::class);
        $this->configurationHandler = new ConfigurationHandler();
        $this->loader = new YamlConfigurationLoader(new YamlConfigurationParser());
        $this->schemas = new ComponentSchemaRegistry();
        $this->schemas->addDirectory(ComponentSchemaTest::SCHEMA_DIRECTORY);
        $this->check = new TaskConfigurationCheck($registry);
    }

    private function createTester(?ValidateConfigurationCommand $command = null): CommandTester
    {
        return new CommandTester($command ?? new ValidateConfigurationCommand($this->configurationHandler, $this->loader, $this->schemas, $this->check));
    }

    /**
     * The output without line breaks of the boxes
     */
    private static function display(CommandTester $tester): string
    {
        return (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    #[Test]
    public function validConfigurationOfTheLoadedFilesSucceeds(): void
    {
        $this->configurationHandler->addConfiguration($this->loader, self::FIXTURES . 'validate-valid.yaml');
        $tester = $this->createTester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = self::display($tester);
        self::assertStringContainsString(
            '[NOTICE] import.tasks.news.finishers.10 (CPSIT\\T3importExport\\Component\\Finisher\\ClearCache, finisher.clear-cache@1): Referenced by class name; the identifier is "finisher.clear-cache@1".',
            $display
        );
        self::assertStringContainsString('Checked 4 components in 1 task: 0 errors, 0 components not checked, 1 notice.', $display);
        self::assertStringNotContainsString('[OK] import', $display);
    }

    #[Test]
    public function verboseOutputListsValidComponents(): void
    {
        $this->configurationHandler->addConfiguration($this->loader, self::FIXTURES . 'validate-valid.yaml');
        $tester = $this->createTester();

        $tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

        self::assertStringContainsString('[OK] import.tasks.news.preProcessors.10 (processor.set-values@1)', self::display($tester));
    }

    #[Test]
    public function errorsFailTheCommand(): void
    {
        $this->configurationHandler->addConfiguration($this->loader, self::FIXTURES . 'validate-valid.yaml');
        $tester = $this->createTester();

        self::assertSame(Command::FAILURE, $tester->execute(['--yaml-config' => [self::FIXTURES . 'validate-invalid.yaml']]));
        $display = self::display($tester);
        self::assertStringContainsString('[ERROR] import.tasks.news.preProcessors.10 (processor.set-values@1): config: Unknown option: "valuez"', $display);
        self::assertStringContainsString(
            '[NOT CHECKED] export.tasks.feed.target (CPSIT\\T3importExport\\Persistence\\DataTargetDB): The class "CPSIT\\T3importExport\\Persistence\\DataTargetDB" has no identifier.',
            $display
        );
        self::assertStringContainsString('Checked 6 components in 2 tasks: 1 error, 1 component not checked, 1 notice.', $display);
        // the loaded configuration is not changed
        self::assertArrayNotHasKey('export', $this->configurationHandler->getTasks());
    }

    #[Test]
    public function onlyTheGivenTasksAreChecked(): void
    {
        $tester = $this->createTester();

        $exitCode = $tester->execute([
            '--yaml-config' => [self::FIXTURES . 'validate-valid.yaml', self::FIXTURES . 'validate-invalid.yaml'],
            '--task' => ['feed'],
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = self::display($tester);
        self::assertStringNotContainsString('import.tasks.news', $display);
        self::assertStringContainsString('Checked 2 components in 1 task: 0 errors, 1 component not checked, 0 notices.', $display);
    }

    #[Test]
    public function nothingCheckedIfNoTasksAreFound(): void
    {
        $tester = $this->createTester();

        self::assertSame(ValidateConfigurationCommand::EXIT_NOT_CHECKED, $tester->execute([]));
        self::assertStringContainsString('No tasks found.', self::display($tester));

        self::assertSame(
            ValidateConfigurationCommand::EXIT_NOT_CHECKED,
            $tester->execute(['--yaml-config' => [self::FIXTURES . 'validate-valid.yaml'], '--task' => ['other', 'typo']])
        );
        self::assertStringContainsString('No tasks with these identifiers found: other, typo', self::display($tester));
    }

    #[Test]
    public function unknownTaskIdentifierIsAnError(): void
    {
        $tester = $this->createTester();

        $exitCode = $tester->execute([
            '--yaml-config' => [self::FIXTURES . 'validate-valid.yaml'],
            '--task' => ['news', 'nwes'],
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        $display = self::display($tester);
        self::assertStringContainsString('[ERROR] --task nwes: There is no import or export task with this identifier.', $display);
        self::assertStringContainsString('Checked 4 components in 1 task: 1 error, 0 components not checked, 1 notice.', $display);
    }

    #[Test]
    public function fileThatCannotBeLoadedIsReported(): void
    {
        $tester = $this->createTester();

        self::assertSame(
            ValidateConfigurationCommand::EXIT_NOT_CHECKED,
            $tester->execute(['--yaml-config' => [self::FIXTURES . 'missing.yaml']])
        );
        self::assertStringContainsString('missing.yaml" cannot be loaded', self::display($tester));
    }

    #[Test]
    public function withoutOpisJsonSchemaNothingIsChecked(): void
    {
        $command = new class ($this->configurationHandler, $this->loader, $this->schemas, $this->check) extends ValidateConfigurationCommand {
            protected function isValidatorAvailable(): bool
            {
                return false;
            }
        };
        $tester = $this->createTester($command);

        self::assertSame(ValidateConfigurationCommand::EXIT_NOT_CHECKED, $tester->execute([]));
        self::assertStringContainsString(
            'The check requires the package opis/json-schema: composer require opis/json-schema',
            self::display($tester)
        );
    }
}
