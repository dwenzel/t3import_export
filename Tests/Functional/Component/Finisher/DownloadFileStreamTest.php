<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component\Finisher;

use CPSIT\ImportExportCore\Domain\Model\DataStream;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Stream\TemporaryStream;
use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Component\Finisher\WriteFile;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The temporary file of an export target with the finishers that use it
 */
#[CoversClass(DownloadFileStream::class)]
class DownloadFileStreamTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * Writes an XML file with DataTargetXMLStream and returns the result
     */
    private function export(): TaskResult
    {
        $target = GeneralUtility::makeInstance(DataTargetXMLStream::class);
        $result = new TaskResult();
        $result->setElements([new DataStream(new TemporaryStream('<a>b</a>'))]);
        foreach ($result as $stream) {
            $target->persist($stream, ['output' => 'file']);
        }
        $target->persistAll($result, ['output' => 'file']);

        return $result;
    }

    private static function temporaryFile(TaskResult $result): string
    {
        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $file = $fileInfo->getPathname();
        self::assertStringStartsWith(Environment::getVarPath() . '/transient/t3import_export/', $file);
        self::assertFileExists($file);

        return $file;
    }

    #[Test]
    public function downloadDeletesTheTemporaryFile(): void
    {
        $result = $this->export();
        $file = self::temporaryFile($result);
        $subject = new class () extends DownloadFileStream {
            #[\Override]
            protected function sendHeader(string $header): void {}

            #[\Override]
            protected function headersSent(): bool
            {
                return false;
            }

            #[\Override]
            protected function clearOutputBuffers(): void {}

            #[\Override]
            protected function terminate(): never
            {
                throw new \LogicException('terminated', 1797200399);
            }
        };
        $records = [];

        $this->expectOutputString('<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a></rows>');
        try {
            $subject->process([], $records, $result);
            self::fail('The request was not terminated');
        } catch (\LogicException $exception) {
            self::assertSame(1797200399, $exception->getCode());
        }

        self::assertFileDoesNotExist($file);
    }

    #[Test]
    public function writeFileStoresTheTemporaryFile(): void
    {
        $basePath = Environment::getPublicPath() . '/fileadmin/';
        GeneralUtility::mkdir_deep($basePath);
        $this->get(StorageRepository::class)->createLocalStorage('fileadmin', 'fileadmin/', 'relative', '', true);
        $result = $this->export();
        self::temporaryFile($result);
        $records = [];

        try {
            self::assertTrue(GeneralUtility::makeInstance(WriteFile::class)->process(
                ['target' => ['name' => 'export.xml', 'directory' => 'exports/']],
                $records,
                $result
            ));
            self::assertStringEqualsFile(
                $basePath . 'exports/export.xml',
                '<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a></rows>'
            );
        } finally {
            GeneralUtility::rmdir($basePath, true);
        }
    }
}
