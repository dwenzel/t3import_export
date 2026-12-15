<?php /** @noinspection PhpParamsInspection */

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\DummyDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RelatedDomainObject;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\BackendUser;
use TYPO3\CMS\Extbase\Domain\Model\FrontendUser;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Object\ObjectManager;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Property\Exception as PropertyException;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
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
 * @package CPSIT\T3importExport\Tests\Unit\Component\Converter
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

    /**
     * @var ObjectManager|MockObject
     */
    protected $objectManager;

    /**
     *
     */
    public function setUp(): void
    {
        $this->objectManager = $this->getMockBuilder(ObjectManager::class)
            ->disableOriginalConstructor()
            ->setMethods(['get'])
            ->getMock();
        $this->propertyMapper = $this->getMockBuilder(PropertyMapper::class)
            ->disableOriginalConstructor()
            ->setMethods(['convert'])
            ->getMock();
        $this->propertyMappingConfigurationBuilder = $this->getMockBuilder(PropertyMappingConfigurationBuilder::class)
            ->setMethods(['build'])
            ->getMock();
        $this->targetClassConfigurationValidator = $this->getMockBuilder(TargetClassConfigurationValidator::class)
            ->setMethods(['isValid'])
            ->getMock();
        $this->mappingConfigurationValidator = $this->getMockBuilder(MappingConfigurationValidator::class)
            ->setMethods(['isValid'])
            ->getMock();
        $this->subject = new ArrayToDomainObject(
            $this->propertyMapper,
            $this->propertyMappingConfigurationBuilder,
            $this->targetClassConfigurationValidator,
            $this->mappingConfigurationValidator
        );
    }

    /**
     * The converted objects of the tests without a DataMapper of their own
     */
    private function addDefaultDataMapper(): void
    {
        $this->addDataMapper([]);
    }

    /**
     * @test
     * @noinspection PhpParamsInspection
     */
    public function getMappingConfigurationInitiallyReturnsDefaultPropertyMappingConfiguration()
    {
        $this->propertyMappingConfigurationBuilder->expects($this->never())
            ->method('build');

        $this->assertInstanceOf(
            PropertyMappingConfiguration::class,
            $this->subject->getMappingConfiguration([])
        );
        $this->subject->getMappingConfiguration([]);
    }


    /**
     * @test
     */
    public function getMappingConfigurationReturnsMappingConfigurationIfSet()
    {
        $mappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)->getMock();

        $this->subject->setPropertyMappingConfiguration($mappingConfiguration);
        $this->assertEquals(
            $mappingConfiguration,
            $this->subject->getMappingConfiguration([])
        );
    }

    /**
     * @test
     */
    public function getMappingConfigurationBuildsAndReturnsConfigurationForType()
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

    /**
     * @test
     */
    public function convertReturnsConvertedObject()
    {
        $this->addDefaultDataMapper();
        $record = [];
        $expectedObject = $this->getMockBuilder(DomainObjectInterface::class)
            ->getMockForAbstractClass();
        $configuration = [
            'targetClass' => 'FooClassName'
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
            ->will($this->returnValue($expectedObject));

        $this->assertSame(
            $expectedObject,
            $this->subject->convert($record, $configuration)
        );
    }

    /**
     * @test
     */
    public function isConfigurationValidValidatesTargetClassAndMappingConfiguration()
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

    public function identityDataProvider(): array
    {
        return [
            'option not set' => [[], ['__identity' => 5, 'title' => 'foo']],
            'option false' => [['ignoreIdentity' => '0'], ['__identity' => 5, 'title' => 'foo']],
            'option true' => [['ignoreIdentity' => '1'], ['title' => 'foo']],
        ];
    }

    /**
     * @test
     * @dataProvider identityDataProvider
     */
    public function convertRemovesIdentityOnlyIfConfigured(array $options, array $expectedRecord): void
    {
        $this->addDefaultDataMapper();
        $record = ['__identity' => 5, 'title' => 'foo'];
        $configuration = ['targetClass' => 'FooClassName'] + $options;
        $expectedObject = $this->getMockBuilder(DomainObjectInterface::class)->getMockForAbstractClass();
        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)->getMock();
        $this->subject->setPropertyMappingConfiguration($mockMappingConfiguration);
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with($expectedRecord, 'FooClassName', $mockMappingConfiguration)
            ->willReturn($expectedObject);

        self::assertSame($expectedObject, $this->subject->convert($record, $configuration));
    }

    /**
     * @test
     */
    public function convertDoesNotPassOptionIgnoreIdentityToMappingConfigurationBuilder(): void
    {
        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)->getMock();
        $this->propertyMappingConfigurationBuilder->expects($this->once())
            ->method('build')
            ->with(['allowProperties' => 'title'])
            ->willReturn($mockMappingConfiguration);

        $this->subject->convert(
            ['title' => 'foo'],
            ['targetClass' => 'FooClassName', 'ignoreIdentity' => 1, 'allowProperties' => 'title']
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    /**
     * Tables which the DataMapper returns by class name (DomainObjectTableCheck),
     * other classes: tx_foo
     *
     * @param array<string, string> $tables
     */
    private function addDataMapper(array $tables): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap'])
            ->getMock();
        // no relations
        $dataMapper->method('getDataMap')->willReturn(new DataMap('Foo', 'tx_foo'));
        $dataMapper->method('convertClassNameToTableName')
            ->willReturnCallback(static fn (string $className): string => $tables[$className] ?? 'tx_foo');
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
    }

    /**
     * @test
     */
    public function convertThrowsExceptionForTargetClassInProtectedTable(): void
    {
        $this->addDataMapper([DummyDomainObject::class => 'be_users']);
        $this->propertyMapper->expects($this->never())->method('convert');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->convert(['__identity' => 1], ['targetClass' => DummyDomainObject::class]);
    }

    /**
     * @test
     */
    public function convertThrowsExceptionForRelatedObjectInProtectedTable(): void
    {
        $this->addDataMapper([BackendUser::class => 'be_users']);
        $object = new RelatedDomainObject();
        $object->setOwner(new BackendUser());
        $this->propertyMapper->method('convert')->willReturn($object);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->convert(['owner' => 1], ['targetClass' => RelatedDomainObject::class]);
    }

    /**
     * @test
     */
    public function convertConvertsTargetClassInOtherTable(): void
    {
        $this->addDataMapper([BackendUser::class => 'be_users']);
        $expectedObject = new RelatedDomainObject();
        $expectedObject->setOwner(new FrontendUser());
        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)->getMock();
        $this->subject->setPropertyMappingConfiguration($mockMappingConfiguration);
        $this->propertyMapper->expects($this->exactly(2))
            ->method('convert')
            ->with(['title' => 'foo'], RelatedDomainObject::class, $mockMappingConfiguration)
            ->willReturn($expectedObject);

        $this->subject->convert(['title' => 'foo'], ['targetClass' => RelatedDomainObject::class]);
        self::assertSame(
            $expectedObject,
            $this->subject->convert(['title' => 'foo'], ['targetClass' => RelatedDomainObject::class])
        );
    }

    /**
     * @test
     */
    public function convertThrowsExceptionOfPersistentObjectConverterForProtectedTable(): void
    {
        $this->addDataMapper([]);
        $denied = new InvalidConfigurationException('The table "be_users" is protected.', TableAccessCheck::ERROR_TABLE_DENIED);
        $this->propertyMapper->method('convert')
            ->willThrowException(new PropertyException('Exception while property mapping', 1297759968, $denied));

        $this->expectExceptionObject($denied);

        $this->subject->convert(['owner' => 1], ['targetClass' => RelatedDomainObject::class]);
    }

    /**
     * @test
     */
    public function convertThrowsOtherExceptionsOfThePropertyMapper(): void
    {
        $this->addDataMapper([]);
        $exception = new PropertyException('Exception while property mapping', 1297759968, new \RuntimeException('x'));
        $this->propertyMapper->method('convert')->willThrowException($exception);

        $this->expectExceptionObject($exception);

        $this->subject->convert(['owner' => 1], ['targetClass' => RelatedDomainObject::class]);
    }
}
