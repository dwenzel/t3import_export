<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Temporary files of file targets are written below the var directory and
 * can still be written to a storage by the finisher WriteFile.
 */
class TemporaryFileTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/t3import_export'];

    /**
     * @test
     */
    public function xmlStreamTargetWritesFileWhichWriteFileAddsToStorage(): void
    {
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin/');
        $storageId = GeneralUtility::makeInstance(StorageRepository::class)
            ->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);

        $target = GeneralUtility::makeInstance(DataTargetXMLStream::class);
        $stream = new DataStream();
        $stream->setStreamBuffer('<page>First</page>');
        $configuration = ['output' => 'file', 'rootNodeName' => 'pages'];
        $target->persist($stream, $configuration);
        $result = new TaskResult();
        $result->add($stream);
        $target->persistAll($result, $configuration);

        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $temporaryFile = $fileInfo->getPathname();
        self::assertStringStartsWith(Environment::getVarPath() . '/transient/t3import_export/', $temporaryFile);
        self::assertStringNotContainsString('/typo3temp/tx_importexport_', $temporaryFile);
        self::assertFileExists($temporaryFile);

        $finisher = GeneralUtility::makeInstance(WriteFile::class);
        $finisherConfiguration = [
            'target' => [
                'storage' => $storageId,
                'directory' => 'export/',
                'name' => 'export.xml',
                // the default conflict mode `changeName` is not a value of
                // DuplicationBehavior in TYPO3 12
                'conflictMode' => 'replace',
            ],
        ];
        self::assertTrue($finisher->isConfigurationValid($finisherConfiguration));
        $records = [];
        self::assertTrue($finisher->process($finisherConfiguration, $records, $result));

        $writtenFile = Environment::getPublicPath() . '/fileadmin/export/export.xml';
        self::assertFileExists($writtenFile);
        self::assertFileDoesNotExist($temporaryFile);
        $contents = (string)file_get_contents($writtenFile);
        unlink($writtenFile);
        self::assertStringContainsString('<pages><page>First</page></pages>', $contents);
    }

    /**
     * @test
     */
    public function temporaryDirectoryIsBelowVarDirectory(): void
    {
        self::assertSame(
            Environment::getVarPath() . '/transient/t3import_export/',
            (new TemporaryFileDirectory())->getPath()
        );
    }
}
