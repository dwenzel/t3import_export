<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Property;

use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;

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
 * Class PropertyMappingConfigurationBuilderTest
 *
 * @coversDefaultClass \CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder
 */
class PropertyMappingConfigurationBuilderTest extends TestCase
{
    protected PropertyMappingConfigurationBuilder $subject;
    protected PropertyMappingConfiguration|MockObject $propertyMappingConfiguration;

    protected function setUp(): void
    {
        $this->subject = new PropertyMappingConfigurationBuilder();
        $this->propertyMappingConfiguration = $this->getMockBuilder(PropertyMappingConfiguration::class)
            ->onlyMethods(
                [
                    'allowAllProperties',
                    'allowProperties',
                    'setTypeConverterOptions',
                    'skipUnknownProperties',
                ]
            )
            ->getMock();
        GeneralUtility::addInstance(PropertyMappingConfiguration::class, $this->propertyMappingConfiguration);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function buildSetsDefaultTypeConverterClassAndOptions(): void
    {
        $configuration = [];
        $defaultTypeConverterClass = PersistentObjectConverter::class;
        $defaultTypeConverterOptions = [
            PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED => true,
            PersistentObjectConverter::CONFIGURATION_MODIFICATION_ALLOWED => true,
        ];
        $this->propertyMappingConfiguration->expects($this->once())
            ->method('setTypeConverterOptions')
            ->with(...[$defaultTypeConverterClass, $defaultTypeConverterOptions]);

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildSetsTypeConverterClassFromConfiguration(): void
    {
        $typeConverterClass = 'foo';
        $configuration = [
            'typeConverter' => [
                'class' => $typeConverterClass,
            ],
        ];
        $defaultTypeConverterOptions = [
            PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED => true,
            PersistentObjectConverter::CONFIGURATION_MODIFICATION_ALLOWED => true,
        ];

        $this->propertyMappingConfiguration->expects($this->once())
            ->method('setTypeConverterOptions')
            ->with(...[$typeConverterClass, $defaultTypeConverterOptions]);

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildSetsTypeConverterOptionsFromConfiguration(): void
    {
        $typeConverterOptions = [
            PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED => false,
            PersistentObjectConverter::CONFIGURATION_MODIFICATION_ALLOWED => true,
        ];
        $configuration = [
            'typeConverter' => [
                'options' => $typeConverterOptions,
            ],
        ];
        $defaultTypeConverterClass = PersistentObjectConverter::class;
        GeneralUtility::addInstance(PropertyMappingConfiguration::class, $this->propertyMappingConfiguration);

        $this->propertyMappingConfiguration->expects($this->once())
            ->method('setTypeConverterOptions')
            ->with(...[$defaultTypeConverterClass, $typeConverterOptions]);

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildSetsSkipUnknownProperties(): void
    {
        $configuration = [];

        $this->propertyMappingConfiguration->expects($this->once())
            ->method('skipUnknownProperties');

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildSetsAllowPropertiesFromConfiguration(): void
    {
        $configuration = [
            'allowProperties' => 'foo,bar',
        ];
        GeneralUtility::addInstance(PropertyMappingConfiguration::class, $this->propertyMappingConfiguration);

        $this->propertyMappingConfiguration->expects($this->once())
            ->method('allowProperties')
            ->with(...['foo', 'bar']);

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildInitiallyDoesNotSetsAllowProperties(): void
    {
        $configuration = [];

        $this->propertyMappingConfiguration->expects($this->never())
            ->method('allowProperties');

        $this->subject->build($configuration);
    }

    #[Test]
    public function getPropertiesInitiallyReturnsEmptyArray(): void
    {
        $configuration = [];
        $expectedResult = [];
        self::assertSame(
            $expectedResult,
            $this->subject->getProperties($configuration)
        );
    }

    #[Test]
    public function getPropertiesInitiallyReturnsPropertiesFromConfiguration(): void
    {
        $configuration = [
            'properties' => [
                'foo' => [],
            ],
        ];
        $expectedResult = [
            'foo' => [],
        ];

        $this->assertEquals(
            $expectedResult,
            $this->subject->getProperties($configuration)
        );
    }

    #[Test]
    public function buildConfiguresAllowedProperties(): void
    {
        $this->subject = $this->getMockBuilder(PropertyMappingConfigurationBuilder::class)
            ->onlyMethods(['configure'])
            ->getMock();
        $configuration = [
            'allowProperties' => 'foo',
            'properties' => [
                'foo' => [

                ],
            ],
        ];
        $this->subject->expects($this->once())
            ->method('configure')
            ->with(...[$configuration, $this->propertyMappingConfiguration]);

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildInitiallyDoesNotAllowAllProperties(): void
    {
        $configuration = [];
        $this->propertyMappingConfiguration->expects($this->never())
            ->method('allowAllProperties');

        $this->subject->build($configuration);
    }

    #[Test]
    public function buildInitiallySetsAllowAllProperties(): void
    {
        $configuration = [
            'allowAllProperties' => 1,
        ];

        $this->propertyMappingConfiguration->expects($this->once())
            ->method('allowAllProperties');

        $this->subject->build($configuration);
    }

    /**
     * Builds a real PropertyMappingConfiguration instead of the mock from setUp()
     */
    private function buildWithoutMock(array $configuration): PropertyMappingConfiguration
    {
        GeneralUtility::purgeInstances();
        // the mock from setUp() is not used
        $this->propertyMappingConfiguration->expects($this->never())->method('setTypeConverterOptions');

        return (new PropertyMappingConfigurationBuilder())->build($configuration);
    }

    #[Test]
    public function buildConfiguresAllowedPropertiesRecursively(): void
    {
        $configuration = [
            'allowProperties' => 'title, category',
            'properties' => [
                'category' => [
                    'allowProperties' => 'title',
                    'typeConverter' => [
                        'options' => [
                            PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED => false,
                        ],
                    ],
                ],
            ],
        ];

        $result = $this->buildWithoutMock($configuration);

        self::assertTrue($result->shouldMap('title'));
        self::assertTrue($result->shouldMap('category'));
        self::assertFalse($result->shouldMap('author'));
        self::assertTrue($result->shouldSkipUnknownProperties());

        $categoryConfiguration = $result->getConfigurationFor('category');
        self::assertTrue($categoryConfiguration->shouldMap('title'));
        self::assertFalse($categoryConfiguration->shouldMap('description'));
        self::assertFalse(
            $categoryConfiguration->getConfigurationValue(
                PersistentObjectConverter::class,
                PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED
            )
        );
        self::assertTrue(
            $categoryConfiguration->getConfigurationValue(
                PersistentObjectConverter::class,
                PersistentObjectConverter::CONFIGURATION_MODIFICATION_ALLOWED
            )
        );
    }

    #[Test]
    public function buildIgnoresConfigurationOfPropertiesThatAreNotAllowed(): void
    {
        $configuration = [
            'allowProperties' => 'title',
            'properties' => [
                'category' => [
                    'allowProperties' => 'title',
                ],
            ],
        ];

        $result = $this->buildWithoutMock($configuration);

        self::assertFalse($result->getConfigurationFor('category')->shouldMap('title'));
    }

    #[Test]
    public function buildConfiguresChildrenUpToMaxItems(): void
    {
        $configuration = [
            'allowProperties' => 'categories',
            'properties' => [
                'categories' => [
                    'allowAllProperties' => 1,
                    'children' => [
                        'maxItems' => 2,
                        'allowProperties' => 'title',
                    ],
                ],
            ],
        ];

        $result = $this->buildWithoutMock($configuration);

        $categories = $result->getConfigurationFor('categories');
        self::assertTrue($categories->shouldMap('anything'));
        foreach (['0', '1', '2'] as $child) {
            $childConfiguration = $categories->getConfigurationFor($child);
            self::assertTrue($childConfiguration->shouldMap('title'), 'child ' . $child . ' maps title');
            self::assertFalse($childConfiguration->shouldMap('description'), 'child ' . $child . ' skips description');
        }
        self::assertFalse($categories->getConfigurationFor('3')->shouldMap('title'));
    }

    #[Test]
    public function buildDoesNotConfigureChildrenWithoutMaxItems(): void
    {
        $configuration = [
            'allowProperties' => 'categories',
            'properties' => [
                'categories' => [
                    'children' => [
                        'allowProperties' => 'title',
                    ],
                ],
            ],
        ];

        $result = $this->buildWithoutMock($configuration);

        self::assertFalse($result->getConfigurationFor('categories')->getConfigurationFor('0')->shouldMap('title'));
    }
}
