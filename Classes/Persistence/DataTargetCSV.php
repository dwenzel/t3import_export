<?php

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

use CPSIT\T3importExport\ConfigurableInterface;
use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\IdentifiableTrait;
use CPSIT\T3importExport\Messaging\MessageContainer;
use CPSIT\T3importExport\Resource\ResourceTrait;
use CPSIT\T3importExport\Resource\FileTargetGuardTrait;
use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Validation\Configuration\ConfigurationValidatorInterface;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Utility\File\BasicFileUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class DataSourceCSV
 */
class DataTargetCSV implements DataTargetInterface, ConfigurableInterface
{
    use IdentifiableTrait, ConfigurableTrait, ResourceTrait, FileTargetGuardTrait;

    /**
     * @deprecated since 2.0.7, not used. Temporary export files are written
     * into the directory of `TemporaryFileDirectory` below the var directory.
     */
    final public const TEMP_DIRECTORY = 'typo3temp/tx_importexport_';

    protected static $characterProperties = ['delimiter', 'enclosure', 'escape'];


    /**
     * Tells if a given configuration is valid
     *
     * @param array $configuration
     * @return bool
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (isset($configuration['fields'])) {
            if (!is_string($configuration['fields']) || empty($configuration['fields'])) {
                return false;
            }
        }

        foreach (self::$characterProperties as $property) {
            if (isset($configuration[$property])) {
                $value = $configuration[$property];
                if (
                    !is_string($value)
                    || empty($value)
                    || strlen($value) != 1
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param $result
     * @param array|null $configuration
     * @return array|array[]|mixed
     * @throws InvalidArgumentException if the file cannot be written there (see FileTargetGuard)
     */
    public function persistAll($result = null, array $configuration = null)
    {
        if (empty($result)) {
            return false;
        }


        $delimiter = ',';
        $enclosure = "\"";
        $escape = '\\';

        if (isset($configuration['delimiter'])) {
            $delimiter = $configuration['delimiter'];
        }
        if (isset($configuration['enclosure'])) {
            $enclosure = $configuration['enclosure'];
        }
        if (isset($configuration['escape'])) {
            $escape = $configuration['escape'];
        }

        /** @var  \CPSIT\T3importExport\Domain\Model\TaskResult $result */
        if ($result instanceof TaskResult) {
            $records = $result->toArray();
        }

        $result->rewind();
        $fields = array_keys($result->current());

        $absFileName = $this->getFileTargetGuard()->resolveDataFile((string)($configuration['file'] ?? ''));
        touch($absFileName);

        $output = fopen($absFileName, 'r+');
        if (!$output) {
            throw new FileOperationErrorException(
                'can\'t create new temp file: \''. $absFileName .'\''
            );

        }
        fputs($output, $bom =( chr(0xEF) . chr(0xBB) . chr(0xBF) ));
        if (isset($configuration['fields'])) {
            $fields = GeneralUtility::trimExplode(',', $configuration['fields'], true);
            fputcsv($output, $fields, $delimiter, $enclosure, $escape);
        }

        foreach ($result as $record) {
            $row = array_intersect_key($record, array_flip($fields));
            fputcsv($output, $row, $delimiter, $enclosure, $escape);
        }

        fclose($output);

        return $records;
    }

    public function persist($result = null, array $configuration = null)
    {
        // do nothing
    }
}
