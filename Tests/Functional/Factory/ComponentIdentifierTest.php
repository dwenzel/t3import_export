<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Factory;

use CPSIT\ImportExportCore\Dbal\DataSourceDBAL;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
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
        self::assertSame(
            \CPSIT\ImportExportCore\Persistence\DataSourceQueue::class,
            $registered['source.queue@1'] ?? null
        );
        self::assertSame(
            \CPSIT\ImportExportCore\Persistence\DataTargetQueue::class,
            $registered['target.queue@1'] ?? null
        );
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
     * Components of the core are not shared: two tasks with the same
     * identifier get their own instances and configurations.
     */
    #[Test]
    public function tasksGetTheirOwnInstancesOfAComponent(): void
    {
        $factory = $this->get(TransferTaskFactory::class);
        $first = $factory->create('first', [
            'source' => ['class' => 'source.null@1'],
            'preProcessors' => [10 => ['class' => 'processor.set-values@1', 'config' => ['values' => ['a' => 1]]]],
            'target' => ['class' => 'target.null@1'],
        ]);
        $second = $factory->create('second', [
            'source' => ['class' => 'source.null@1'],
            'preProcessors' => [10 => ['class' => SetValuesPreProcessor::class, 'config' => ['values' => ['b' => 2]]]],
            'target' => ['class' => 'target.null@1'],
        ]);

        $firstProcessor = array_values($first->getPreProcessors())[0];
        $secondProcessor = array_values($second->getPreProcessors())[0];
        self::assertNotSame($firstProcessor, $secondProcessor);
        self::assertSame(['a' => 1], $firstProcessor->process([]));
        self::assertSame(['b' => 2], $secondProcessor->process([]));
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
