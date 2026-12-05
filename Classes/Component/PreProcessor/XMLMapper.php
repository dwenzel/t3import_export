<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\PreProcessor;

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

use CPSIT\ImportExportCore\Component\PreProcessor\PreProcessorInterface;
use CPSIT\ImportExportCore\Processor\XMLMapperPreProcessor;
use CPSIT\T3importExport\Utility\DeprecationUtility;

/**
 * Class XMLMapper
 * Maps one field of a record to another. Existing fields are overwritten!
 *
 * @deprecated since 4.0, will be removed in 5.0. Use
 * `CPSIT\ImportExportCore\Processor\XMLMapperPreProcessor`, see
 * Documentation/DEPRECATIONS.rst for the differences.
 */
class XMLMapper extends AbstractPreProcessor implements PreProcessorInterface
{
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (!isset($configuration['fields'])) {
            return false;
        }
        if (!is_array($configuration['fields'])) {
            return false;
        }

        foreach ($configuration['fields'] as $field => $value) {
            if (!$this->validateFieldsList($field, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $field
     * @param array|string $value
     * @return bool
     */
    protected function validateFieldsList($field, $value): bool
    {
        if (is_array($value) && isset($value['children'])) {
            foreach ($value['children'] as $subField => $subValue) {
                if (!$this->validateFieldsList($subField, $subValue)) {
                    return false;
                }
            }
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $subField => $subValue) {
                if (!$this->validateFieldsList($subField, $subValue)) {
                    return false;
                }
            }
            return true;
        }
        if (
            $value === '@attribute' ||
            $value === '@cdata' ||
            $value === '@value' ||
            $field === 'mapTo' ||
            $value === '@separateRow'
        ) {
            return true;
        }

        // check for multi/single line statements (Recursion)
        $multiValue = [];
        if (is_string($value)) {
            $multiValue = explode('|', $value);
        }

        if (!empty($multiValue) && is_array($multiValue) && count($multiValue) > 1) {
            foreach ($multiValue as $subValue) {
                if (!$this->validateFieldsList($field, $subValue)) {
                    return false;
                }
            }
            return true;
        }

        return false;
    }

    /**
     * @param array $configuration
     * @param array $record
     * @return bool
     */
    public function process(array $configuration, array &$record): bool
    {
        DeprecationUtility::trigger(
            self::class . ' is deprecated since 4.0. Use ' . XMLMapperPreProcessor::class . '.',
            DeprecationUtility::XML_COMPONENTS_ISSUE_URL
        );

        $fields = $configuration['fields'];
        $record = $this->remapXMLStructure($record, $fields);

        return true;
    }

    /**
     * remove array nodes with an config
     *
     * @return mixed
     */
    protected function remapXMLStructure($fieldArray, $subConfig)
    {
        foreach ($subConfig as $configKey => $value) {
            if (is_array($value) && !empty($fieldArray[$configKey]) && !is_array($fieldArray[$configKey])) {
                $fieldArray[$configKey] = [
                    '@value' => $fieldArray[$configKey],
                ];
            }

            if (is_array($value) && !empty($fieldArray[$configKey]) && is_array($fieldArray[$configKey])) {
                $fieldArray[$configKey] = $this->remapXMLStructure($fieldArray[$configKey], $value);
            }

            if ($configKey === 'children' && is_array($value)) {
                foreach ($fieldArray as $key => $val) {
                    if (is_array($val)) {
                        $fieldArray[$key] = $this->remapXMLStructure($val, $value);
                    }
                }
            }

            $multiValue = [];
            if (is_string($value)) {
                $multiValue = explode('|', $value);
            }

            if (
                !empty($multiValue) &&
                is_array($multiValue) &&
                count($multiValue) > 1 &&
                in_array('@cdata', $multiValue) &&
                in_array('@value', $multiValue)
            ) {
                $fieldArray = $this->mapValueInArray($fieldArray, $configKey);
                $fieldArray = $this->mapCdataInArray($fieldArray, $configKey);
            } elseif ($value === '@attribute') {
                $fieldArray = $this->mapAttributeInArray($fieldArray, $configKey);
            } elseif ($value === '@separateRow' || $configKey === '@separateRow') {
                $fieldArray = $this->mapSeparateRow($fieldArray, $configKey);
            } elseif ($configKey === 'mapTo') {
                $fieldArray = $this->mapMapToInArray($fieldArray, $value);
            } elseif ($value === '@value') {
                $fieldArray = $this->mapValueInArray($fieldArray, $configKey);
            } elseif ($value === '@cdata') {
                $fieldArray = $this->mapCdataInArray($fieldArray, $configKey);
            }
        }
        return $fieldArray;
    }

    /**
     * @return array
     */
    protected function mapMapToInArray($array, $value)
    {
        $array['@mapTo'] = $value;

        return $array;
    }

    /**
     * @return array
     */
    protected function mapSeparateRow($array, $mapKey)
    {
        if (isset($array[$mapKey])) {
            $array[$mapKey]['@separateRow'] = true;
        } elseif ($mapKey === '@separateRow' && is_array($array)) {
            $array[$mapKey] = true;
        }

        return $array;
    }

    /**
     * @return array
     */
    protected function mapValueInArray($array, $mapKey)
    {
        $array['@value'] = $array[$mapKey];
        unset($array[$mapKey]);

        return $array;
    }

    /**
     * @return array
     */
    protected function mapCdataInArray($array, $mapKey)
    {
        if (isset($array[$mapKey]) && !is_array($array[$mapKey])) {
            $array[$mapKey] = [
                '@value' => $array[$mapKey],
                '@cdata' => true,
            ];
        } elseif (isset($array['@value'])) {
            $array['@cdata'] = true;
        }

        return $array;
    }

    /**
     * @return array
     */
    protected function mapAttributeInArray($array, $mapKey)
    {
        if (isset($array[$mapKey])) {
            if (!isset($array['@attribute'])) {
                $array['@attribute'] = [];
            }

            $array['@attribute'][$mapKey] = $array[$mapKey];
            unset($array[$mapKey]);
        }
        return $array;
    }
}
