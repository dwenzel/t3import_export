<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component;

use CPSIT\T3importExport\Component\Converter\ArrayToXMLStream;
use CPSIT\T3importExport\Component\Converter\ConverterInterface;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Component\Finisher\FinisherInterface;
use CPSIT\T3importExport\Component\Finisher\MoveFile;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InitializerInterface;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use CPSIT\T3importExport\Component\PostProcessor\PostProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\GenerateUploadFile;
use CPSIT\T3importExport\Component\PreProcessor\PreProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceCSV;
use CPSIT\T3importExport\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The factories create the components with makeInstance(), which gets only
 * public services from the container; private services were created with
 * `new` and without their dependencies (#254).
 *
 * Run with the functional test configuration of the testing framework, e.g.
 * typo3DatabaseDriver=pdo_sqlite .Build/bin/phpunit
 *   -c .Build/vendor/typo3/testing-framework/Resources/Core/Build/FunctionalTests.xml
 *   Tests/Functional/Component
 */
class PublicComponentsTest extends FunctionalTestCase
{
    private const COMPONENT_INTERFACES = [
        ConverterInterface::class,
        DataSourceInterface::class,
        DataTargetInterface::class,
        FinisherInterface::class,
        InitializerInterface::class,
        PostProcessorInterface::class,
        PreProcessorInterface::class,
    ];

    protected array $testExtensionsToLoad = ['typo3conf/ext/t3import_export'];

    /**
     * @return array<string, array{class-string}>
     */
    public function componentsOfTheExtensionDataProvider(): array
    {
        $directory = (string)realpath(__DIR__ . '/../../../Classes');
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        $classNames = [];
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $className = 'CPSIT\\T3importExport\\' . str_replace('/', '\\', $relative);
            try {
                if (!class_exists($className)) {
                    continue;
                }
            } catch (\Error $error) {
                // legacy classes of removed TYPO3 APIs cannot be loaded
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
        $data = [];
        foreach ($classNames as $className) {
            $data[$className] = [$className];
        }

        return $data;
    }

    /**
     * @test
     * @dataProvider componentsOfTheExtensionDataProvider
     */
    public function componentIsPublicServiceAndCanBeCreated(string $className): void
    {
        self::assertTrue($this->getContainer()->has($className), $className . ' is not a public service');
        self::assertInstanceOf($className, GeneralUtility::makeInstance($className));
    }

    /**
     * @test
     */
    public function csvSourceOfTheFactoryReadsRecords(): void
    {
        $directory = Environment::getPublicPath() . '/fileadmin/t3import_export_test/';
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . 'pages.csv', "title,pid\nFirst,0\n");

        $task = $this->createTask([
            'source' => [
                'class' => DataSourceCSV::class,
                'config' => [
                    'file' => 'fileadmin/t3import_export_test/pages.csv',
                ],
            ],
        ]);
        $source = $task->getSource();

        self::assertInstanceOf(DataSourceCSV::class, $source);
        self::assertSame(
            [['title' => 'First', 'pid' => '0']],
            $source->getRecords([
                'file' => 'fileadmin/t3import_export_test/pages.csv',
                'delimiter' => ',',
                'enclosure' => '"',
                'escape' => '\\',
            ])
        );
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        parent::tearDown();
    }

    /**
     * @test
     */
    public function initializersOfTheFactoryWriteToTheDatabase(): void
    {
        $insertConfiguration = ['table' => 'pages', 'fields' => 'pid, title', 'rows' => ['0, Inserted']];
        $deleteConfiguration = ['table' => 'pages', 'where' => 'title = \'Inserted\''];
        // the where clause of DeleteFromTable is SQL
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $task = $this->createTask([
            'initializers' => [
                10 => ['class' => InsertMultiple::class, 'config' => $insertConfiguration],
                20 => ['class' => DeleteFromTable::class, 'config' => $deleteConfiguration],
            ],
        ]);
        $initializers = $task->getInitializers();
        $records = [];

        self::assertInstanceOf(InsertMultiple::class, $initializers[10]);
        self::assertTrue($initializers[10]->process($insertConfiguration, $records));
        self::assertSame(1, $this->countPages('Inserted'));

        self::assertInstanceOf(DeleteFromTable::class, $initializers[20]);
        self::assertTrue($initializers[20]->process($deleteConfiguration, $records));
        self::assertSame(0, $this->countPages('Inserted'));
    }

    /**
     * @test
     */
    public function xmlConverterAndXmlStreamTargetOfTheFactoryWriteAFile(): void
    {
        $task = $this->createTask([
            'converters' => [
                10 => [
                    'class' => ArrayToXMLStream::class,
                    'config' => ['targetClass' => DataStream::class],
                ],
            ],
            'target' => [
                'class' => DataTargetXMLStream::class,
                'object' => ['class' => DataStream::class],
            ],
        ]);
        $converter = $task->getConverters()[10];
        $target = $task->getTarget();
        self::assertInstanceOf(ArrayToXMLStream::class, $converter);
        self::assertInstanceOf(DataTargetXMLStream::class, $target);
        self::assertTrue($converter->isConfigurationValid(['targetClass' => DataStream::class]));

        $stream = $converter->convert(['title' => 'First'], ['targetClass' => DataStream::class]);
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
        self::assertSame('pages', $document->documentElement->nodeName);
        self::assertStringContainsString('First', $contents);
    }

    /**
     * @test
     */
    public function generateUploadFileOfTheFactoryUsesTheConfiguredStorage(): void
    {
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/import/');
        $storageId = GeneralUtility::makeInstance(StorageRepository::class)
            ->createLocalStorage('fileadmin', 'fileadmin/', 'relative');
        $configuration = [
            'sourceField' => 'image',
            'targetField' => 'image',
            'targetDirectoryPath' => 'import/',
            'storageId' => $storageId,
        ];

        $task = $this->createTask([
            'preProcessors' => [
                10 => ['class' => GenerateUploadFile::class, 'config' => $configuration],
            ],
        ]);
        $processor = $task->getPreProcessors()[10];

        self::assertInstanceOf(GenerateUploadFile::class, $processor);
        self::assertInstanceOf(StorageRepository::class, $processor->getStorageRepository());
        $resourceStorage = new \ReflectionProperty($processor, 'resourceStorage');
        $resourceStorage->setAccessible(true);
        $storage = $resourceStorage->getValue($processor);
        self::assertInstanceOf(ResourceStorage::class, $storage);
        self::assertSame($storageId, $storage->getUid());
    }

    /**
     * @test
     */
    public function messagesOfATaskThatCannotBeCreatedDoNotReachTheNextTask(): void
    {
        // Message passes the severity as integer, which TYPO3 12 reports as
        // deprecated; the deprecation is not the subject of this test
        set_error_handler(static fn(): bool => true, E_USER_DEPRECATED);
        try {
            $this->createTasksThatCannotBeCreated();
        } finally {
            restore_error_handler();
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

        self::assertSame([], $task->getPreProcessors()[10]->getAndPurgeMessages());
        self::assertSame([], $task->getFinishers()[10]->getAndPurgeMessages());
    }

    /**
     * @test
     */
    public function clearCacheOfTheFactoryClearsThePageCache(): void
    {
        $pageCache = GeneralUtility::makeInstance(CacheManager::class)->getCache('pages');
        $pageCache->set('t3import_export_test', 'cached', ['pageId_1']);
        $task = $this->createTask([
            'finishers' => [
                10 => ['class' => ClearCache::class, 'config' => ['all' => 1]],
            ],
        ]);
        $finisher = $task->getFinishers()[10];
        $records = [];
        $result = [['uid' => 1]];

        self::assertInstanceOf(ClearCache::class, $finisher);
        self::assertTrue($finisher->process(['all' => 1], $records, $result));
        self::assertFalse($pageCache->has('t3import_export_test'));
    }

    private function createTasksThatCannotBeCreated(): void
    {
        try {
            $this->createTask([
                'preProcessors' => [
                    10 => [
                        'class' => GenerateUploadFile::class,
                        'config' => ['fieldName' => 'image', 'targetDirectoryPath' => 'import/'],
                    ],
                ],
            ]);
            self::fail('The task was created with an invalid configuration.');
        } catch (InvalidConfigurationException $exception) {
            // GenerateUploadFile logged an error
        }
        try {
            $this->createTask([
                'finishers' => [
                    10 => ['class' => MoveFile::class, 'config' => ['source' => ['name' => 'a.txt']]],
                ],
            ]);
            self::fail('The task was created with an invalid configuration.');
        } catch (InvalidConfigurationException $exception) {
            // MoveFile logged an error
        }
    }

    private function createTask(array $settings): TransferTask
    {
        $settings = array_replace(
            [
                'source' => ['config' => ['table' => 'pages']],
                'target' => ['object' => ['class' => DataStream::class]],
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
