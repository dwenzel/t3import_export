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
use CPSIT\ImportExportCore\Domain\Model\DataStreamInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\T3importExport\Property\PropertyMappingConfigurationBuilder;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\MappingConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\TargetClassConfigurationValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Extbase\Property\PropertyMappingConfiguration;
use TYPO3\CMS\Extbase\Property\TypeConverter\PersistentObjectConverter;
use XMLWriter;

/**
 * Class ArrayToXMLStream
 */
#[AsComponent('converter.xml-stream@1')]
class ArrayToXMLStream extends AbstractConverter implements ConverterInterface
{
    final public const string DEFAULT_NODE_NAME = 'row';
    final public const string XML_CONFIG_NODE_KEY = 'nodeName';
    final public const string XML_CONFIG_FIELD_KEY = 'fields';

    final public const string XML_CONFIG_FIELD_ATTR = '@attribute';
    final public const string XML_CONFIG_FIELD_MAP = '@mapTo';
    final public const string XML_CONFIG_FIELD_VALUE = '@value';
    final public const string XML_CONFIG_FIELD_CDATA = '@cdata';
    final public const string XML_CONFIG_FIELD_SEPARATE_ROW = '@separateRow';

    private const string UNUSED_INJECTIONS_ISSUE_URL = 'https://github.com/dwenzel/t3import_export/issues/240';

    /**
     * @deprecated since 4.2, will be removed in 5.0, not used
     * @var PropertyMapper
     */
    protected $propertyMapper;

    /**
     * @deprecated since 4.2, will be removed in 5.0, not used
     * @var PropertyMappingConfiguration
     */
    protected $propertyMappingConfiguration;

    /**
     * @deprecated since 4.2, will be removed in 5.0, not used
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

    /**
     * injects the property mapper
     *
     * @deprecated since 4.2, will be removed in 5.0. The property mapper is
     * not used. The container still calls this method, therefore it does not
     * write to the deprecation log.
     */
    public function injectPropertyMapper(PropertyMapper $propertyMapper)
    {
        $this->propertyMapper = $propertyMapper;
    }

    /**
     * injects the property mapping configuration builder
     *
     * @deprecated since 4.2, will be removed in 5.0. The builder is only used
     * by the deprecated method getMappingConfiguration(). The container still
     * calls this method, therefore it does not write to the deprecation log.
     */
    public function injectPropertyMappingConfigurationBuilder(
        PropertyMappingConfigurationBuilder $propertyMappingConfigurationBuilder
    ) {
        $this->propertyMappingConfigurationBuilder = $propertyMappingConfigurationBuilder;
    }

    /**
     * injects the TargetClassConfigurationValidator
     */
    public function injectTargetClassConfigurationValidator(TargetClassConfigurationValidator $validator)
    {
        $this->targetClassConfigurationValidator = $validator;
    }

    /**
     * injects the MappingConfigurationValidator
     */
    public function injectMappingConfigurationValidator(MappingConfigurationValidator $validator)
    {
        $this->mappingConfigurationValidator = $validator;
    }

    /**
     * Converts the record
     */
    public function convert(array &$record, array $configuration): mixed
    {
        // setup config
        $rootEnclosure = $this->getRootEnclosureConfiguration($configuration);
        $fieldsConfig = $this->getFieldsConfiguration($configuration);
        // build xml node buffer
        $buffer = $this->generateXMLStream($record, $rootEnclosure, $fieldsConfig);

        // fetch target class (DataStream) if not set return xml buffer instead
        $result = GeneralUtility::makeInstance($configuration['targetClass']);
        if ($result instanceof DataStreamInterface) {
            $stream = $result->getStream();
            $stream->write($buffer);
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
        } else {
            $result = $buffer;
        }
        return $result;
    }

    /**
     * @param array $configuration
     * @return string
     */
    private function getRootEnclosureConfiguration($configuration, $default = self::DEFAULT_NODE_NAME)
    {
        if (isset($configuration) && isset($configuration[static::XML_CONFIG_NODE_KEY])) {
            $default = $configuration[static::XML_CONFIG_NODE_KEY];
        }
        return $default;
    }

    /**
     * @param array $configuration
     * @return array
     */
    private function getFieldsConfiguration(array $configuration = []): array
    {
        $fieldsConfiguration = [];
        if (isset($configuration[static::XML_CONFIG_FIELD_KEY])) {
            $fieldsConfiguration = $configuration[static::XML_CONFIG_FIELD_KEY];
        }
        return $fieldsConfiguration;
    }

    /**
     * @param array $data
     * @param $enclosure
     * @param array|null $fieldsConfig
     * @return string
     */
    protected function generateXMLStream(array $data, $enclosure, ?array $fieldsConfig = null)
    {
        // init xmlBuilder (XMLWriter)
        $xml = new \XMLWriter();
        $xml->openMemory();

        if (isset($data[static::XML_CONFIG_FIELD_MAP])) {
            $enclosure = $data[static::XML_CONFIG_FIELD_MAP];
            unset($data[static::XML_CONFIG_FIELD_MAP]);
        }

        $xml->startElement($enclosure);

        if (!empty($data[static::XML_CONFIG_FIELD_ATTR])) {
            $this->writeAttributes($xml, $data[static::XML_CONFIG_FIELD_ATTR]);
            unset($data[static::XML_CONFIG_FIELD_ATTR]);
        }

        foreach ($data as $key => $sub) {
            $nodeConfig = null;
            if (isset($fieldsConfig[$key])) {
                $nodeConfig = $fieldsConfig[$key];
            }
            $this->xmlRecursive($xml, $key, $sub, $nodeConfig);
        }
        $xml->endElement();

        $buffer = $xml->outputMemory();
        unset($xml);

        return $buffer;
    }

    private function writeAttributes(\XMLWriter $xml, $attributes)
    {
        foreach ($attributes as $name => $value) {
            $xml->writeAttribute($name, $this->toText($value));
        }
    }

    /**
     * Converts a scalar value (e.g. an integer or a float) into text for
     * the XML writer. Like in isValueEmpty(), PHP's string conversion is
     * used, so true becomes '1' and false ''.
     */
    private function toText(mixed $value): string
    {
        return (string)$value;
    }

    private function xmlRecursive(\XMLWriter $xml, $key, $value, $subFieldConfig = null)
    {
        if (is_array($value) && isset($value[static::XML_CONFIG_FIELD_MAP])) {
            $key = $value[static::XML_CONFIG_FIELD_MAP];
            unset($value[static::XML_CONFIG_FIELD_MAP]);
        }

        // if key not set and @mapTo not exist use default node name
        if (!is_string($key)) {
            $key = static::DEFAULT_NODE_NAME;
        }

        if ($this->isValueEmpty($value)) {
            return;
        }

        $asSeparateRowKey = false;
        if (!is_object($value) && isset($value[static::XML_CONFIG_FIELD_SEPARATE_ROW])) {
            unset($value[static::XML_CONFIG_FIELD_SEPARATE_ROW]);
            $asSeparateRowKey = true;
        }
        if (!$asSeparateRowKey) {
            $xml->startElement($key);
        }

        if (is_array($value) && isset($value[static::XML_CONFIG_FIELD_ATTR])) {
            if (!$this->isValueEmpty($value[static::XML_CONFIG_FIELD_ATTR])) {
                $this->writeAttributes($xml, $value[static::XML_CONFIG_FIELD_ATTR]);
            }
            unset($value[static::XML_CONFIG_FIELD_ATTR]);
        }

        if (is_array($value) && isset($value[static::XML_CONFIG_FIELD_VALUE])) {
            if (isset($value[static::XML_CONFIG_FIELD_CDATA])) {
                $xml->writeCdata(self::escapeCdata($this->toText($value[static::XML_CONFIG_FIELD_VALUE])));
            } elseif (!$this->isValueEmpty($value[static::XML_CONFIG_FIELD_VALUE])) {
                $xml->text($this->toText($value[static::XML_CONFIG_FIELD_VALUE]));
            }
            unset($value[static::XML_CONFIG_FIELD_VALUE]);
            unset($value[static::XML_CONFIG_FIELD_CDATA]);
        }

        if (is_array($value)) {
            foreach ($value as $subKey => $subValue) {
                if ($asSeparateRowKey) {
                    $subKey = $key;
                }
                $this->xmlRecursive($xml, $subKey, $subValue);
            }
        } elseif (!is_object($value) && !$this->isValueEmpty($value)) {
            $xml->text($this->toText($value));
        }
        if (!$asSeparateRowKey) {
            $xml->endElement();
        }
    }

    /**
     * Checks if a value is empty. Unlike PHP's empty(), 0 and '0' are
     * not empty.
     *
     * null => true
     * '' => true
     * [] => true
     * false => true (its string value is '')
     * ' ' => false
     * '1' => false
     * 'asd' => false
     * 0 => false
     * '0' => false
     * true => false
     * objects => false
     *
     * @return bool
     */
    public function isValueEmpty($value)
    {
        if ($value === null) {
            return true;
        }

        if (is_object($value)) {
            return false;
        }

        if (is_array($value)) {
            return empty($value);
        }

        return !((string)$value !== '');
    }

    /**
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        return
            $this->targetClassConfigurationValidator->isValid($configuration) &&
            $this->mappingConfigurationValidator->isValid($configuration)
        ;
    }

    /**
     * @deprecated since 4.2, will be removed in 5.0. The converter does not
     * use a property mapping configuration.
     * @param array|null $configuration Configuration array of the component
     * @return PropertyMappingConfiguration
     */
    public function getMappingConfiguration($configuration = null)
    {
        DeprecationUtility::trigger(
            'ArrayToXMLStream::getMappingConfiguration() is deprecated since 4.2 and will be removed in 5.0. The converter does not use a property mapping configuration.',
            self::UNUSED_INJECTIONS_ISSUE_URL
        );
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
     * @deprecated since 4.2, will be removed in 5.0, not used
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
     * Splits the end marker `]]>` of a CDATA section, so that the text cannot
     * end the section: `a]]>b` is written as `<![CDATA[a]]]]><![CDATA[>b]]>`
     */
    private static function escapeCdata(string $text): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', $text);
    }
}
