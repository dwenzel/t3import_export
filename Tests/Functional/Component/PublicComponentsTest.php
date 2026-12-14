<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component;

use CPSIT\T3importExport\Component\Converter\ConverterInterface;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Component\Finisher\FinisherInterface;
use CPSIT\T3importExport\Component\Finisher\MoveFile;
use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Component\Initializer\InitializerInterface;
use CPSIT\T3importExport\Component\PostProcessor\PostProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\GenerateFileResource;
use CPSIT\T3importExport\Component\PreProcessor\GenerateUploadFile;
use CPSIT\T3importExport\Component\PreProcessor\PreProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The factories create the components with makeInstance(), which gets only
 * public services from the container; only the container calls the
 * inject*() methods (#254).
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
     * The concrete classes in Classes/ that implement one of the interfaces
     * of the components; the data targets with required constructor
     * arguments are created by DataTargetFactory with these arguments
     *
     * @return array<string, array{class-string, bool}>
     */
    public function componentsOfTheExtensionDataProvider(): array
    {
        $directory = (string)realpath(__DIR__ . '/../../../Classes');
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        $data = [];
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
            if ($class->isAbstract() || !$this->isComponent($class)) {
                continue;
            }
            $constructor = $class->getConstructor();
            if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
                continue;
            }
            $hasInjectMethods = false;
            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if (strpos($method->getName(), 'inject') === 0) {
                    $hasInjectMethods = true;
                }
            }
            $data[$className] = [$className, $hasInjectMethods];
        }
        ksort($data);

        return $data;
    }

    /**
     * @test
     * @dataProvider componentsOfTheExtensionDataProvider
     */
    public function componentCanBeCreatedWithMakeInstance(string $className, bool $hasInjectMethods): void
    {
        $component = GeneralUtility::makeInstance($className);

        self::assertInstanceOf($className, $component);
        if ($hasInjectMethods) {
            self::assertTrue($this->getContainer()->has($className), $className . ' is not a public service');
            self::assertNotSame($component, GeneralUtility::makeInstance($className));
        }
    }

    /**
     * @test
     */
    public function fileComponentsHaveTheirStorageRepository(): void
    {
        foreach ([GenerateFileResource::class, GenerateUploadFile::class, MoveFile::class, WriteFile::class] as $className) {
            $component = GeneralUtility::makeInstance($className);
            self::assertInstanceOf(StorageRepository::class, $component->getStorageRepository(), $className);
        }
    }

    /**
     * @test
     */
    public function generateFileResourceOfTheFactoryUsesTheConfiguredStorage(): void
    {
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/import/');
        $storageId = GeneralUtility::makeInstance(StorageRepository::class)
            ->createLocalStorage('fileadmin', 'fileadmin/', 'relative');
        $configuration = [
            'fieldName' => 'image',
            'targetDirectoryPath' => 'import/',
            'storageId' => $storageId,
        ];

        $task = $this->createTask([
            'preProcessors' => [
                10 => ['class' => GenerateFileResource::class, 'config' => $configuration],
                20 => ['class' => GenerateFileResource::class, 'config' => $configuration],
            ],
        ]);
        $preProcessors = $task->getPreProcessors();

        self::assertInstanceOf(GenerateFileResource::class, $preProcessors[10]);
        self::assertInstanceOf(GenerateFileResource::class, $preProcessors[20]);
        self::assertNotSame($preProcessors[10], $preProcessors[20]);
        $resourceStorage = new \ReflectionProperty($preProcessors[10], 'resourceStorage');
        $resourceStorage->setAccessible(true);
        $storage = $resourceStorage->getValue($preProcessors[10]);
        self::assertInstanceOf(ResourceStorage::class, $storage);
        self::assertSame($storageId, $storage->getUid());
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

    /**
     * @test
     */
    public function messagesOfATaskThatCannotBeCreatedDoNotReachTheNextTask(): void
    {
        try {
            $this->createTask([
                'preProcessors' => [
                    10 => [
                        'class' => GenerateUploadFile::class,
                        'config' => ['fieldName' => 'image', 'targetDirectoryPath' => 'import/'],
                    ],
                ],
                'finishers' => [
                    10 => ['class' => MoveFile::class, 'config' => ['source' => ['name' => 'a.txt']]],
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
    public function dataTargetDBOfTheFactoryCanBeCreated(): void
    {
        $task = $this->createTask([
            'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'pages']],
        ]);

        self::assertInstanceOf(DataTargetDB::class, $task->getTarget());
        self::assertSame([], $task->getTarget()->getAndPurgeMessages());
    }

    private function createTask(array $settings): TransferTask
    {
        $settings = array_replace(
            [
                'source' => ['config' => ['table' => 'pages']],
                'target' => ['object' => ['class' => FileReference::class]],
            ],
            $settings
        );

        return GeneralUtility::makeInstance(TransferTaskFactory::class)->get($settings, 'publicComponents');
    }

    private function isComponent(\ReflectionClass $class): bool
    {
        foreach (self::COMPONENT_INTERFACES as $interface) {
            if ($class->implementsInterface($interface)) {
                return true;
            }
        }

        return false;
    }
}
