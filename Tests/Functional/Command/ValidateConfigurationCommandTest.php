<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Command;

use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Schema\ComponentConfigurationValidatorInterface;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use CPSIT\ImportExportCore\Schema\JsonSchemaConfigurationValidator;
use CPSIT\T3importExport\Command\ValidateConfigurationCommand;
use CPSIT\T3importExport\Configuration\YamlConfigFileCheck;
use CPSIT\T3importExport\Tests\Unit\Command\ArgvCommandTester;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The command t3import-export:config:validate and the schema registry in
 * the container of TYPO3 (#232)
 */
class ValidateConfigurationCommandTest extends FunctionalTestCase
{
    private const string FIXTURE = 'Tests/Functional/Fixtures/Validate/tasks.yaml';

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * The directories of the fixtures are allowed for --yaml-config; they
     * are not loaded while the extension boots
     */
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [
            'EXT:t3import_export/Tests/Functional/Fixtures/Validate',
            'EXT:t3import_export/Resources/Public/Examples/Yaml',
        ];
    }

    /**
     * The path of a file of the extension, without ".." segments
     */
    private static function extensionFile(string $path): string
    {
        return \dirname(__DIR__, 3) . '/' . $path;
    }

    #[Test]
    public function commandChecksTheComponentsOfCoreAndExtension(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        self::assertInstanceOf(ValidateConfigurationCommand::class, $command);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['--yaml-config' => [self::extensionFile(self::FIXTURE)]]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $exitCode, $display);
        self::assertStringContainsString(
            '[ERROR] import.tasks.pages.preProcessors.20 (CPSIT\\T3importExport\\Component\\PreProcessor\\LookUpDB, processor.lookup-db@1): config.select: ',
            $display
        );
        self::assertStringContainsString('Additional object properties are not allowed: tabel', $display);
        self::assertStringContainsString('Referenced by class name; the identifier is "processor.lookup-db@1".', $display);
        self::assertStringContainsString('[NOT CHECKED] import.tasks.pages.target (CPSIT\\T3importExport\\Persistence\\DataTargetDB)', $display);
        // the identifier of LookUpDB is deprecated (#235); preProcessors.10 is
        // valid otherwise
        self::assertStringContainsString(
            '[NOTICE] import.tasks.pages.preProcessors.10 (processor.lookup-db@1): Component "processor.lookup-db@1" is deprecated, use "processor.lookup@1" instead.',
            $display
        );
        self::assertStringNotContainsString('[ERROR] import.tasks.pages.preProcessors.10', $display);
        self::assertStringContainsString('Checked 5 components in 1 task: 1 error, 1 component not checked, 2 notices.', $display);
    }

    /**
     * The example files of the extension pass the check, loaded together
     * (sets.yaml has no tasks)
     */
    #[Test]
    public function exampleFilesAreValid(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        self::assertInstanceOf(ValidateConfigurationCommand::class, $command);
        $files = glob(self::extensionFile('Resources/Public/Examples/Yaml/*.yaml')) ?: [];
        self::assertNotEmpty($files);

        $tester = new ArgvCommandTester($command);
        $exitCode = $tester->execute(['--yaml-config' => $files]);

        self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
        self::assertStringNotContainsString('[ERROR]', $tester->getDisplay());
    }

    /**
     * The scheduler task "Execute console commands" passes an ArrayInput, as
     * CommandTester does
     */
    #[Test]
    public function yamlConfigIsRefusedIfTheCommandIsNotRunOnTheCommandLine(): void
    {
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute(['--yaml-config' => [self::extensionFile(self::FIXTURE)]]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(ValidateConfigurationCommand::EXIT_NOT_CHECKED, $exitCode, $display);
        self::assertStringContainsString('(code ' . YamlConfigFileCheck::ERROR_NOT_COMMAND_LINE . ')', $display);
    }

    #[Test]
    public function yamlConfigOutsideOfTheConfiguredDirectoriesIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [
            'EXT:t3import_export/Resources/Public/Examples/Yaml',
        ];
        $command = $this->get(CommandRegistry::class)->getCommandByIdentifier(ValidateConfigurationCommand::DEFAULT_NAME);
        self::assertInstanceOf(ValidateConfigurationCommand::class, $command);
        $tester = new ArgvCommandTester($command);

        $exitCode = $tester->execute(['--yaml-config' => [self::extensionFile(self::FIXTURE)]]);

        $display = (string)preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame(ValidateConfigurationCommand::EXIT_NOT_CHECKED, $exitCode, $display);
        self::assertStringContainsString('(code ' . YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED . ')', $display);
    }

    #[Test]
    public function schemaRegistryHasTheSchemasOfCoreAndExtension(): void
    {
        $registry = $this->get(ComponentSchemaRegistry::class);

        self::assertSame('urn:cpsit:import-export:component:processor.set-values@1', $registry->schemaIdOf('processor.set-values@1'));
        self::assertSame('urn:cpsit:import-export:component:finisher.clear-cache@1', $registry->schemaIdOf('finisher.clear-cache@1'));
        self::assertTrue((new JsonSchemaConfigurationValidator($registry))->hasSchema('target.xml-stream@1'));
    }

    /**
     * The validation of the configurations at runtime is not enabled: an
     * unknown option is ignored by the component, as before.
     */
    #[Test]
    public function tasksAreNotValidatedAgainstTheSchemasWhenTheyAreCreated(): void
    {
        $container = $this->getContainer();
        self::assertFalse($container->has(ComponentConfigurationValidatorInterface::class));
        self::assertFalse($container->has(JsonSchemaConfigurationValidator::class));

        $task = $this->get(TransferTaskFactory::class)->create('news', [
            'source' => ['component' => 'source.null@1'],
            'target' => ['component' => 'target.null@1'],
            'preProcessors' => [10 => ['component' => 'processor.set-values@1', 'config' => ['values' => ['pid' => 1], 'valuez' => 1]]],
        ]);

        self::assertCount(1, $task->getPreProcessors());
    }
}
