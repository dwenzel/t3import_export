<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Factory;

use Acme\TestComponents\PrefixPreProcessor;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentIdentifierRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\ImportExportCore\Processor\SetValuesPreProcessor;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceQueue;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetQueue;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Extbase\Domain\Model\Category;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * With the extension setting `allowClassNames` off, tasks reference
 * components only by identifier or registered short name (#230).
 */
class ClassNamesNotAllowedTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
        __DIR__ . '/../Fixtures/Extensions/test_components',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            't3import_export' => [
                'allowClassNames' => '0',
            ],
        ],
    ];

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function classNamesDataProvider(): iterable
    {
        yield 'pre-processor of the core' => ['preProcessors', SetValuesPreProcessor::class];
        yield 'pre-processor of the extension' => ['preProcessors', LookUpDB::class];
        yield 'pre-processor of another extension' => ['preProcessors', PrefixPreProcessor::class];
        yield 'finisher of the extension' => ['finishers', ClearCache::class];
    }

    /**
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('classNamesDataProvider')]
    public function classNamesAreRejected(string $key, string $className): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(ComponentRegistry::CLASS_NAMES_NOT_ALLOWED_EXCEPTION_CODE);
        $this->expectExceptionMessage('(class names are not allowed)');

        $this->get(TransferTaskFactory::class)->create('className', [
            'source' => ['class' => 'source.database@1', 'config' => ['table' => 'pages']],
            'target' => ['class' => 'target.database@1', 'config' => ['table' => 'pages']],
            $key => [10 => ['class' => $className, 'config' => []]],
        ]);
    }

    #[Test]
    public function identifiersOfCoreExtensionAndOtherExtensionsAreAccepted(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('identifiers', [
            'source' => ['class' => 'source.database@1', 'config' => ['table' => 'pages']],
            'preProcessors' => [
                10 => ['class' => 'processor.set-values@1', 'config' => ['values' => ['pid' => 1]]],
                20 => ['class' => 'processor.acme.prefix@1', 'config' => ['field' => 'title', 'prefix' => 'News: ']],
            ],
            'target' => ['class' => 'target.extbase-repository@1', 'config' => ['targetClass' => Category::class]],
            'finishers' => [10 => ['class' => 'finisher.clear-cache@1', 'config' => []]],
        ]);

        self::assertCount(2, $task->getPreProcessors());
        self::assertInstanceOf(DataTargetRepository::class, $task->getTarget());
        self::assertCount(1, $task->getFinishers());
    }

    /**
     * The adapters of the extension have no identifier; they are referenced
     * by their short names. Without `class`, the default classes are used.
     * Class names in options, e.g. `targetClass`, are not affected.
     */
    #[Test]
    public function adaptersAreAcceptedByShortNameAndDefaultsAreUsed(): void
    {
        $factory = $this->get(TransferTaskFactory::class);

        $database = $factory->create('database', [
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'target' => ['class' => 'DataTargetDB', 'config' => ['table' => 'pages']],
        ]);
        $queue = $factory->create('queue', [
            'source' => ['class' => 'DataSourceQueue', 'config' => ['identifier' => 'import.pages']],
            'target' => ['class' => 'DataTargetQueue', 'config' => ['identifier' => 'import.pages']],
        ]);
        $defaults = $factory->create('defaults', [
            'source' => ['config' => ['table' => 'pages']],
            'target' => ['config' => ['targetClass' => Category::class]],
        ]);

        self::assertInstanceOf(DataSourceDB::class, $database->getSource());
        self::assertInstanceOf(DataTargetDB::class, $database->getTarget());
        self::assertInstanceOf(DataSourceQueue::class, $queue->getSource());
        self::assertInstanceOf(DataTargetQueue::class, $queue->getTarget());
        self::assertInstanceOf(DataSourceDB::class, $defaults->getSource());
        self::assertInstanceOf(DataTargetRepository::class, $defaults->getTarget());
    }

    #[Test]
    public function adaptersAreRejectedByClassName(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(ComponentRegistry::CLASS_NAMES_NOT_ALLOWED_EXCEPTION_CODE);
        $this->expectExceptionMessage('Available short names: DataTargetDB, DataTargetQueue.');

        $this->get(TransferTaskFactory::class)->create('adapterClassName', [
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'pages']],
        ]);
    }

    /**
     * The registry created by the factory is one instance under its service
     * ID and both aliases.
     */
    #[Test]
    public function registryAndItsAliasesAreTheSameInstance(): void
    {
        $container = $this->getContainer();
        $registry = $container->get(ComponentRegistry::class);

        self::assertSame($registry, $container->get(ComponentRegistryInterface::class));
        self::assertSame($registry, $container->get(ComponentIdentifierRegistryInterface::class));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(ComponentRegistry::CLASS_NAMES_NOT_ALLOWED_EXCEPTION_CODE);
        $container->get(ComponentIdentifierRegistryInterface::class)
            ->resolve(DataTargetInterface::class, DataTargetDB::class);
    }
}
