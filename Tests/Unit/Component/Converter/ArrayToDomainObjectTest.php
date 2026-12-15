<?php

declare(strict_types=1);
/** @noinspection PhpParamsInspection */

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\Article;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Object\ObjectManager;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

/**
 * Class ArrayToDomainObjectTest
 *
 * @coversDefaultClass \CPSIT\T3importExport\Component\Converter\ArrayToDomainObject
 */
class ArrayToDomainObjectTest extends TestCase
{
    /**
     * @var ArrayToDomainObject
     */
    protected $subject;

    /**
     * @var PropertyMapper | MockObject
     */
    protected $propertyMapper;

    /**
     * @var PropertyMappingConfigurationBuilder|MockObject
     */
    protected $propertyMappingConfigurationBuilder;

    /**
     * @var TargetClassConfigurationValidator|MockObject
     */
    protected $targetClassConfigurationValidator;

    /**
     * @var MappingConfigurationValidator|MockObject
     */
    protected $mappingConfigurationValidator;

    protected function setUp(): void
    {
        // classes are checked with the table they are mapped to
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap($className, 'tx_foo_domain_model_bar'));
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
        $this->propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convert'])
            ->getMock();
        $this->propertyMappingConfigurationBuilder = $this->getMockBuilder(PropertyMappingConfigurationBuilder::class)
            ->onlyMethods(['build'])
            ->getMock();
        $this->targetClassConfigurationValidator = $this->getMockBuilder(TargetClassConfigurationValidator::class)
            ->onlyMethods(['isValid'])
            ->getMock();
        $this->mappingConfigurationValidator = $this->getMockBuilder(MappingConfigurationValidator::class)
            ->onlyMethods(['isValid'])
            ->getMock();
        $this->subject = new ArrayToDomainObject(
            $this->propertyMapper,
            $this->propertyMappingConfigurationBuilder,
            $this->targetClassConfigurationValidator,
            $this->mappingConfigurationValidator
        );
    }

    #[Test]
    public function getMappingConfigurationInitiallyReturnsDefaultPropertyMappingConfiguration(): void
    {
        $this->propertyMappingConfigurationBuilder->expects($this->never())
            ->method('build');

        $this->assertInstanceOf(
            PropertyMappingConfiguration::class,
            $this->subject->getMappingConfiguration([])
        );
        $this->subject->getMappingConfiguration([]);
    }

    #[Test]
    public function getMappingConfigurationReturnsMappingConfigurationIfSet(): void
    {
        $mappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)->getMock();

        $this->subject->setPropertyMappingConfiguration($mappingConfiguration);
        $this->assertEquals(
            $mappingConfiguration,
            $this->subject->getMappingConfiguration([])
        );
    }

    #[Test]
    public function getMappingConfigurationBuildsAndReturnsConfigurationForType(): void
    {
        $configuration = ['foo'];

        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->getMock();

        $this->propertyMappingConfigurationBuilder
            ->expects($this->once())
            ->method('build')
            ->with($configuration)
            ->willReturn($mockMappingConfiguration);

        $this->assertEquals(
            $mockMappingConfiguration,
            $this->subject->getMappingConfiguration($configuration)
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function convertReturnsConvertedObject(): void
    {
        $record = [];
        $expectedObject = $this->createMock(DomainObjectInterface::class);
        $configuration = [
            'targetClass' => Article::class,
        ];
        $mappingConfiguration = $configuration;
        unset($mappingConfiguration['targetClass']);

        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->getMock();
        $this->subject->setPropertyMappingConfiguration($mockMappingConfiguration);
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with(
                $record,
                $configuration['targetClass'],
                $mockMappingConfiguration
            )
            ->willReturn($expectedObject);

        $this->assertSame(
            $expectedObject,
            $this->subject->convert($record, $configuration)
        );
    }

    #[Test]
    public function convertPassesIdentityByDefault(): void
    {
        $record = ['__identity' => 5, 'title' => 'foo'];
        $this->subject->setPropertyMappingConfiguration($this->createMock(PropertyMappingConfiguration::class));
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with(['__identity' => 5, 'title' => 'foo'], Article::class, self::anything());

        $this->subject->convert($record, ['targetClass' => Article::class]);
    }

    #[Test]
    public function convertRemovesIdentityIfIdentityIsIgnored(): void
    {
        $record = [
            '__identity' => 5,
            'title' => 'foo',
            'category' => ['__identity' => 3],
        ];
        $this->subject->setPropertyMappingConfiguration($this->createMock(PropertyMappingConfiguration::class));
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with(['title' => 'foo', 'category' => ['__identity' => 3]], Article::class, self::anything());

        $this->subject->convert($record, ['targetClass' => Article::class, 'ignoreIdentity' => true]);

        // the record itself is not changed (e.g. for post processors)
        self::assertSame(5, $record['__identity']);
    }

    #[Test]
    public function convertDoesNotPassIgnoreIdentityToMappingConfiguration(): void
    {
        $this->propertyMappingConfigurationBuilder->expects($this->once())
            ->method('build')
            ->with(['allowProperties' => 'title'])
            ->willReturn($this->createMock(PropertyMappingConfiguration::class));

        $record = ['title' => 'foo'];
        $this->subject->convert($record, ['targetClass' => Article::class, 'allowProperties' => 'title', 'ignoreIdentity' => true]);
    }

    #[Test]
    public function isConfigurationValidValidatesTargetClassAndMappingConfiguration(): void
    {
        $config = ['foo'];
        $this->targetClassConfigurationValidator->expects($this->once())
            ->method('isValid')
            ->with($config)
            ->willReturn(true);

        $this->mappingConfigurationValidator->expects($this->once())
            ->method('isValid')
            ->with($config)
            ->willReturn(true);

        $this->assertTrue(
            $this->subject->isConfigurationValid($config)
        );
    }
}
