<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Factory;

use Acme\TestComponents\PrefixPreProcessor;
use Acme\TestComponents\SuffixPreProcessor;
use Acme\TestComponentsDuplicate\OtherPrefixPreProcessor;
use CPSIT\ImportExportCore\DependencyInjection\ComponentPass;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceQueue;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetQueue;
use CPSIT\T3importExport\Service\TransferService;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\ArrayDataSource;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\CollectingDataTarget;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder as SymfonyContainerBuilder;
use TYPO3\CMS\Core\DependencyInjection\ContainerBuilder;
use TYPO3\CMS\Core\DependencyInjection\ServiceProviderRegistry;
use TYPO3\CMS\Core\Package\Package;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Other extensions register their components with `#[AsComponent]` or with
 * the tag `import_export.component` in their own Services.yaml (#230). The
 * test extension `test_components` does both.
 */
class ComponentsOfOtherExtensionsTest extends FunctionalTestCase
{
    private const string DUPLICATE_EXTENSION = __DIR__ . '/../Fixtures/Extensions/test_components_duplicate/';

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
        __DIR__ . '/../Fixtures/Extensions/test_components',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        CollectingDataTarget::$records = [];
    }

    #[Test]
    public function componentsOfOtherExtensionsAreRegisteredByAttributeAndByTag(): void
    {
        $registered = $this->get(ComponentRegistry::class)
            ->getRegistered(ComponentRole::PreProcessor->interface());

        self::assertSame(PrefixPreProcessor::class, $registered['processor.acme.prefix@1'] ?? null);
        self::assertSame(SuffixPreProcessor::class, $registered['processor.acme.suffix@1'] ?? null);
    }

    #[Test]
    public function taskReferencesComponentsOfOtherExtensionsByIdentifier(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('otherExtension', [
            'source' => [
                'class' => ArrayDataSource::class,
                'config' => ['records' => [['title' => 'Page']]],
            ],
            'preProcessors' => [
                10 => [
                    'class' => 'processor.acme.prefix@1',
                    'config' => ['field' => 'title', 'prefix' => 'News: '],
                ],
                20 => [
                    'component' => 'processor.acme.suffix@1',
                    'config' => ['field' => 'title', 'suffix' => ' (1)'],
                ],
            ],
            'target' => ['class' => CollectingDataTarget::class],
        ]);

        $this->get(TransferService::class)->run([$task]);

        self::assertSame([['title' => 'News: Page (1)']], CollectingDataTarget::$records);
    }

    /**
     * Short names keep the adapters of the extension usable when class names
     * are not allowed (see ClassNamesNotAllowedTest).
     */
    #[Test]
    public function adaptersOfTheExtensionHaveShortNames(): void
    {
        $registry = $this->get(ComponentRegistry::class);

        self::assertSame(DataSourceDB::class, $registry->resolve(DataSourceInterface::class, 'DataSourceDB'));
        self::assertSame(DataSourceQueue::class, $registry->resolve(DataSourceInterface::class, 'DataSourceQueue'));
        self::assertSame(DataTargetDB::class, $registry->resolve(DataTargetInterface::class, 'DataTargetDB'));
        self::assertSame(DataTargetQueue::class, $registry->resolve(DataTargetInterface::class, 'DataTargetQueue'));
    }

    /**
     * Building the container of TYPO3 fails if a second extension registers
     * the same identifier without `replace`; the message names both classes.
     */
    #[Test]
    public function duplicateIdentifierFailsWhenTheContainerIsBuilt(): void
    {
        $packageManager = $this->get(PackageManager::class);
        $packages = $packageManager->getActivePackages();
        $packages['test_components_duplicate'] = new Package(
            $packageManager,
            'test_components_duplicate',
            (string)realpath(self::DUPLICATE_EXTENSION) . '/'
        );
        $packageManagerWithDuplicate = self::createStub(PackageManager::class);
        $packageManagerWithDuplicate->method('getActivePackages')->willReturn($packages);
        $packageManagerWithDuplicate->method('isPackageActive')
            ->willReturnCallback(static fn(string $key): bool => isset($packages[$key]));
        $packageManagerWithDuplicate->method('getPackage')
            ->willReturnCallback(static fn(string $key): Package => $packages[$key]);

        $builder = new class ([]) extends ContainerBuilder {
            public function build(PackageManager $packageManager): SymfonyContainerBuilder
            {
                return $this->buildContainer($packageManager, new ServiceProviderRegistry($packageManager));
            }
        };

        try {
            $builder->build($packageManagerWithDuplicate);
            self::fail('The container was built with a duplicate identifier.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(ComponentPass::DUPLICATE_IDENTIFIER_EXCEPTION_CODE, $exception->getCode());
            self::assertStringContainsString('"processor.acme.prefix@1"', $exception->getMessage());
            self::assertStringContainsString(PrefixPreProcessor::class, $exception->getMessage());
            self::assertStringContainsString(OtherPrefixPreProcessor::class, $exception->getMessage());
        }
    }
}
