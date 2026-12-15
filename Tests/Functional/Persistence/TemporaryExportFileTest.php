<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Temporary export files are written below the var directory and can be
 * used by the finishers WriteFile and DownloadFileStream.
 */
class TemporaryExportFileTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/t3import_export',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/');
        $flexForm = '<?xml version="1.0" encoding="utf-8" standalone="yes" ?><T3FlexForms><data><sheet index="sDEF">'
            . '<language index="lDEF"><field index="basePath"><value index="vDEF">fileadmin/</value></field>'
            . '<field index="pathType"><value index="vDEF">relative</value></field>'
            . '<field index="caseSensitive"><value index="vDEF">1</value></field>'
            . '</language></sheet></data></T3FlexForms>';
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('sys_file_storage')
            ->insert('sys_file_storage', [
                'uid' => 1,
                'pid' => 0,
                'name' => 'fileadmin',
                'driver' => 'Local',
                'configuration' => $flexForm,
                'is_default' => 1,
                'is_browsable' => 1,
                'is_public' => 1,
                'is_writable' => 1,
                'is_online' => 1,
            ]);
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getPublicPath() . '/fileadmin/export', true);
        parent::tearDown();
    }

    protected function writeTemporaryFile(string $content): TaskResult
    {
        $target = new DataTargetFileStream(
            'foo',
            null,
            $this->createMock(PersistenceManagerInterface::class)
        );
        $stream = new DataStream();
        $stream->setStreamBuffer($content);
        $result = new TaskResult();
        $result->setElements([$stream]);
        $target->persist($stream);
        $target->persistAll($result);

        return $result;
    }

    /**
     * @test
     */
    public function temporaryFileIsWrittenBelowVarDirectory(): void
    {
        $result = $this->writeTemporaryFile('<rows/>');
        $fileInfo = $result->getInfo();

        self::assertInstanceOf(FileInfo::class, $fileInfo);
        self::assertStringStartsWith(
            realpath(Environment::getVarPath() . '/' . TemporaryFileDirectory::RELATIVE_PATH),
            (string)$fileInfo->getRealPath()
        );
        self::assertStringNotContainsString(Environment::getPublicPath() . '/typo3temp/tx_importexport_', $fileInfo->getPathname());
        unlink($fileInfo->getPathname());
    }

    /**
     * @test
     */
    public function writeFileMovesTemporaryFileIntoStorage(): void
    {
        $result = $this->writeTemporaryFile('<rows/>');
        $temporaryFile = $result->getInfo()->getPathname();
        $records = [];

        // conflictMode is given: the default `changeName` of WriteFile is not a
        // value of DuplicationBehavior in TYPO3 11 (not related to this test)
        $processed = (new WriteFile())->process(
            ['target' => ['storage' => 1, 'directory' => 'export/', 'name' => 'export.xml', 'conflictMode' => 'replace']],
            $records,
            $result
        );

        self::assertTrue($processed);
        $target = Environment::getPublicPath() . '/fileadmin/export/export.xml';
        self::assertFileExists($target);
        self::assertSame('<rows/>', file_get_contents($target));
        self::assertFileDoesNotExist($temporaryFile);
    }

    /**
     * @test
     */
    public function downloadFileStreamSendsAndDeletesTemporaryFile(): void
    {
        $result = $this->writeTemporaryFile('<rows/>');
        $temporaryFile = $result->getInfo()->getPathname();
        $fileDownload = $this->getMockBuilder(FileDownload::class)
            ->onlyMethods(['sendHeader', 'terminate', 'headersSent', 'clearOutputBuffers'])
            ->getMock();
        $fileDownload->method('headersSent')->willReturn(false);
        GeneralUtility::addInstance(FileDownload::class, $fileDownload);
        $records = [];
        $this->expectOutputString('<rows/>');

        self::assertTrue((new DownloadFileStream())->process([], $records, $result));
        self::assertFileDoesNotExist($temporaryFile);
    }
}
