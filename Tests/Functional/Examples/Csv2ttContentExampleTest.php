<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Examples;

use CPSIT\T3importExport\Persistence\DataSourceCSV;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The example csv2ttContent works with the default fileSourceDirectories
 */
class Csv2ttContentExampleTest extends FunctionalTestCase
{
    protected const EXAMPLES = __DIR__ . '/../../../Resources/Public/Examples';

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']);
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/import');
        // the description of the example asks to copy the CSV file into fileadmin/import/
        copy(self::EXAMPLES . '/CSV/csv2ttContent.csv', Environment::getPublicPath() . '/fileadmin/import/csv2ttContent.csv');
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getPublicPath() . '/fileadmin/import', true);
        parent::tearDown();
    }

    #[Test]
    public function sourceOfTheYamlExampleReadsTheCsvFile(): void
    {
        $task = Yaml::parseFile(self::EXAMPLES . '/Yaml/csv2ttContent.yaml')['import']['tasks']['csv2ttContent'];

        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords($task['source']['config']);

        self::assertCount(2, $records);
        self::assertSame('foo', $records[0]['header']);
    }

    #[Test]
    public function targetOfTheYamlExampleIsValid(): void
    {
        $task = Yaml::parseFile(self::EXAMPLES . '/Yaml/csv2ttContent.yaml')['import']['tasks']['csv2ttContent'];

        self::assertTrue($this->get(DataTargetDB::class)->isConfigurationValid($task['target']['config']));
    }

    #[Test]
    public function typoScriptExampleUsesTheSameFile(): void
    {
        self::assertStringContainsString(
            'file = fileadmin/import/csv2ttContent.csv',
            (string)file_get_contents(self::EXAMPLES . '/TypoScript/csv2ttContent.typoscript')
        );
    }
}
