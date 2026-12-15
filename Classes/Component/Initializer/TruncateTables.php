<?php

namespace CPSIT\T3importExport\Component\Initializer;

use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\DatabaseTrait;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\DatabaseConnection;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\InvalidConfigurationException;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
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
 * Class TruncateTables
 * truncates given tables either from default database or a
 * database registered with DatabaseConnectionService by identifier
 *
 * @package CPSIT\T3importExport\Component\Initializer
 */
class TruncateTables extends AbstractInitializer implements InitializerInterface
{
    use ConfigurableTrait,
        DatabaseTrait;

    public const KEY_TABLES = 'tables';
    public const DELIMITER = ',';

    /**
     * @param array $configuration
     * @param array $records Array with prepared records
     * @return bool
     */
    public function process(array $configuration, array &$records): bool
    {
        if (isset($configuration[static::KEY_TABLES])) {
            $tables = GeneralUtility::trimExplode(
                ',',
                $configuration[static::KEY_TABLES],
                true
            );
            if ((bool)$tables) {
                // all tables are checked before the first one is truncated
                foreach ($tables as $table) {
                    $this->assertTableAllowed($table);
                }
                foreach ($tables as $table) {
                    $this->connectionPool->getConnectionForTable($table)
                        ->truncate($table);
                }
            }
        }

        return true;
    }

    /**
     * Tells whether the given configuration is valid
     *
     * @param array $configuration
     * @return bool
     */
    public function isConfigurationValid(array $configuration): bool
    {
        return (!empty($configuration[static::KEY_TABLES])
            && is_string($configuration[static::KEY_TABLES]));
    }

    /**
     * @see TableAccessCheck
     * @throws InvalidConfigurationException if the table is protected
     */
    private function assertTableAllowed(string $table): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($table);
    }
}
