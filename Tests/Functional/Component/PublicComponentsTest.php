<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component;

use CPSIT\ImportExportCore\Component\Converter\ConverterInterface;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Component\PostProcessor\PostProcessorInterface;
use CPSIT\ImportExportCore\Component\PreProcessor\PreProcessorInterface;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Component\Finisher\MoveFile;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\Persistence\DataTargetDummy;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The factories create the components with makeInstance(), which gets only
 * public services from the container; private services were created with
 * `new` and without their dependencies (#254).
 */
class PublicComponentsTest extends FunctionalTestCase
{
    /**
     * The interfaces that the factories of the components check
     */
    private const array COMPONENT_INTERFACES = [
        ConverterInterface::class,
        DataSourceInterface::class,
        DataTargetInterface::class,
        FinisherInterface::class,
        InitializerInterface::class,
        PostProcessorInterface::class,
        PreProcessorInterface::class,
    ];

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * The concrete classes in Classes/ that implement one of the interfaces
     * of the components
     *
     * @return iterable<string, array{class-string}>
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        // the configuration uses raw SQL (where)
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
    }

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
            $relative = substr($file->getPathname(), \strlen($directory) + 1, -4);
            $className = 'CPSIT\\T3importExport\\' . str_replace('/', '\\', $relative);
            if (!class_exists($className)) {
                continue;
            }
            $class = new \ReflectionClass($className);
            if ($class->isAbstract()) {
                continue;
            }
            foreach (self::COMPONENT_INTERFACES as $interface) {
                if ($class->implementsInterface($interface)) {
                    $classNames[] = $className;
                    break;
                }
            }
        }
        sort($classNames);
        self::assertNotEmpty($classNames);
        foreach ($classNames as $className) {
            yield $className => [$className];
        }
    }

    /**
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('componentsOfTheExtensionDataProvider')]
    public function componentsOfTheExtensionArePublicServices(string $className): void
    {
        self::assertTrue($this->getContainer()->has($className), $className . ' is not a public service');
    }

    /**
     * @param class-string $className
     */
    #[Test]
    #[DataProvider('componentsOfTheExtensionDataProvider')]
    public function componentsOfTheExtensionCanBeCreatedWithMakeInstance(string $className): void
    {
        $component = GeneralUtility::makeInstance($className);

        self::assertInstanceOf($className, $component);
        // not shared: the factories clone the components, clones of a shared
        // instance would share its message container
        self::assertNotSame($component, GeneralUtility::makeInstance($className));
    }

    #[Test]
    public function taskWithComponentsThatHaveDependenciesCanBeCreated(): void
    {
        $settings = [
            'source' => [
                'config' => [
                    'table' => 'pages',
                ],
            ],
            'converters' => [
                10 => [
                    'class' => ArrayToXMLStream::class,
                    'config' => [
                        'targetClass' => DataStream::class,
                    ],
                ],
            ],
            'target' => [
                'class' => DataTargetXMLStream::class,
            ],
            'initializers' => [
                10 => [
                    'class' => DeleteFromTable::class,
                    'config' => [
                        'table' => 'pages',
                        'where' => 'uid = 1',
                    ],
                ],
                20 => [
                    'class' => InsertMultiple::class,
                    'config' => [
                        'table' => 'pages',
                        'fields' => 'pid, title',
                        'rows' => ['0, First'],
                    ],
                ],
            ],
            'finishers' => [
                10 => [
                    'class' => ClearCache::class,
                    'config' => [
                        'all' => 1,
                    ],
                ],
            ],
        ];

        $task = GeneralUtility::makeInstance(TransferTaskFactory::class)->get($settings, 'xmlExport');

        self::assertInstanceOf(ArrayToXMLStream::class, $task->getConverters()[10]);
        self::assertInstanceOf(DataTargetXMLStream::class, $task->getTarget());
        self::assertInstanceOf(DeleteFromTable::class, $task->getInitializers()[10]);
        self::assertInstanceOf(InsertMultiple::class, $task->getInitializers()[20]);
        self::assertInstanceOf(ClearCache::class, $task->getFinishers()[10]);
    }

    #[Test]
    public function xmlConverterAndXmlStreamTargetOfTheFactoryWriteAFile(): void
    {
        $settings = [
            'source' => [
                'config' => [
                    'table' => 'pages',
                ],
            ],
            'converters' => [
                10 => [
                    'class' => ArrayToXMLStream::class,
                    'config' => [
                        'targetClass' => DataStream::class,
                    ],
                ],
            ],
            'target' => [
                'class' => DataTargetXMLStream::class,
            ],
        ];
        $task = GeneralUtility::makeInstance(TransferTaskFactory::class)->get($settings, 'xmlExport');
        $converter = $task->getConverters()[10];
        $target = $task->getTarget();
        self::assertInstanceOf(ArrayToXMLStream::class, $converter);
        self::assertInstanceOf(DataTargetXMLStream::class, $target);
        self::assertTrue($converter->isConfigurationValid(['targetClass' => DataStream::class]));

        $record = ['title' => 'First'];
        $stream = $converter->convert($record, ['targetClass' => DataStream::class]);
        self::assertInstanceOf(DataStream::class, $stream);
        $targetConfiguration = ['output' => 'file', 'rootNodeName' => 'pages'];
        $target->persist($stream, $targetConfiguration);
        $result = new TaskResult();
        $result->add($stream);
        $target->persistAll($result, $targetConfiguration);

        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $contents = (string)file_get_contents($fileInfo->getPathname());
        unlink($fileInfo->getPathname());
        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($contents), $contents);
        self::assertSame('pages', $document->documentElement?->nodeName);
        self::assertStringContainsString('First', $contents);
    }

    #[Test]
    public function initializersWriteToTheDatabase(): void
    {
        $records = [];
        $insert = GeneralUtility::makeInstance(InsertMultiple::class);
        self::assertTrue($insert->process(
            ['table' => 'pages', 'fields' => 'pid, title', 'rows' => ['0, Inserted']],
            $records
        ));
        self::assertSame(1, $this->countPages('Inserted'));

        $delete = GeneralUtility::makeInstance(DeleteFromTable::class);
        self::assertTrue($delete->process(['table' => 'pages', 'where' => 'title = \'Inserted\''], $records));
        self::assertSame(0, $this->countPages('Inserted'));
    }

    #[Test]
    public function clearCacheClearsThePageCache(): void
    {
        $pageCache = GeneralUtility::makeInstance(CacheManager::class)->getCache('pages');
        $pageCache->set('t3import_export_test', 'cached', ['pageId_1']);
        $records = [];
        $result = [['uid' => 1]];

        $finisher = GeneralUtility::makeInstance(ClearCache::class);

        self::assertTrue($finisher->process(['all' => 1], $records, $result));
        self::assertFalse($pageCache->has('t3import_export_test'));
    }

    #[Test]
    public function messagesOfATaskThatCannotBeCreatedDoNotReachTheNextTask(): void
    {
        try {
            $this->createTask([
                'finishers' => [
                    10 => ['class' => MoveFile::class, 'config' => ['source' => ['name' => 'a.txt']]],
                ],
            ]);
            self::fail('The task was created with an invalid configuration.');
        } catch (InvalidConfigurationException) {
            // MoveFile logged an error
        }

        $task = $this->createTask([
            'preProcessors' => [
                10 => ['class' => ValidateXML::class, 'config' => ['fields' => 'title']],
            ],
            'finishers' => [
                10 => [
                    'class' => MoveFile::class,
                    'config' => ['source' => ['name' => 'a.txt'], 'target' => ['name' => 'b.txt']],
                ],
            ],
        ]);

        self::assertSame([], $task->getPreProcessors()[10]->getMessages());
        self::assertSame([], $task->getFinishers()[10]->getMessages());
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function createTask(array $settings): TransferTask
    {
        $settings = array_replace(
            [
                'source' => ['config' => ['table' => 'pages']],
                'target' => ['class' => DataTargetDummy::class],
            ],
            $settings
        );

        return GeneralUtility::makeInstance(TransferTaskFactory::class)->get($settings, 'publicComponents');
    }

    private function countPages(string $title): int
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        return (int)$queryBuilder
            ->count('uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('title', $queryBuilder->createNamedParameter($title)))
            ->executeQuery()
            ->fetchOne();
    }
}
