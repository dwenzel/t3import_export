<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Domain\Factory;

use CPSIT\ImportExportCore\Component\Converter\ConverterInterface;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Component\PostProcessor\PostProcessorInterface;
use CPSIT\ImportExportCore\Component\PreProcessor\PreProcessorInterface;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedRecord;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\Factory\FactoryFactory;
use CPSIT\T3importExport\Factory\FactoryInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Persistence\Factory\DataSourceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/***************************************************************
 *  Copyright notice
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *  All rights reserved
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

/**
 * Class ImportTaskFactoryTest
 *
 * @coversDefaultClass \CPSIT\T3importExport\Domain\Factory\TransferTaskFactory
 */
class TransferTaskFactoryTest extends TestCase
{
    protected TransferTaskFactory $subject;

    /**
     * @var TransferTask|MockObject
     */
    protected TransferTask $transferTask;

    /**
     * @var DataTargetInterface|MockObject
     */
    protected DataTargetInterface $dataTarget;

    /**
     * @var DataSourceInterface|MockObject
     */
    protected DataSourceInterface $dataSource;

    /**
     * @var DataSourceFactory|MockObject
     */
    protected DataSourceFactory $dataSourceFactory;

    /**
     * @var InitializerInterface|MockObject
     */
    protected InitializerInterface $initializer;

    /**
     * @var PreProcessorInterface|MockObject
     */
    protected PreProcessorInterface $preProcessor;

    /**
     * @var ConverterInterface|MockObject
     */
    protected ConverterInterface $converter;

    /**
     * @var PostProcessorInterface|MockObject
     */
    protected PostProcessorInterface $postProcessor;

    /**
     * @var FinisherInterface|MockObject
     */
    protected FinisherInterface $finisher;

    /**
     * @var FactoryFactory|MockObject
     */
    protected FactoryFactory $factoryFactory;

    /**
     * @var FactoryInterface|MockObject
     */
    protected FactoryInterface $factory;

    /**
     * Creates a mock transfer task
     */
    protected function mockTransferTask(): void
    {
        $this->transferTask = $this->getMockBuilder(TransferTask::class)
            ->onlyMethods([
                'setIdentifier',
                'setDescription',
                'setTargetClass',
                'setSource',
                'setTarget',
                'setConverters',
                'setPreProcessors',
                'setPostProcessors',
                'setFinishers',
                'setInitializers',
                'setLabel',
            ])
            ->getMock();
    }

    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    protected function setUp(): void
    {
        $this->factoryFactory = $this->getMockBuilder(FactoryFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $this->factory = $this->createMock(FactoryInterface::class);

        $this->factoryFactory->method('get')
            ->willReturn($this->factory);

        $this->mockTransferTask();
        $this->mockDataTarget();
        $this->mockDataSource();
        $this->mockPreProcessor();
        $this->mockPostProcessor();
        $this->mockConverter();
        $this->mockFinisher();
        $this->mockInitializer();

        $this->subject = new TransferTaskFactory($this->factoryFactory);
    }

    protected function mockDataTarget(): void
    {
        $this->dataTarget = $this->createMock(DataTargetInterface::class);
    }

    protected function mockDataSource(): void
    {
        $this->dataSource = $this->createMock(DataSourceInterface::class);
    }

    protected function mockPreProcessor(): void
    {
        $this->preProcessor = $this->createMock(PreProcessorInterface::class);
    }

    protected function mockPostProcessor(): void
    {
        $this->postProcessor = $this->createMock(PostProcessorInterface::class);
    }

    protected function mockConverter(): void
    {
        $this->converter = $this->createMock(ConverterInterface::class);
    }

    protected function mockFinisher(): void
    {
        $this->finisher = $this->createMock(FinisherInterface::class);
    }

    protected function mockInitializer(): void
    {
        $this->initializer = $this->createMock(InitializerInterface::class);
    }

    #[Test]
    public function testGetSetsIdentifier(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $identifier = 'foo';
        $settings = [];
        $task = $this->subject->get($settings, $identifier);
        $this->assertSame(
            $identifier,
            $task->getIdentifier()
        );
    }

    #[Test]
    public function testGetSetsLabel(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $identifier = 'foo';
        $label = 'bar';
        $settings = [
            'label' => $label,
        ];
        $task = $this->subject->get($settings, $identifier);
        $this->assertSame(
            $label,
            $task->getLabel()
        );
    }

    #[Test]
    public function testGetSetsTargetClass(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $identifier = 'foo';
        $targetClass = 'fooClassName';
        $settings = [
            'class' => $targetClass,
        ];

        $task = $this->subject->get($settings, $identifier);
        $this->assertSame(
            $targetClass,
            $task->getTargetClass()
        );
    }

    #[Test]
    public function testGetSetsDescription(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $identifier = 'foo';
        $description = 'fooDescription';
        $settings = [
            'description' => $description,
        ];

        $task = $this->subject->get($settings, $identifier);
        $this->assertSame(
            $description,
            $task->getDescription()
        );
    }

    #[Test]
    public function testGetSetsSourceAndTargetWithIdentifier(): void
    {
        $identifier = 'foo';
        $settings = [
            'source' => [
                'identifier' => 'sourceId',
            ],
            'target' => [
                'identifier' => 'targetId',
            ],
        ];

        $this->factoryFactory->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($settings) {
                if ($config === $settings['target'] && $id === 'targetId') {
                    return $this->dataTarget;
                }
                if ($config === $settings['source'] && $id === 'sourceId') {
                    return $this->dataSource;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($settings, $identifier);
        $this->assertSame(
            $this->dataTarget,
            $task->getTarget()
        );
        $this->assertSame(
            $this->dataSource,
            $task->getSource()
        );
    }

    #[Test]
    public function testGetThrowsExceptionForMissingTarget(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TransferTaskFactory::MISSING_TARGET_EXCEPTION_CODE);
        $identifier = 'foo';
        $settings = ['source' => []];

        $this->subject->get($settings, $identifier);
    }

    #[Test]
    public function testGetThrowsExceptionForMissingSource(): void
    {
        $this->expectExceptionCode(TransferTaskFactory::MISSING_SOURCE_EXCEPTION_CODE);
        $this->expectException(InvalidConfigurationException::class);
        $identifier = 'foo';
        $settings = ['target' => ['foo']];

        $this->subject->get($settings, $identifier);
    }

    #[Test]
    public function testGetSetsPreProcessors(): void
    {
        $identifier = 'bar';
        $processorClass = PreProcessorInterface::class;
        $singleConfiguration = [
            'class' => $processorClass,
            'config' => ['foo'],
        ];
        $configuration = [
            'preProcessors' => [
                '1' => $singleConfiguration,
            ],
            'target' => ['bar'],
            'source' => ['baz'],
        ];

        $this->preProcessor->expects($this->once())
            ->method('setConfiguration')
            ->with($singleConfiguration['config']);

        $this->factoryFactory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class, PreProcessorInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($configuration, $singleConfiguration, $identifier) {
                if ($config === $configuration['target'] && $id === null) {
                    return $this->dataTarget;
                }
                if ($config === $configuration['source'] && $id === null) {
                    return $this->dataSource;
                }
                if ($config === $singleConfiguration && $id === $identifier) {
                    return $this->preProcessor;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($configuration, $identifier);
        $processors = $task->getPreProcessors();
        $this->assertSame(
            $this->preProcessor,
            $processors['1']
        );
    }

    #[Test]
    public function testGetSetsPostProcessors(): void
    {
        $identifier = 'bar';
        $processorClass = PostProcessorInterface::class;
        $singleConfiguration = [
            'class' => $processorClass,
            'config' => ['foo'],
        ];
        $configuration = [
            'postProcessors' => [
                '1' => $singleConfiguration,
            ],
            'target' => ['bar'],
            'source' => ['baz'],
        ];

        $this->factoryFactory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class, PostProcessorInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($configuration, $singleConfiguration, $identifier) {
                if ($config === $configuration['target'] && $id === null) {
                    return $this->dataTarget;
                }
                if ($config === $configuration['source'] && $id === null) {
                    return $this->dataSource;
                }
                if ($config === $singleConfiguration && $id === $identifier) {
                    return $this->postProcessor;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($configuration, $identifier);
        $processors = $task->getPostProcessors();
        $this->assertSame(
            $this->postProcessor,
            $processors['1']
        );
    }

    #[Test]
    public function testGetSetsConverters(): void
    {
        $identifier = 'bar';
        $processorClass = ConverterInterface::class;
        $singleConfiguration = [
            'class' => $processorClass,
            'config' => ['foo'],
        ];
        $configuration = [
            'converters' => [
                '1' => $singleConfiguration,
            ],
            'target' => ['bar'],
            'source' => ['baz'],
        ];

        $this->converter->expects($this->once())
            ->method('setConfiguration')
            ->with($singleConfiguration['config']);

        $this->factoryFactory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class, ConverterInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($configuration, $singleConfiguration, $identifier) {
                if ($config === $configuration['target'] && $id === null) {
                    return $this->dataTarget;
                }
                if ($config === $configuration['source'] && $id === null) {
                    return $this->dataSource;
                }
                if ($config === $singleConfiguration && $id === $identifier) {
                    return $this->converter;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($configuration, $identifier);
        $processors = $task->getConverters();
        $this->assertSame(
            $this->converter,
            $processors['1']
        );
    }

    #[Test]
    public function testGetSetsFinishers(): void
    {
        $identifier = 'bar';
        $finisherClass = FinisherInterface::class;
        $singleConfiguration = [
            'class' => $finisherClass,
            'config' => ['foo'],
        ];
        $configuration = [
            'finishers' => [
                '1' => $singleConfiguration,
            ],
            'target' => ['bar'],
            'source' => ['baz'],
        ];

        $this->finisher->expects($this->once())
            ->method('setConfiguration')
            ->with($singleConfiguration['config']);

        $this->factoryFactory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class, FinisherInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($configuration, $singleConfiguration, $identifier) {
                if ($config === $configuration['target'] && $id === null) {
                    return $this->dataTarget;
                }
                if ($config === $configuration['source'] && $id === null) {
                    return $this->dataSource;
                }
                if ($config === $singleConfiguration && $id === $identifier) {
                    return $this->finisher;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($configuration, $identifier);
        $processors = $task->getFinishers();
        $this->assertSame(
            $this->finisher,
            $processors['1']
        );
    }

    #[Test]
    public function testGetSetsInitializers(): void
    {
        $identifier = 'bar';
        $initializerClass = InitializerInterface::class;
        $singleConfiguration = [
            'class' => $initializerClass,
            'config' => ['foo'],
        ];
        $configuration = [
            'initializers' => [
                '1' => $singleConfiguration,
            ],
            'target' => ['bar'],
            'source' => ['baz'],
        ];

        $this->factoryFactory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($interface) {
                $this->assertContains($interface, [DataTargetInterface::class, DataSourceInterface::class, InitializerInterface::class]);
                return $this->factory;
            });

        $this->factory->expects($this->exactly(3))
            ->method('get')
            ->willReturnCallback(function ($config, $id) use ($configuration, $singleConfiguration, $identifier) {
                if ($config === $configuration['target'] && $id === null) {
                    return $this->dataTarget;
                }
                if ($config === $configuration['source'] && $id === null) {
                    return $this->dataSource;
                }
                if ($config === $singleConfiguration && $id === $identifier) {
                    return $this->initializer;
                }
                $this->fail('Unexpected factory call');
            });

        $task = $this->subject->get($configuration, $identifier);
        $processors = $task->getInitializers();
        $this->assertSame(
            $this->initializer,
            $processors['1']
        );
    }

    public static function protectedTableSettingsDataProvider(): array
    {
        return [
            'target table' => [['source' => ['class' => 'Foo'], 'target' => ['config' => ['table' => 'be_users']]]],
            'source table' => [['source' => ['config' => ['table' => '`BE_USERS`']], 'target' => ['class' => 'Foo']]],
            'subquery in where' => [[
                'source' => ['config' => ['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']],
                'target' => ['class' => 'Foo'],
            ]],
            'initializer' => [[
                'source' => ['class' => 'Foo'],
                'target' => ['class' => 'Foo'],
                'initializers' => ['10' => ['class' => 'Bar', 'config' => ['tables' => 'tx_foo,sys_registry']]],
            ]],
            'key' => [[
                'source' => ['class' => 'Foo'],
                'target' => ['class' => 'Foo'],
                'preProcessors' => ['10' => ['class' => 'Bar', 'config' => ['fields' => ['fe_sessions' => 1]]]],
            ]],
        ];
    }

    #[Test]
    #[DataProvider('protectedTableSettingsDataProvider')]
    public function getRefusesTaskWithProtectedTable(array $settings): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $this->factoryFactory->expects($this->never())->method('get');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1795400352);
        $this->expectExceptionMessage('protected table');

        $this->subject->get($settings, 'foo');
    }

    #[Test]
    public function getIgnoresLabelAndDescriptionWhenSearchingForProtectedTables(): void
    {
        $settings = [
            'label' => 'Import be_users',
            'description' => 'Not for be_users',
            'source' => ['identifier' => 'sourceId'],
            'target' => ['identifier' => 'targetId'],
        ];
        $this->factory->method('get')->willReturnOnConsecutiveCalls($this->dataTarget, $this->dataSource);

        $task = $this->subject->get($settings, 'foo');

        $this->assertSame($this->dataTarget, $task->getTarget());
        $this->assertSame($this->dataSource, $task->getSource());
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        parent::tearDown();
    }

    public static function rawSqlSettingsDataProvider(): array
    {
        return [
            'default source class' => [['source' => ['config' => ['table' => 'pages', 'where' => 'pid = 1']], 'target' => ['class' => 'Foo']], 'where', 'source'],
            'DataSourceDB' => [[
                'source' => ['class' => DataSourceDB::class, 'config' => ['table' => 'pages', 'join' => ['table' => 'tt_content', 'condition' => 'a = b']]],
                'target' => ['class' => 'Foo'],
            ], 'join.condition', 'source'],
            'LookUpDB' => [[
                'source' => ['class' => 'Foo'],
                'target' => ['class' => 'Foo'],
                'preProcessors' => ['10' => ['class' => LookUpDB::class, 'config' => ['select' => ['table' => 'pages', 'where' => 'uid = 1']]]],
            ], 'select.where', 'preProcessors.10'],
            'DeleteFromTable' => [[
                'source' => ['class' => 'Foo'],
                'target' => ['class' => 'Foo'],
                'initializers' => ['5' => ['class' => DeleteFromTable::class, 'config' => ['table' => 'pages', 'where' => 'deleted = 1']]],
            ], 'where', 'initializers.5'],
        ];
    }

    #[Test]
    #[DataProvider('rawSqlSettingsDataProvider')]
    public function getRefusesTaskWithRawSqlWithoutAllowRawSql(array $settings, string $option, string $component): void
    {
        $this->factoryFactory->expects($this->never())->method('get');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1795400353);
        $this->expectExceptionMessage('in the option "' . $option . '" of ' . $component);

        $this->subject->get($settings, 'foo');
    }

    #[Test]
    public function getAcceptsTaskWithRawSqlWithAllowRawSql(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $settings = [
            'source' => ['identifier' => 'sourceId', 'config' => ['table' => 'pages', 'where' => 'pid = 1']],
            'target' => ['identifier' => 'targetId'],
        ];
        $this->factory->method('get')->willReturnOnConsecutiveCalls($this->dataTarget, $this->dataSource);

        $task = $this->subject->get($settings, 'foo');

        $this->assertSame($this->dataSource, $task->getSource());
    }

    #[Test]
    public function getRefusesDynamicRepositorySourceWithClassWhichCannotBeResolved(): void
    {
        $this->factoryFactory->expects($this->never())->method('get');
        $settings = [
            'source' => [
                'class' => DataSourceDynamicRepository::class,
                'config' => ['class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Repository\\ProtectedRecord'],
            ],
            'target' => ['class' => 'Foo'],
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1795400352);
        $this->expectExceptionMessage('cannot be resolved');

        $this->subject->get($settings, 'foo');
    }

    #[Test]
    public function getRefusesConverterTargetClassOfProtectedTable(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn(string $className): DataMap => new DataMap($className, $className === ProtectedRecord::class ? 'be_users' : 'tx_test')
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        $this->factoryFactory->expects($this->never())->method('get');
        $settings = [
            'source' => ['class' => 'Foo'],
            'target' => ['class' => 'Foo'],
            'converters' => ['10' => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => ProtectedRecord::class]]],
        ];

        try {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionCode(1795400352);
            $this->expectExceptionMessage('"be_users" is protected');

            $this->subject->get($settings, 'foo');
        } finally {
            GeneralUtility::purgeInstances();
        }
    }

    public static function databaseGetDataSettingsDataProvider(): array
    {
        return [
            'DB:' => [['source' => ['class' => 'Foo', 'config' => ['fields' => ['title' => ['_typoScriptNodeValue' => 'TEXT', 'data' => 'DB:pages:1:title']]]], 'target' => ['class' => 'Foo']]],
            'insertData' => [['source' => ['class' => 'Foo'], 'target' => ['class' => 'Foo'], 'preProcessors' => ['10' => ['class' => 'Foo', 'config' => ['fields' => ['x' => ['_typoScriptNodeValue' => 'TEXT', 'value' => '{D', 'wrap' => '|B:pages:1:title}', 'insertData' => '1']]]]]]],
        ];
    }

    #[Test]
    #[DataProvider('databaseGetDataSettingsDataProvider')]
    public function getRefusesDatabaseGetDataAndInsertData(array $settings): void
    {
        $this->factoryFactory->expects($this->never())->method('get');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_GETDATA_DB);
        $this->expectExceptionMessage('The configuration of the task "foo" is refused');

        $this->subject->get($settings, 'foo');
    }
}
