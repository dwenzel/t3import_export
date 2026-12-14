<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Converter;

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
use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Converter\ConverterInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;

/**
 * Class ArrayToDomainObject
 */
#[AsComponent('converter.domain-object@1')]
class ArrayToDomainObject extends AbstractConverter implements ConverterInterface
{
    /**
     * @var PropertyMapper
     */
    protected $propertyMapper;
    /**
     * @var PropertyMappingConfiguration
     */
    protected $propertyMappingConfiguration;
    /**
     * @var PropertyMappingConfigurationBuilder
     */
    protected $propertyMappingConfigurationBuilder;
    /**
     * @var TargetClassConfigurationValidator
     */
    protected $targetClassConfigurationValidator;
    /**
     * @var MappingConfigurationValidator
     */
    protected $mappingConfigurationValidator;

    public function __construct(
        ?PropertyMapper $propertyMapper = null,
        ?PropertyMappingConfigurationBuilder $propertyMappingConfigurationBuilder = null,
        ?TargetClassConfigurationValidator $targetClassConfigurationValidator = null,
        ?MappingConfigurationValidator $mappingConfigurationValidator = null
    ) {
        $this->propertyMapper = $propertyMapper ?? GeneralUtility::makeInstance(PropertyMapper::class);
        $this->propertyMappingConfigurationBuilder = $propertyMappingConfigurationBuilder ??
            GeneralUtility::makeInstance(PropertyMappingConfigurationBuilder::class);
        $this->targetClassConfigurationValidator = $targetClassConfigurationValidator ??
            GeneralUtility::makeInstance(TargetClassConfigurationValidator::class);
        $this->mappingConfigurationValidator = $mappingConfigurationValidator ??
            GeneralUtility::makeInstance(MappingConfigurationValidator::class);
    }

    /**
     * Converts the record
     */
    public function convert(array &$record, array $configuration): mixed
    {
        $mappingConfiguration = $configuration;
        unset($mappingConfiguration['targetClass'], $mappingConfiguration['ignoreIdentity']);
        $source = $record;
        if (!empty($configuration['ignoreIdentity'])) {
            // option ignoreIdentity: a new object is created; `__identity` of
            // related objects is kept
            unset($source['__identity']);
        }
        $this->deprecateChildAtMaxItems($source, $mappingConfiguration);
        $mappingConfiguration = $this->getMappingConfiguration($mappingConfiguration);
        $this->assertClassAllowed((string)$configuration['targetClass']);
        $object = $this->propertyMapper->convert(
            $source,
            $configuration['targetClass'],
            $mappingConfiguration
        );
        if (\is_object($object)) {
            // related objects that the property mapper created or loaded
            $this->assertObjectGraphAllowed($object);
        }

        return $object;
    }

    /**
     * Refuses a class that Extbase maps to a protected table, see `TableAccessCheck`
     */
    private function assertClassAllowed(string $className): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertClassAllowed($className);
    }

    /**
     * Refuses an object whose class, or the class of a related object, Extbase
     * maps to a protected table, see `TableAccessCheck`
     */
    private function assertObjectGraphAllowed(object $object): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertObjectGraphAllowed($object);
    }

    /**
     * @param array|null $configuration Configuration array of the component
     * @return PropertyMappingConfiguration
     */
    public function getMappingConfiguration($configuration = null)
    {
        if ($this->propertyMappingConfiguration instanceof PropertyMappingConfiguration) {
            return $this->propertyMappingConfiguration;
        }

        if (empty($configuration)) {
            $propertyMappingConfiguration = $this->getDefaultMappingConfiguration();
        } else {
            $propertyMappingConfiguration = $this->propertyMappingConfigurationBuilder
                ->build($configuration);
        }
        $this->propertyMappingConfiguration = $propertyMappingConfiguration;

        return $propertyMappingConfiguration;
    }

    /**
     * `children.maxItems` configures the children with the indexes 0 to
     * maxItems, i.e. maxItems + 1 children. 5.0 will configure exactly
     * maxItems children. Triggers a deprecation only for the case that
     * changes: a record has a child at index maxItems with properties (not
     * only `__identity`) of a property that the builder configures (listed
     * in `allowProperties`).
     *
     * @param array<mixed> $record
     * @param array<mixed> $configuration
     */
    private function deprecateChildAtMaxItems(array $record, array $configuration): void
    {
        if (!isset($configuration['properties']) || !is_array($configuration['properties'])) {
            return;
        }
        $allowedProperties = PropertyMappingConfigurationBuilder::parseAllowedProperties($configuration);
        foreach ($configuration['properties'] as $propertyName => $propertyConfiguration) {
            if (!in_array($propertyName, $allowedProperties)
                || !is_array($propertyConfiguration)
                || !is_array($record[$propertyName] ?? null)
            ) {
                continue;
            }
            $value = $record[$propertyName];
            $this->deprecateChildAtMaxItems($value, $propertyConfiguration);

            $children = $propertyConfiguration['children'] ?? null;
            if (!is_array($children) || !isset($children['maxItems'])) {
                continue;
            }
            $child = $value[(int)$children['maxItems']] ?? null;
            if (is_array($child) && array_diff(array_keys($child), ['__identity']) !== []) {
                DeprecationUtility::trigger(
                    'children.maxItems of the property mapping configures maxItems + 1 children'
                    . ' (indexes 0 to maxItems), and a record has a child at index maxItems.'
                    . ' 5.0 will configure exactly maxItems children: set maxItems to the highest'
                    . ' number of children.',
                    DeprecationUtility::MAX_ITEMS_ISSUE_URL
                );
            }
            foreach ($value as $child) {
                if (is_array($child)) {
                    $this->deprecateChildAtMaxItems($child, $children);
                }
            }
        }
    }

    public function setPropertyMappingConfiguration(PropertyMappingConfiguration $propertyMappingConfiguration): void
    {
        $this->propertyMappingConfiguration = $propertyMappingConfiguration;
    }

    /**
     * @return PropertyMappingConfiguration
     */
    protected function getDefaultMappingConfiguration()
    {
        /** @var PropertyMappingConfiguration $propertyMappingConfiguration */
        $propertyMappingConfiguration = GeneralUtility::makeInstance(
            PropertyMappingConfiguration::class
        );
        $propertyMappingConfiguration->setTypeConverterOptions(
            PersistentObjectConverter::class,
            [
                PersistentObjectConverter::CONFIGURATION_CREATION_ALLOWED => true,
                PersistentObjectConverter::CONFIGURATION_MODIFICATION_ALLOWED => true,
            ]
        )->skipUnknownProperties();

        return $propertyMappingConfiguration;
    }

    /**
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (isset($configuration['ignoreIdentity']) && !\is_scalar($configuration['ignoreIdentity'])) {
            return false;
        }

        return
            $this->targetClassConfigurationValidator->isValid($configuration)
            && $this->mappingConfigurationValidator->isValid($configuration)
        ;
    }
}
