<?php /** @noinspection PhpParamsInspection */

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Article;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Comment;
use CPSIT\T3importExport\Tests\Unit\Traits\MockReflectionServiceTrait;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Security\ProtectedUser;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Object\ObjectManager;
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
    use MockReflectionServiceTrait;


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
    protected function setUp(): void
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
        $this->mockDataMapFactory('tx_foo_domain_model_bar');
        $this->mockReflectionService();
    }

    private function mockDataMapFactory(string $tableName): void
    {
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(
                static fn (string $className): DataMap => new DataMap($className, $tableName)
            );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function mockDataMapFactoryForFixtures(): void
    {
        $dataMapFactory = $this->createMock(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            static fn (string $className): DataMap => new DataMap(
                $className,
                $className === ProtectedUser::class ? 'be_users' : 'tx_foo_domain_model_article'
            )
        );
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
    }

    public function testConvertRefusesRelatedObjectOfProtectedTable(): void
    {
        $this->mockDataMapFactoryForFixtures();
        $article = new Article();
        $article->author = new ProtectedUser();
        $this->propertyMapper->method('convert')->willReturn($article);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->convert(['author' => 1], ['targetClass' => Article::class]);
    }

    public function testConvertRefusesRecordForPropertyOfProtectedTableBeforeMapping(): void
    {
        $this->mockDataMapFactoryForFixtures();
        $this->propertyMapper->expects($this->never())->method('convert');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->convert(['owner' => 1], ['targetClass' => Comment::class]);
    }

    public function testConvertReturnsObjectWithoutProtectedRelations(): void
    {
        $this->mockDataMapFactoryForFixtures();
        $article = new Article();
        $article->related->attach(new Article());
        $this->propertyMapper->method('convert')->willReturn($article);

        self::assertSame($article, $this->subject->convert([], ['targetClass' => Article::class]));
    }

    public function testConvertRefusesClassOfProtectedTable(): void
    {
        $this->mockDataMapFactory('be_users');
        $this->propertyMapper->expects($this->never())->method('convert');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->convert(['username' => 'foo'], ['targetClass' => ProtectedUser::class]);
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
        $record = [];
        $expectedObject = $this->getMockBuilder(DomainObjectInterface::class)
            ->getMockForAbstractClass();
        $configuration = [
            'targetClass' => Article::class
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

    /**
     * @return array<string, array{array, array}>
     */
    public function identityDataProvider(): array
    {
        $record = ['__identity' => 12, 'title' => 'foo'];

        return [
            'default: identity is kept' => [
                ['targetClass' => Article::class],
                $record,
            ],
            'ignoreIdentity disabled' => [
                ['targetClass' => Article::class, 'ignoreIdentity' => '0'],
                $record,
            ],
            'ignoreIdentity enabled' => [
                ['targetClass' => Article::class, 'ignoreIdentity' => '1'],
                ['title' => 'foo'],
            ],
        ];
    }

    /**
     * @test
     * @dataProvider identityDataProvider
     */
    public function convertRemovesIdentityOnlyIfIdentityIsIgnored(array $configuration, array $expectedRecord): void
    {
        $record = ['__identity' => 12, 'title' => 'foo'];
        $expectedObject = $this->getMockBuilder(DomainObjectInterface::class)
            ->getMockForAbstractClass();
        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->getMock();
        $this->subject->setPropertyMappingConfiguration($mockMappingConfiguration);
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with($expectedRecord, Article::class, $mockMappingConfiguration)
            ->willReturn($expectedObject);

        $this->assertSame(
            $expectedObject,
            $this->subject->convert($record, $configuration)
        );
    }

    /**
     * @test
     */
    public function convertDoesNotPassIgnoreIdentityToMappingConfigurationBuilder(): void
    {
        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->getMock();
        $this->propertyMappingConfigurationBuilder->expects($this->once())
            ->method('build')
            ->with(['allowProperties' => 'title'])
            ->willReturn($mockMappingConfiguration);
        $this->propertyMapper->expects($this->once())
            ->method('convert')
            ->with(['title' => 'foo'], Article::class, $mockMappingConfiguration);

        $this->subject->convert(
            ['__identity' => 12, 'title' => 'foo'],
            ['targetClass' => Article::class, 'allowProperties' => 'title', 'ignoreIdentity' => 1]
        );
    }
}
