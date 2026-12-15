<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Initializer;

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

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class DeleteFromTable
 * Deletes records from a given table either from default database or a
 * database registered with DatabaseConnectionService by identifier.
 * Records to delete are determined by a where clause
 */
#[AsComponent('initializer.delete-from-table@1')]
class DeleteFromTable extends AbstractInitializer implements InitializerInterface
{
    use DatabaseTrait;

    /**
     * @param array $records Array with prepared records
     */
    public function process(array $configuration, array &$records): bool
    {
        $table = $configuration['table'];
        $where = $configuration['where'];
        $this->assertTablesAllowed((string)$table, $where);
        $this->connectionPool->getConnectionForTable($table)
            ->createQueryBuilder()
            ->delete($table)
            ->where($where)
            ->executeStatement();

        return true;
    }

    /**
     * Tells whether the given configuration is valid
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (!isset($configuration['table'])
            || !is_string($configuration['table'])
        ) {
            return false;
        }

        if (!isset($configuration['where'])
            || !is_string($configuration['where'])
        ) {
            return false;
        }

        return true;
    }

    /**
     * Refuses a protected table in `table` and in the SQL of `where`, see
     * `TableAccessCheck`
     *
     * @throws InvalidConfigurationException
     */
    private function assertTablesAllowed(string $table, mixed $where): void
    {
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        $tableAccessCheck->assertAllowed($table);
        $tableAccessCheck->assertConfigurationAllowed($where, 'The condition "where"');
        $tableAccessCheck->assertRawSqlAllowed(['where' => $where], 'The configuration of DeleteFromTable');
    }
}
