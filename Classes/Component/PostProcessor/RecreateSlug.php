<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\PostProcessor;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\PostProcessor\PostProcessorInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Utility\TcaUtility;
use TYPO3\CMS\Core\DataHandling\Model\RecordState;
use TYPO3\CMS\Core\DataHandling\Model\RecordStateFactory;
use TYPO3\CMS\Core\DataHandling\SlugHelper;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Class RecreateSlug
 * Generates a slug for a given record.
 */
#[AsComponent('post-processor.recreate-slug@1')]
class RecreateSlug extends AbstractPostProcessor implements PostProcessorInterface
{
    public const string KEY_TABLE_NAME = 'tableName';
    public const string KEY_SLUG_FIELD = 'slugField';
    public const string KEY_SITE_ID = 'siteId';

    public const string DEFAULT_TABLE_NAME = 'pages';
    public const string DEFAULT_SLUG_FIELD = 'slug';
    public const int DEFAULT_SITE_ID = 1;

    public function __construct() {}

    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (!empty($configuration[self::KEY_TABLE_NAME])
            && !is_string($configuration[self::KEY_TABLE_NAME])) {
            return false;
        }
        if (!empty($configuration[self::KEY_SLUG_FIELD])
            && !is_string($configuration[self::KEY_SLUG_FIELD])) {
            return false;
        }
        if (!empty($configuration[self::KEY_SITE_ID])
            && !MathUtility::canBeInterpretedAsInteger($configuration[self::KEY_SITE_ID])) {
            return false;
        }

        return true;
    }

    /**
     * @param array $configuration
     * @param mixed $convertedRecord
     * @param array $record
     * @return true
     */
    public function process(array $configuration, mixed &$convertedRecord, array &$record): bool
    {
        $tableName = $configuration[self::KEY_TABLE_NAME] ?? self::DEFAULT_TABLE_NAME;
        $slugField = $configuration[self::KEY_SLUG_FIELD] ?? self::DEFAULT_SLUG_FIELD;
        $siteId = $configuration[self::KEY_SITE_ID] ?? self::DEFAULT_SITE_ID;
        $this->assertTableAllowed((string)$tableName);

        $convertedRecord[$slugField] = $this->recreateSlug($convertedRecord, $tableName, $slugField);

        return true;
    }

    /**
     * @throws SiteNotFoundException
     */
    public function recreateSlug(array $row, string $tableName, $slugField): string
    {
        $fieldConfig = TcaUtility::getTcaOfField($slugField, $tableName)['config'];

        $slugHelper = GeneralUtility::makeInstance(
            SlugHelper::class,
            $tableName,
            $slugField,
            $fieldConfig
        );
        $slug = $slugHelper->generate($row, $row['pid']);
        $recordState = $this->getRecordState($row, $tableName);
        return $slugHelper->buildSlugForUniqueInSite($slug, $recordState);
    }

    /**
     * @param array $row tx_extension_domain_model_anything.*
     * @param string $tableName tx_extension_domain_model_anything
     */
    protected function getRecordState(array $row, string $tableName): RecordState
    {
        return GeneralUtility::makeInstance(RecordStateFactory::class, $tableName)
            ->fromArray($row);
    }

    /**
     * @throws InvalidConfigurationException if the table is protected, see `TableAccessCheck`
     */
    private function assertTableAllowed(string $table): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($table);
    }
}
