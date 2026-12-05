<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Property;

use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;

/**
 * Builds real PropertyMappingConfiguration objects
 */
class PropertyMappingConfigurationBuilderBuildTest extends TestCase
{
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

        $result = (new PropertyMappingConfigurationBuilder())->build($configuration);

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

        $result = (new PropertyMappingConfigurationBuilder())->build($configuration);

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

        $result = (new PropertyMappingConfigurationBuilder())->build($configuration);

        $categories = $result->getConfigurationFor('categories');
        self::assertTrue($categories->shouldMap('anything'));
        foreach (['0', '1'] as $child) {
            $childConfiguration = $categories->getConfigurationFor($child);
            self::assertTrue($childConfiguration->shouldMap('title'), 'child ' . $child . ' maps title');
            self::assertFalse($childConfiguration->shouldMap('description'), 'child ' . $child . ' skips description');
        }
        // maxItems is the number of children, so the child with index 2 is not configured
        self::assertFalse($categories->getConfigurationFor('2')->shouldMap('title'));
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

        $result = (new PropertyMappingConfigurationBuilder())->build($configuration);

        self::assertFalse($result->getConfigurationFor('categories')->getConfigurationFor('0')->shouldMap('title'));
    }
}
