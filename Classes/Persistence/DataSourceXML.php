<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

/**
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\IdentifiableTrait;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Resource\ResourceTrait;
use CPSIT\T3importExport\Resource\XmlSchema;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class DataSourceXML
 */
class DataSourceXML implements DataSourceInterface, ConfigurableInterface
{
    use IdentifiableTrait;
    use ConfigurableTrait;
    use ResourceTrait;

    /**
     * Tells if a given configuration is valid
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (empty($configuration)) {
            return false;
        }

        if (isset($configuration['file']) && isset($configuration['url'])) {
            return false;
        }

        if (isset($configuration['url']) && !is_string($configuration['url'])) {
            return false;
        }

        if (isset($configuration['file']) && !is_string($configuration['file'])) {
            return false;
        }

        if (isset($configuration['file']) && empty($this->getAbsoluteFilePath($configuration['file']))) {
            return false;
        }

        if (isset($configuration['url']) && !GeneralUtility::isValidUrl($configuration['url'])) {
            return false;
        }

        if (isset($configuration['expression']) && !is_string($configuration['expression'])) {
            return false;
        }

        return true;
    }

    /**
     * Reads an XML source and translates items into an array of records
     *
     * @param array $configuration Source query configuration
     * @return array Array of records or empty array
     */
    public function getRecords(array $configuration): iterable
    {
        $records = [];

        $resource = $this->loadResource($configuration);

        if (!empty($resource)) {
            // libxml loads no external entities, DTDs or URLs
            $xml = XmlSchema::isolate(
                static fn(): \SimpleXMLElement => new \SimpleXMLElement((string)$resource, LIBXML_NOCDATA | LIBXML_NONET)
            );

            if (isset($configuration['expression'])) {
                $queryResult = $xml->xpath($configuration['expression']);
                if (is_array($queryResult) && count($queryResult) > 0) {
                    foreach ($queryResult as $key => $value) {
                        // convert to real PHP array; idea from soloman at http://www.php.net/manual/en/book.simplexml.php
                        $json = json_encode($value, JSON_THROW_ON_ERROR);
                        $records[$key] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                    }
                }
            }
        }

        return $records;
    }
}
