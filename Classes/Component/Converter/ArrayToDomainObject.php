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
use CPSIT\ImportExportCore\Component\Converter\ConverterInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;

/**
 * Class ArrayToDomainObject
 */
class ArrayToDomainObject extends AbstractConverter implements ConverterInterface
{
    public const IDENTITY_FIELD = '__identity';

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
     *
     * With the option `ignoreIdentity`, the key `__identity` of the record is
     * not passed to the property mapper: a new object is created, no existing
     * object is loaded and changed. Keys `__identity` of nested properties
     * are passed on.
     */
    public function convert(array &$record, array $configuration): mixed
    {
        $domainObjectTableCheck = GeneralUtility::makeInstance(DomainObjectTableCheck::class);
        $domainObjectTableCheck->assertClassAllowed((string)$configuration['targetClass']);
        $mappingConfiguration = $configuration;
        unset($mappingConfiguration['targetClass'], $mappingConfiguration['ignoreIdentity']);
        $mappingConfiguration = $this->getMappingConfiguration($mappingConfiguration);
        $source = $record;
        if (!empty($configuration['ignoreIdentity'])) {
            unset($source[self::IDENTITY_FIELD]);
        }
        // child objects are loaded or created by the property mapper: check
        // the tables of the properties in the record before mapping
        foreach ($this->getRecordPropertyPaths($source, '') as $propertyPath) {
            $domainObjectTableCheck->assertPropertyPathAllowed((string)$configuration['targetClass'], $propertyPath);
        }
        $object = $this->propertyMapper->convert(
            $source,
            $configuration['targetClass'],
            $mappingConfiguration
        );
        // related objects must not be mapped to a protected table either
        $domainObjectTableCheck->assertObjectAllowed($object);

        return $object;
    }

    /**
     * @param array|null $configuration Configuration array from TypoScript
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
        return
            $this->targetClassConfigurationValidator->isValid($configuration)
            && $this->mappingConfigurationValidator->isValid($configuration)
        ;
    }

    /**
     * Property paths of the keys of a record (`author`, `author.groups`);
     * numeric keys (lists of children) and `__identity` are not part of a path
     *
     * @return list<string>
     */
    private function getRecordPropertyPaths(array $data, string $prefix): array
    {
        $paths = [];
        foreach ($data as $key => $value) {
            if ($key === self::IDENTITY_FIELD) {
                continue;
            }
            $path = $prefix;
            if (!is_int($key)) {
                $path = $prefix === '' ? $key : $prefix . '.' . $key;
                $paths[] = $path;
            }
            if (is_array($value)) {
                $paths = [...$paths, ...$this->getRecordPropertyPaths($value, $path)];
            }
        }

        return array_values(array_unique($paths));
    }
}
