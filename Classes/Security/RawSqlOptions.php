<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

/*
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

use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;

/**
 * The options of the components of the extension whose strings reach the
 * database as SQL text: not as bound parameter and not as quoted identifier.
 * They are only accepted with `allowRawSql`, see
 * `TableAccessCheck::assertRawSqlAllowed()`.
 *
 * - DataSourceDB: `where` (as string), `join.condition`
 * - LookUpDB: `select.where` (as string), `select.where.AND.condition`,
 *   `select.where.OR.condition`, `select.where.IN.field`,
 *   `select.join.condition`, `select.leftJoin.condition`,
 *   `select.condition.table`
 * - DeleteFromTable: `where`
 * - UpdateTable: `where`
 *
 * An option given as expression (`{expression: ...}`) counts as raw SQL; its
 * value is checked again after it was evaluated.
 */
final class RawSqlOptions
{
    /**
     * @param array<array-key, mixed> $configuration configuration of the component
     * @return array<string, mixed> option path => value of the raw SQL options
     *                              that are set (not empty)
     */
    public static function of(string $className, array $configuration): array
    {
        $options = match (true) {
            is_a($className, DataSourceDB::class, true) => self::ofDataSourceDB($configuration),
            is_a($className, LookUpDB::class, true) => self::ofLookUpDB($configuration),
            is_a($className, DeleteFromTable::class, true),
            is_a($className, UpdateTable::class, true) => ['where' => $configuration['where'] ?? null],
            default => [],
        };

        return array_filter($options, static fn(mixed $value): bool => !empty($value));
    }

    /**
     * @param array<array-key, mixed> $configuration
     * @return array<string, mixed>
     */
    public static function ofDataSourceDB(array $configuration): array
    {
        $options = [];
        $where = $configuration['where'] ?? null;
        // a map is a structured condition of the core, with bound values
        if (!\is_array($where) || self::isExpression($where)) {
            $options['where'] = $where;
        }
        $join = $configuration['join'] ?? null;
        if (\is_array($join)) {
            if (self::isExpression($join)) {
                $options['join'] = $join;
            } else {
                $options['join.condition'] = $join['condition'] ?? null;
            }
        }

        return $options;
    }

    /**
     * @param array<array-key, mixed> $configuration
     * @return array<string, mixed>
     */
    public static function ofLookUpDB(array $configuration): array
    {
        $select = $configuration['select'] ?? null;
        if (!\is_array($select)) {
            return [];
        }
        $options = [];
        $where = $select['where'] ?? null;
        if (\is_array($where)) {
            foreach (['AND', 'OR'] as $operator) {
                $options['select.where.' . $operator . '.condition'] = \is_array($where[$operator] ?? null)
                    ? ($where[$operator]['condition'] ?? null)
                    : null;
            }
            $options['select.where.IN.field'] = \is_array($where['IN'] ?? null) ? ($where['IN']['field'] ?? null) : null;
        } else {
            $options['select.where'] = $where;
        }
        foreach (['join', 'leftJoin'] as $key) {
            $options['select.' . $key . '.condition'] = \is_array($select[$key] ?? null)
                ? ($select[$key]['condition'] ?? null)
                : null;
        }
        // the join of `AbstractTemplateQuery` falls back to `condition.table`
        $condition = $select['condition'] ?? null;
        if (\is_array($condition) && !self::isExpression($condition)) {
            $options['select.condition.table'] = $condition['table'] ?? null;
        } else {
            $options['select.condition'] = $condition;
        }

        return $options;
    }

    /**
     * @param array<array-key, mixed> $value
     */
    private static function isExpression(array $value): bool
    {
        return isset($value['expression']);
    }
}
