<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Factory;

use CPSIT\ImportExportCore\Component\ComponentInterface;
use CPSIT\ImportExportCore\Dbal\DataSourceDBAL;
use CPSIT\ImportExportCore\Dbal\LookupPreProcessor;
use CPSIT\ImportExportCore\DependencyInjection\CoreServices;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentIdentifierRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Persistence\DataSourceQueue as CoreDataSourceQueue;
use CPSIT\ImportExportCore\Persistence\DataTargetQueue as CoreDataTargetQueue;
use CPSIT\ImportExportCore\Processor\NotEmptyFilter;
use CPSIT\ImportExportCore\Processor\SetValuesPreProcessor;
use CPSIT\ImportExportCore\Processor\ValueRulesPreProcessor;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Component\Finisher\MoveFile;
use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\Initializer\TruncateTables;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference;
use CPSIT\T3importExport\Component\PostProcessor\RecreateSlug;
use CPSIT\T3importExport\Component\PostProcessor\SetHiddenProperties;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PostProcessor\TranslateObject;
use CPSIT\T3importExport\Component\PreProcessor\GenerateFileResource;
use CPSIT\T3importExport\Component\PreProcessor\GenerateUploadFile;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML;
use CPSIT\T3importExport\Component\PreProcessor\XMLMapper;
use CPSIT\T3importExport\Persistence\DataSourceCSV;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDummy;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataSourceQueue;
use CPSIT\T3importExport\Persistence\DataSourceXML;
use CPSIT\T3importExport\Persistence\DataTargetCSV;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetDummy;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Persistence\DataTargetQueue;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use CPSIT\T3importExport\Service\TransferService;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\CollectingDataTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Components are registered by their identifiers (`#[AsComponent]`) when
 * the container of TYPO3 is built (#229). Tasks can reference them by
 * identifier or by class name.
 */
class ComponentIdentifierTest extends FunctionalTestCase
{
    /**
     * The identifiers of the components of the extension
     */
    private const array IDENTIFIERS = [
        'initializer.delete-from-table@1' => DeleteFromTable::class,
        'initializer.insert-multiple@1' => InsertMultiple::class,
        'initializer.truncate-tables@1' => TruncateTables::class,
        'initializer.update-table@1' => UpdateTable::class,
        'processor.file-resource@1' => GenerateFileResource::class,
        'processor.upload-file@1' => GenerateUploadFile::class,
        'processor.lookup-db@1' => LookUpDB::class,
        'converter.domain-object@1' => ArrayToDomainObject::class,
        'converter.xml-stream@1' => ArrayToXMLStream::class,
        'post-processor.file-reference@1' => GenerateFileReference::class,
        'post-processor.recreate-slug@1' => RecreateSlug::class,
        'post-processor.set-hidden-properties@1' => SetHiddenProperties::class,
        'post-processor.l10n-parent@1' => SetL10nParent::class,
        'post-processor.translate-object@1' => TranslateObject::class,
        'finisher.clear-cache@1' => ClearCache::class,
        'finisher.download-file@1' => DownloadFileStream::class,
        'finisher.move-file@1' => MoveFile::class,
        'finisher.write-file@1' => WriteFile::class,
        'source.extbase-repository@1' => DataSourceDynamicRepository::class,
        'target.extbase-repository@1' => DataTargetRepository::class,
        'target.file-stream@1' => DataTargetFileStream::class,
        'target.xml-stream@1' => DataTargetXMLStream::class,
    ];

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
        CollectingDataTarget::$records = [];
    }

    /**
     * @return array<string, string> identifier => class of all roles, without short names
     */
    private function registeredIdentifiers(): array
    {
        $registry = $this->get(ComponentRegistry::class);
        $identifiers = [];
        foreach (ComponentRole::cases() as $role) {
            foreach ($registry->getRegistered($role->interface()) as $name => $className) {
                if (str_contains((string)$name, '@')) {
                    $identifiers[(string)$name] = $className;
                }
            }
        }

        return $identifiers;
    }

    #[Test]
    public function componentsOfTheExtensionAreRegisteredByTheirIdentifiers(): void
    {
        $extension = array_filter(
            $this->registeredIdentifiers(),
            static fn(string $className): bool => str_starts_with($className, 'CPSIT\\T3importExport\\')
        );
        ksort($extension);
        $expected = self::IDENTIFIERS;
        ksort($expected);

        self::assertSame($expected, $extension);
    }

    #[Test]
    public function componentsOfTheCoreKeepTheirIdentifiers(): void
    {
        $registered = $this->registeredIdentifiers();

        self::assertSame(DataSourceDBAL::class, $registered['source.database@1'] ?? null);
        self::assertSame(SetValuesPreProcessor::class, $registered['processor.set-values@1'] ?? null);
        self::assertSame(ValueRulesPreProcessor::class, $registered['processor.value-rules@1'] ?? null);
        self::assertSame(CoreDataSourceQueue::class, $registered['source.queue@1'] ?? null);
        self::assertSame(CoreDataTargetQueue::class, $registered['target.queue@1'] ?? null);
        self::assertSame(LookupPreProcessor::class, $registered['processor.lookup@1'] ?? null);
        self::assertSame(NotEmptyFilter::class, $registered['filter.not-empty@1'] ?? null);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function componentsWithoutIdentifierDataProvider(): iterable
    {
        foreach ([
            DataSourceDB::class,
            DataTargetDB::class,
            DataSourceQueue::class,
            DataTargetQueue::class,
            DataSourceCSV::class,
            DataSourceXML::class,
            DataTargetCSV::class,
            DataSourceDummy::class,
            DataTargetDummy::class,
            ValidateXML::class,
            XMLMapper::class,
            \CPSIT\T3importExport\Component\Finisher\ValidateXML::class,
        ] as $className) {
            yield $className => [$className];
        }
    }

    /**
     * Adapters on the core and deprecated classes have no identifier.
     *
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('componentsWithoutIdentifierDataProvider')]
    public function adaptersAndDeprecatedClassesHaveNoIdentifier(string $className): void
    {
        self::assertNotContains($className, $this->registeredIdentifiers());
    }

    /**
     * A task with components referenced by identifier and by class name, of
     * the core and of the extension, run with the services of TYPO3
     */
    #[Test]
    public function taskReferencesComponentsByIdentifierAndByClassName(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/dataSourceDBPages.csv');
        $task = $this->get(TransferTaskFactory::class)->create('identifiersAndClassNames', [
            'source' => [
                'class' => 'source.database@1',
                'config' => ['table' => 'pages', 'fields' => ['uid', 'title'], 'orderBy' => ['uid' => 'ASC']],
            ],
            'preProcessors' => [
                10 => [
                    'class' => 'processor.set-values@1',
                    'config' => ['values' => ['origin' => 'identifier']],
                ],
                20 => [
                    'class' => ValueRulesPreProcessor::class,
                    'config' => ['rules' => [['rule' => 'rename', 'field' => 'header', 'from' => 'title']]],
                ],
                30 => [
                    'component' => 'processor.value-rules@1',
                    'config' => ['rules' => [['rule' => 'remove', 'fields' => ['uid']]]],
                ],
            ],
            'target' => ['class' => CollectingDataTarget::class],
            'finishers' => [
                10 => ['class' => 'finisher.clear-cache@1', 'config' => []],
                20 => ['class' => ClearCache::class, 'config' => []],
            ],
        ]);

        $this->get(TransferService::class)->run([$task]);

        self::assertSame(
            [
                ['header' => 'Root', 'origin' => 'identifier'],
                ['header' => 'Subpage 1', 'origin' => 'identifier'],
                ['header' => 'Subpage 2', 'origin' => 'identifier'],
            ],
            array_map(static function (array|object $record): array {
                self::assertIsArray($record);
                ksort($record);

                return $record;
            }, \array_slice(CollectingDataTarget::$records, 0, 3))
        );
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function coreComponentsDataProvider(): iterable
    {
        foreach (CoreServices::COMPONENTS as $className) {
            yield $className => [$className];
        }
    }

    /**
     * Components of the core are public and not shared services: the
     * container and makeInstance() return a new instance each time.
     *
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('coreComponentsDataProvider')]
    public function componentsOfTheCoreArePublicAndNotShared(string $className): void
    {
        $container = $this->getContainer();

        self::assertTrue($container->has($className));
        $first = $container->get($className);
        self::assertInstanceOf($className, $first);
        self::assertNotSame($first, $container->get($className));
        self::assertNotSame(GeneralUtility::makeInstance($className), GeneralUtility::makeInstance($className));
    }

    /**
     * The queue classes of the core need the queue repository; before, their
     * definitions were private and makeInstance() created them without it.
     */
    #[Test]
    public function queueClassesOfTheCoreCanBeConfiguredByClassName(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('coreQueue', [
            'source' => ['class' => CoreDataSourceQueue::class, 'config' => ['identifier' => 'import.core']],
            'target' => ['class' => CoreDataTargetQueue::class, 'config' => ['identifier' => 'import.copy']],
        ]);

        self::assertInstanceOf(CoreDataSourceQueue::class, $task->getSource());
        self::assertInstanceOf(CoreDataTargetQueue::class, $task->getTarget());
    }

    /**
     * The concrete classes in Classes/ that implement ComponentInterface of
     * the core (the interfaces of all roles and the legacy interfaces extend
     * it)
     *
     * @return iterable<string, array{class-string}>
     */
    public static function componentsOfTheExtensionDataProvider(): iterable
    {
        $directory = realpath(__DIR__ . '/../../../Classes');
        self::assertIsString($directory);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        $classNames = [];
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $className = 'CPSIT\\T3importExport\\' . str_replace('/', '\\', $relative);
            if (!class_exists($className)) {
                continue;
            }
            $class = new \ReflectionClass($className);
            if ($class->isAbstract() || !$class->implementsInterface(ComponentInterface::class)) {
                continue;
            }
            $classNames[] = $className;
        }
        sort($classNames);
        self::assertNotEmpty($classNames);
        foreach ($classNames as $className) {
            yield $className => [$className];
        }
    }

    /**
     * Typo3Instantiator creates components with makeInstance(); private
     * services would be created without their dependencies (#231)
     *
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('componentsOfTheExtensionDataProvider')]
    public function componentsOfTheExtensionArePublicServices(string $className): void
    {
        self::assertTrue($this->getContainer()->has($className), $className . ' is not a public service');
    }

    /**
     * Components of the extension are not shared: the clone of
     * Typo3Instantiator is shallow (#230)
     *
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('componentsOfTheExtensionDataProvider')]
    public function componentsOfTheExtensionAreNotShared(string $className): void
    {
        $container = $this->getContainer();

        self::assertNotSame($container->get($className), $container->get($className), $className . ' is shared');
    }

    /**
     * Consumers can list the registered identifiers through the public
     * registry services.
     */
    #[Test]
    public function registryIsAPublicService(): void
    {
        $container = $this->getContainer();
        $registry = $container->get(ComponentRegistry::class);

        self::assertSame($registry, $container->get(ComponentRegistryInterface::class));
        self::assertSame($registry, $container->get(ComponentIdentifierRegistryInterface::class));
        self::assertSame(
            'finisher.clear-cache@1',
            $container->get(ComponentIdentifierRegistryInterface::class)
                ->identifierOf(ComponentRole::Finisher->interface(), ClearCache::class)
        );
    }

    #[Test]
    public function unknownIdentifierListsTheIdentifiersOfTheRole(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1794230045);
        $this->expectExceptionMessageMatches('/finisher\.clear-cache@1/');

        $this->get(TransferTaskFactory::class)->create('unknown', [
            'source' => ['class' => 'source.null@1'],
            'target' => ['class' => 'target.null@1'],
            'finishers' => [10 => ['class' => 'finisher.unknown@1']],
        ]);
    }
}
