<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Configuration;

use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\ExampleNews;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The example configurations in Resources/Public/Examples/Yaml create tasks
 * with the container of TYPO3 and reference components by identifier where
 * one is registered (#231).
 */
class ExampleConfigurationTest extends FunctionalTestCase
{
    private const string NEWS_MODEL = 'GeorgRinger\\News\\Domain\\Model\\News';

    private const string EXAMPLES_DIRECTORY = __DIR__ . '/../../../Resources/Public/Examples/Yaml';

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function exampleTasksDataProvider(): iterable
    {
        $files = glob(self::EXAMPLES_DIRECTORY . '/*.yaml');
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $configuration = Yaml::parseFile($file);
            self::assertIsArray($configuration);
            foreach (['import', 'export'] as $mode) {
                foreach ($configuration[$mode]['tasks'] ?? [] as $identifier => $task) {
                    yield basename($file) . ' ' . $mode . '.' . $identifier => [basename($file), (string)$identifier, $task];
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('exampleTasksDataProvider')]
    public function exampleTaskCanBeCreated(string $file, string $identifier, array $configuration): void
    {
        // the examples import news of georgringer/news, which is not installed
        if (!class_exists(self::NEWS_MODEL)) {
            class_alias(ExampleNews::class, self::NEWS_MODEL);
        }
        $task = $this->get(TransferTaskFactory::class)->create($identifier, $configuration);

        self::assertSame($identifier, $task->getIdentifier());
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('exampleTasksDataProvider')]
    public function exampleTaskUsesIdentifiersWherePossible(string $file, string $identifier, array $configuration): void
    {
        $registry = $this->get(ComponentRegistry::class);
        $count = 0;
        foreach (ComponentRole::cases() as $role) {
            $components = $configuration[$role->taskKey()] ?? [];
            if (!$role->isList()) {
                $components = [$components];
            }
            foreach ($components as $component) {
                $className = $component['component'] ?? $component['class'] ?? null;
                if (!is_string($className)) {
                    continue;
                }
                $count++;
                if (str_contains($className, '@')) {
                    continue;
                }
                self::assertNull(
                    $registry->identifierOf($role->interface(), $className),
                    sprintf('%s, task %s: use the identifier instead of the class %s', $file, $identifier, $className)
                );
            }
        }
        self::assertGreaterThan(0, $count);
    }
}
