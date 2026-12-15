<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The export file of the file targets is written into the var directory and
 * can be written into a storage by `WriteFile`
 */
class ExportFileTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/export');
        $this->getConnectionPool()->getConnectionForTable('sys_file_storage')->insert(
            'sys_file_storage',
            [
                'uid' => 1,
                'pid' => 0,
                'name' => 'fileadmin',
                'driver' => 'Local',
                'configuration' => '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF"><language index="lDEF">'
                    . '<field index="basePath"><value index="vDEF">fileadmin/</value></field>'
                    . '<field index="pathType"><value index="vDEF">relative</value></field>'
                    . '<field index="caseSensitive"><value index="vDEF">1</value></field>'
                    . '</language></sheet></data></T3FlexForms>',
                'is_browsable' => 1,
                'is_public' => 1,
                'is_writable' => 1,
                'is_online' => 1,
                'is_default' => 1,
            ]
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getPublicPath() . '/fileadmin/export', true);
        parent::tearDown();
    }

    #[Test]
    public function writeFileWritesExportFileOfDataTargetXMLStreamIntoStorage(): void
    {
        $target = $this->get(DataTargetXMLStream::class);
        $stream = new DataStream();
        $stream->setStreamBuffer('<a>1</a>');
        $result = new TaskResult();
        $result->setElements([$stream]);
        $configuration = ['output' => 'file'];
        $target->persist($stream, $configuration);
        $target->persistAll($result, $configuration);

        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $tempFile = $fileInfo->getPathname();
        self::assertStringStartsWith(Environment::getVarPath() . '/transient/t3import_export/', $tempFile);

        $records = [];
        $finisher = $this->get(WriteFile::class);
        self::assertTrue(
            $finisher->process(
                ['target' => ['storage' => 1, 'directory' => 'export', 'name' => 'export.xml']],
                $records,
                $result
            )
        );

        self::assertSame(
            '<?xml version="1.0" encoding="UTF-8"?><rows><a>1</a></rows>',
            file_get_contents(Environment::getPublicPath() . '/fileadmin/export/export.xml')
        );
        // the storage moves the temporary file
        self::assertFileDoesNotExist($tempFile);
    }
}
