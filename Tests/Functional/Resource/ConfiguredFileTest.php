<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Resource;

use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Component\Finisher\ValidateXML as ValidateXMLFinisher;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML as ValidateXMLPreProcessor;
use CPSIT\T3importExport\Persistence\DataSourceCSV;
use CPSIT\T3importExport\Persistence\DataSourceXML;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Files in the configuration of components are read only from the allowed
 * directories (`fileSourceDirectories`, default: `fileadmin/` and `var/import/`).
 */
class ConfiguredFileTest extends FunctionalTestCase
{
    protected const CSV = "key,value\nfirst,one\n";

    protected const XML = '<?xml version="1.0"?><root><item><value>one</value></item></root>';

    protected const SCHEMA = '<?xml version="1.0"?><xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
        . '<xs:element name="a" type="xs:string"/></xs:schema>';

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    protected string $fileadmin = '';

    /**
     * @var list<string>
     */
    protected array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']);
        $this->fileadmin = Environment::getPublicPath() . '/fileadmin/import';
        GeneralUtility::mkdir_deep($this->fileadmin);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        GeneralUtility::rmdir($this->fileadmin, true);
        parent::tearDown();
    }

    protected function createFile(string $path, string $content): string
    {
        GeneralUtility::mkdir_deep(\dirname($path));
        file_put_contents($path, $content);
        $this->createdFiles[] = $path;

        return $path;
    }

    /**
     * @return array<string, array{\Closure(string): mixed}>
     */
    public static function componentDataProvider(): array
    {
        return [
            'DataSourceCSV file' => [
                static fn(string $file): iterable => (new DataSourceCSV(new ResourcePathConfigurationValidator()))
                    ->getRecords(['file' => $file]),
            ],
            'DataSourceXML file' => [
                static fn(string $file): iterable => (new DataSourceXML())
                    ->getRecords(['file' => $file, 'expression' => '//item']),
            ],
            'PreProcessor ValidateXML schema.file' => [
                static function (string $file): bool {
                    $record = ['uid' => 1, 'xml' => '<a>x</a>'];

                    return (new ValidateXMLPreProcessor())
                        ->process(['fields' => 'xml', 'schema' => ['file' => $file]], $record);
                },
            ],
            'Finisher ValidateXML file' => [
                static function (string $file): bool {
                    $records = [];
                    $result = [];

                    return (new ValidateXMLFinisher())->process(['file' => $file], $records, $result);
                },
            ],
        ];
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function configurationFileOfTheInstanceIsRefused(\Closure $load): void
    {
        $file = is_file(Environment::getConfigPath() . '/system/settings.php')
            ? Environment::getConfigPath() . '/system/settings.php'
            : Environment::getConfigPath() . '/LocalConfiguration.php';
        self::assertFileExists($file);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $load($file);
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function fileOfTheProjectDirectoryIsRefused(\Closure $load): void
    {
        $file = $this->createFile(Environment::getProjectPath() . '/.env', self::CSV);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $load($file);
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function relativePathOutsideOfAllowedDirectoriesIsRefused(\Closure $load): void
    {
        $this->createFile(Environment::getPublicPath() . '/typo3temp/import.csv', self::CSV);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $load('typo3temp/import.csv');
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function extensionPathOutsideOfAllowedDirectoriesIsRefused(\Closure $load): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $load('EXT:t3import_export/composer.json');
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function symbolicLinkToFileOutsideOfAllowedDirectoriesIsRefused(\Closure $load): void
    {
        $target = $this->createFile(Environment::getProjectPath() . '/.env', self::CSV);
        $link = $this->fileadmin . '/link.xml';
        symlink($target, $link);
        $this->createdFiles[] = $link;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $load('fileadmin/import/link.xml');
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function dotDotSegmentsAreRefused(\Closure $load): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_PATH_NOT_ALLOWED);

        $load('fileadmin/import/../../typo3temp/import.csv');
    }

    #[Test]
    #[DataProvider('componentDataProvider')]
    public function fileUrlInFileIsRefused(\Closure $load): void
    {
        $file = $this->createFile($this->fileadmin . '/records.csv', self::CSV);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_URL_NOT_ALLOWED);

        $load('file://' . $file);
    }

    #[Test]
    public function dataSourceCsvReadsFileOfAllowedDirectory(): void
    {
        $this->createFile($this->fileadmin . '/records.csv', self::CSV);

        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords(['file' => 'fileadmin/import/records.csv']);

        self::assertSame([['key' => 'first', 'value' => 'one']], $records);
    }

    #[Test]
    public function dataSourceXmlReadsFileOfAllowedDirectory(): void
    {
        $file = $this->createFile($this->fileadmin . '/records.xml', self::XML);

        $records = (new DataSourceXML())->getRecords(['file' => $file, 'expression' => '//item']);

        self::assertSame([['value' => 'one']], $records);
    }

    #[Test]
    public function validateXmlPreProcessorReadsSchemaFileOfAllowedDirectory(): void
    {
        $this->createFile($this->fileadmin . '/schema.xsd', self::SCHEMA);
        $configuration = ['fields' => 'xml', 'schema' => ['file' => 'fileadmin/import/schema.xsd']];
        $valid = ['uid' => 1, 'xml' => '<a>x</a>'];
        $invalid = ['uid' => 2, 'xml' => '<b>x</b>'];
        $subject = new ValidateXMLPreProcessor();

        self::assertTrue($subject->process($configuration, $valid));
        self::assertFalse($subject->process($configuration, $invalid));
    }

    #[Test]
    public function validateXmlFinisherReadsFilesOfAllowedDirectory(): void
    {
        $this->createFile($this->fileadmin . '/export.xml', '<?xml version="1.0"?><a>x</a>');
        $this->createFile($this->fileadmin . '/schema.xsd', self::SCHEMA);
        $records = [];
        $result = [];

        self::assertTrue((new ValidateXMLFinisher())->process(
            ['file' => 'fileadmin/import/export.xml', 'schema' => ['file' => 'fileadmin/import/schema.xsd']],
            $records,
            $result
        ));
    }

    #[Test]
    public function validateXmlFinisherRefusesSchemaFileOutsideOfAllowedDirectories(): void
    {
        $this->createFile($this->fileadmin . '/export.xml', '<?xml version="1.0"?><a>x</a>');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);
        $records = [];
        $result = [];

        (new ValidateXMLFinisher())->process(
            ['file' => 'fileadmin/import/export.xml', 'schema' => ['file' => 'EXT:t3import_export/composer.json']],
            $records,
            $result
        );
    }

    #[Test]
    public function extensionPathIsReadIfItsDirectoryIsAllowed(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories'] = [
            GeneralUtility::getFileAbsFileName('EXT:t3import_export/Tests/Functional/Fixtures/'),
        ];

        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords(['file' => 'EXT:t3import_export/Tests/Functional/Fixtures/importCSVPages.csv']);

        self::assertNotEmpty($records);
    }

    #[Test]
    public function missingFileOfAllowedDirectoryReturnsNoRecords(): void
    {
        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords(['file' => 'fileadmin/import/missing.csv']);

        self::assertSame([], $records);
    }
}
