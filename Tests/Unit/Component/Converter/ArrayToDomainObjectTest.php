<?php

declare(strict_types=1);
/** @noinspection PhpParamsInspection */

namespace CPSIT\T3importExport\Tests\Unit\Component\Converter;

use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\DynamicEntity;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;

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
     * @var PropertyMapper|MockObject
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
        $this->propertyMappingConfigurationBuilder->expects(self::never())
            ->method('build');

        self::assertInstanceOf(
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
        self::assertEquals(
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
            ->expects(self::once())
            ->method('build')
            ->with($configuration)
            ->willReturn($mockMappingConfiguration);

        self::assertEquals(
            $mockMappingConfiguration,
            $this->subject->getMappingConfiguration($configuration)
        );
    }

    #[Test]
    public function convertReturnsConvertedObject(): void
    {
        $record = [];
        $expectedObject = $this->createMock(DomainObjectInterface::class);
        $configuration = [
            'targetClass' => DynamicEntity::class,
        ];
        $mappingConfiguration = $configuration;
        unset($mappingConfiguration['targetClass']);

        $mockMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->getMock();
        $this->subject->setPropertyMappingConfiguration($mockMappingConfiguration);
        $this->propertyMapper->expects(self::once())
            ->method('convert')
            ->with(
                $record,
                $configuration['targetClass'],
                $mockMappingConfiguration
            )
            ->willReturn($expectedObject);

        self::assertSame(
            $expectedObject,
            $this->subject->convert($record, $configuration)
        );
    }

    #[Test]
    public function convertIgnoresIdentityWithOptionIgnoreIdentity(): void
    {
        $record = ['__identity' => 5, 'title' => 'new', 'category' => ['__identity' => 2]];
        $expectedObject = self::createStub(DomainObjectInterface::class);
        $this->propertyMapper->expects(self::once())
            ->method('convert')
            ->with(
                ['title' => 'new', 'category' => ['__identity' => 2]],
                DynamicEntity::class,
                // the option is not a mapping option: default configuration
                self::isInstanceOf(PropertyMappingConfiguration::class)
            )
            ->willReturn($expectedObject);

        self::assertSame(
            $expectedObject,
            $this->subject->convert($record, ['targetClass' => DynamicEntity::class, 'ignoreIdentity' => true])
        );
        // the record itself is not changed
        self::assertSame(5, $record['__identity']);
        self::assertEquals(
            $this->subject->getMappingConfiguration(),
            (new ArrayToDomainObject($this->propertyMapper))->getMappingConfiguration()
        );
    }

    #[Test]
    public function convertUsesIdentityWithoutOptionIgnoreIdentity(): void
    {
        $record = ['__identity' => 5, 'title' => 'updated'];
        $this->propertyMapper->expects(self::once())
            ->method('convert')
            ->with($record, DynamicEntity::class, self::isInstanceOf(PropertyMappingConfiguration::class))
            ->willReturn(self::createStub(DomainObjectInterface::class));

        $this->subject->convert($record, ['targetClass' => DynamicEntity::class, 'ignoreIdentity' => false]);
    }

    #[Test]
    public function isConfigurationValidReturnsFalseIfIgnoreIdentityIsNotScalar(): void
    {
        $this->targetClassConfigurationValidator->method('isValid')->willReturn(true);
        $this->mappingConfigurationValidator->method('isValid')->willReturn(true);

        self::assertFalse($this->subject->isConfigurationValid(['targetClass' => DynamicEntity::class, 'ignoreIdentity' => ['1']]));
        self::assertTrue($this->subject->isConfigurationValid(['targetClass' => DynamicEntity::class, 'ignoreIdentity' => 1]));
        self::assertTrue($this->subject->isConfigurationValid(['targetClass' => DynamicEntity::class, 'ignoreIdentity' => true]));
    }

    #[Test]
    public function isConfigurationValidValidatesTargetClassAndMappingConfiguration(): void
    {
        $config = ['foo'];
        $this->targetClassConfigurationValidator->expects(self::once())
            ->method('isValid')
            ->with($config)
            ->willReturn(true);

        $this->mappingConfigurationValidator->expects(self::once())
            ->method('isValid')
            ->with($config)
            ->willReturn(true);

        self::assertTrue(
            $this->subject->isConfigurationValid($config)
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, int}>
     */
    public static function childAtMaxItemsDataProvider(): array
    {
        $configuration = [
            'allowProperties' => 'performances',
            'properties' => [
                'performances' => [
                    'allowAllProperties' => 1,
                    'children' => [
                        'maxItems' => 2,
                        'allowProperties' => 'title,tags',
                        'properties' => [
                            'tags' => ['children' => ['maxItems' => 1, 'allowProperties' => 'title']],
                        ],
                    ],
                ],
            ],
        ];
        $withoutAllowProperties = $configuration;
        $withoutAllowProperties['allowAllProperties'] = 1;
        unset($withoutAllowProperties['allowProperties']);

        return [
            'fewer children than maxItems' => [
                $configuration,
                ['performances' => [['title' => 'a'], ['title' => 'b']]],
                0,
            ],
            'child at index maxItems' => [
                $configuration,
                ['performances' => [['title' => 'a'], ['title' => 'b'], ['title' => 'c']]],
                1,
            ],
            'child at index maxItems of a child' => [
                $configuration,
                ['performances' => [['tags' => [['title' => 'x'], ['title' => 'y']]]]],
                1,
            ],
            'uid at index maxItems' => [
                $configuration,
                ['performances' => [1, 2, 3]],
                0,
            ],
            'child with only __identity at index maxItems' => [
                $configuration,
                ['performances' => [['__identity' => 1], ['__identity' => 2], ['__identity' => 3]]],
                0,
            ],
            'property not in allowProperties' => [
                $withoutAllowProperties,
                ['performances' => [['title' => 'a'], ['title' => 'b'], ['title' => 'c']]],
                0,
            ],
            'property without children configuration' => [
                ['allowProperties' => 'performances', 'properties' => ['performances' => ['allowAllProperties' => 1]]],
                ['performances' => [['title' => 'a'], ['title' => 'b'], ['title' => 'c']]],
                0,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $configuration
     * @param array<string, mixed> $record
     */
    #[Test]
    #[DataProvider('childAtMaxItemsDataProvider')]
    public function convertTriggersDeprecationOnlyForChildAtIndexMaxItems(
        array $configuration,
        array $record,
        int $expectedDeprecations
    ): void {
        $this->subject->setPropertyMappingConfiguration(new PropertyMappingConfiguration());
        $this->propertyMapper->expects(self::once())->method('convert');
        $deprecations = [];
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;
                return true;
            },
            E_USER_DEPRECATED
        );
        try {
            $this->subject->convert($record, ['targetClass' => DynamicEntity::class] + $configuration);
        } finally {
            restore_error_handler();
            DeprecationUtility::reset();
        }

        self::assertCount($expectedDeprecations, $deprecations);
        foreach ($deprecations as $deprecation) {
            self::assertStringContainsString('children.maxItems', $deprecation);
            self::assertStringContainsString(DeprecationUtility::MAX_ITEMS_ISSUE_URL, $deprecation);
        }
    }
}
