<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Initializer;

/***************************************************************
 *  Copyright notice
 *  (c) 2017 Jan-Henrik Hempel <hempel@motor.berlin>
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

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Class UpdateTable
 * Updates records from a database table.
 */
#[AsComponent('initializer.update-table@1')]
class UpdateTable extends AbstractInitializer implements InitializerInterface
{
    use DatabaseTrait;

    public const string KEY_TABLE = 'table';
    public const string KEY_WHERE = 'where';
    public const string KEY_SET_FIELDS = 'setFields';
    public const string KEY_TYPES = 'types';

    /**
     * @param array $records Array with prepared records
     * @throws \Exception
     */
    public function process(array $configuration, array &$records): bool
    {
        if (empty($configuration[static::KEY_WHERE])) {
            // isConfigurationValid() requires a condition
            return false;
        }
        $table = $configuration[static::KEY_TABLE];
        $where = $configuration[static::KEY_WHERE];
        $data = $configuration[static::KEY_SET_FIELDS];
        $types = !empty($configuration[static::KEY_TYPES]) ? $configuration[static::KEY_TYPES] : [];
        $this->assertTablesAllowed((string)$table, $where);

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->update($table);
        $queryBuilder->where($where);
        foreach ($data as $field => $value) {
            // default is string
            $type = match ($types[$field] ?? null) {
                'int' => Connection::PARAM_INT,
                'bool' => Connection::PARAM_BOOL,
                'null' => Connection::PARAM_NULL,
                default => Connection::PARAM_STR,
            };
            $queryBuilder->set($field, $value, true, $type);
        }
        $queryBuilder->executeStatement();

        return true;
    }

    /**
     * Tells whether the given configuration is valid
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (empty($configuration[static::KEY_TABLE])
            || !is_string($configuration[static::KEY_TABLE])
        ) {
            return false;
        }

        if (empty($configuration[static::KEY_WHERE])
            || !is_string($configuration[static::KEY_WHERE])
        ) {
            return false;
        }

        if (empty($configuration[static::KEY_SET_FIELDS])
            || !is_array($configuration[static::KEY_SET_FIELDS])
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
        $tableAccessCheck->assertRawSqlAllowed(['where' => $where], 'The configuration of UpdateTable');
    }
}
