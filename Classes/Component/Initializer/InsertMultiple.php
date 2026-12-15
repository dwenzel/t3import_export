<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Initializer;

/**
 * This file is part of the TYPO3 CMS project.
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\LoggingInterface;
use CPSIT\ImportExportCore\LoggingTrait;
use CPSIT\T3importExport\Component\AbstractComponent;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class InsertMultiple
 * Inserts predefined rows into a table
 *
 * Each row is a comma separated list of values. Values can therefore not
 * contain a comma.
 */
#[AsComponent('initializer.insert-multiple@1')]
class InsertMultiple extends AbstractComponent implements InitializerInterface, LoggingInterface
{
    use DatabaseTrait;
    use LoggingTrait;

    final public const int ERROR_INSERT_FAILED = 1_796_461_767;

    /**
     * Error by id
     * <unique id> => ['title', 'message']
     */
    final public const array ERROR_CODES = [
        self::ERROR_INSERT_FAILED => ['Insert failed', 'Rows could not be inserted into table %s: %s'],
    ];

    /**
     * Tells whether the given configuration is valid
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (!(isset($configuration['table']) && is_string($configuration['table']))) {
            return false;
        }
        if (!(isset($configuration['fields']) && is_string($configuration['fields']))) {
            return false;
        }
        if (!(isset($configuration['rows']) && is_array($configuration['rows']))) {
            return false;
        }

        return true;
    }

    public function process(array $configuration, array &$records): bool
    {
        $table = $configuration['table'];
        $this->assertTableAllowed((string)$table);
        $fields = GeneralUtility::trimExplode(',', $configuration['fields'], true);
        $values = [];
        foreach ($configuration['rows'] as $row) {
            $values[] = GeneralUtility::trimExplode(',', $row, true);
        }
        try {
            $this->connectionPool->getConnectionForTable($table)
                ->bulkInsert($table, $values, $fields);
        } catch (\Exception $exception) {
            $this->logError(self::ERROR_INSERT_FAILED, [$table, $exception->getMessage()]);

            return false;
        }

        return true;
    }

    /**
     * @throws InvalidConfigurationException if the table is protected, see `TableAccessCheck`
     */
    private function assertTableAllowed(string $table): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($table);
    }
}
