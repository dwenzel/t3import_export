<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\PostProcessor;

/***************************************************************
 *  Copyright notice
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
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
use CPSIT\ImportExportCore\Component\PostProcessor\PostProcessorInterface;
use CPSIT\ImportExportCore\Dbal\LookupPreProcessor;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\T3importExport\DatabaseTrait;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\SetL10nParentConfigurationValidator;
use Doctrine\DBAL\Exception;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sets the localization parent (and optionally the translation source)
 * of a converted record (an array) by looking up the parent row in the
 * configured parent table.
 *
 * @deprecated since 4.5, will be removed in 5.0. Use the pre-processor
 * `processor.lookup@1` (`CPSIT\ImportExportCore\Dbal\LookupPreProcessor`),
 * see Documentation/Components/PostProcessors/SetL10nParent.rst for the
 * migration.
 */
#[AsComponent('post-processor.l10n-parent@1', deprecated: 'processor.lookup@1')]
class SetL10nParent extends AbstractPostProcessor implements PostProcessorInterface
{
    use DatabaseTrait;

    /**
     * Written if the TCA of the parent table defines no `transOrigPointerField`
     */
    private const DEFAULT_PARENT_FIELD = 'l10n_parent';

    /**
     * Written (with `setL10nSource`) if the TCA of the parent table defines no `translationSource`
     */
    private const DEFAULT_SOURCE_FIELD = 'l10n_source';

    public function __construct(
        protected ConnectionPool $connectionPool,
        protected DatabaseConnectionService $connectionService,
        protected SetL10nParentConfigurationValidator $configurationValidator
    ) {}

    /**
     * Tells whether a given configuration is valid
     *
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        return $this->configurationValidator->isValid($configuration);
    }

    /**
     * Looks up the localization parent of the converted record in
     * `parent.table` and writes its identity to the localization parent
     * field (and the translation source field with `setL10nSource`).
     * Returns false if the match value is empty or no parent is found.
     *
     * @param array $configuration
     * @param mixed $convertedRecord
     * @param array $record
     * @return bool
     * @throws Exception
     */
    public function process(array $configuration, mixed &$convertedRecord, array &$record): bool
    {
        DeprecationUtility::trigger(
            self::class . ' is deprecated since 4.5. Use processor.lookup@1 (' . LookupPreProcessor::class . ').',
            DeprecationUtility::LOOKUP_ISSUE_URL
        );

        $subjectParentField = $configuration['subject']['parentField'];

        if (empty($convertedRecord[$subjectParentField])) {
            return false;
        }
        $subjectParentId = $convertedRecord[$subjectParentField];

        $matchValue = $subjectParentId;
        if (!empty($configuration['parent']['prefix'])
            && is_string($configuration['parent']['prefix'])
        ) {
            $matchValue = $configuration['parent']['prefix'] . $matchValue;
        }

        $parentIdentityField = empty($configuration['parent']['identityField']) ? 'uid' : $configuration['parent']['identityField'];
        $parentMatchField = $configuration['parent']['matchField'];
        $parentTable = $configuration['parent']['table'];
        $this->assertTableAllowed((string)$parentTable);
        $queryBuilder = $this->connectionPool->getConnectionForTable($parentTable)
            ->createQueryBuilder();

        $matchValueType = Connection::PARAM_STR;
        if (is_int($matchValue)) {
            $matchValueType = Connection::PARAM_INT;
        }

        $result = $queryBuilder->select($parentIdentityField)
            ->from($parentTable)
            ->where(
                $queryBuilder->expr()
                    ->eq(
                        $parentMatchField,
                        $queryBuilder->createNamedParameter($matchValue, $matchValueType)
                    )
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        if (empty($result)) {
            return false;
        }

        $convertedRecord[$this->getTranslationFieldName($parentTable, 'transOrigPointerField', self::DEFAULT_PARENT_FIELD)] = $result[$parentIdentityField];

        if (!empty($configuration['setL10nSource'])) {
            $convertedRecord[$this->getTranslationFieldName($parentTable, 'translationSource', self::DEFAULT_SOURCE_FIELD)] = $result[$parentIdentityField];
        }

        return true;
    }

    /**
     * Returns the field name from `ctrl` of the TCA of the given table,
     * or the default if the TCA does not define it.
     */
    protected function getTranslationFieldName(string $table, string $ctrlKey, string $default): string
    {
        $fieldName = $GLOBALS['TCA'][$table]['ctrl'][$ctrlKey] ?? null;

        return is_string($fieldName) && $fieldName !== '' ? $fieldName : $default;
    }

    /**
     * @throws InvalidConfigurationException if the table is protected, see `TableAccessCheck`
     */
    private function assertTableAllowed(string $table): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($table);
    }
}
