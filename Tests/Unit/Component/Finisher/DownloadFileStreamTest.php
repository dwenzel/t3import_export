<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Finisher;

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RecordingFileDownload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

#[CoversClass(DownloadFileStream::class)]
class DownloadFileStreamTest extends TestCase
{
    private DownloadFileStream $subject;
    private RecordingFileDownload $download;
    private string $directory;

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        $this->subject = new DownloadFileStream();
        $this->download = new RecordingFileDownload();
        GeneralUtility::addInstance(FileDownload::class, $this->download);
        $this->directory = (new TemporaryFileDirectory())->create();
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        foreach ($this->files as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
    }

    private function createFile(string $directory, string $content = 'content'): string
    {
        GeneralUtility::mkdir_deep($directory);
        $file = rtrim($directory, '/') . '/download-' . bin2hex(random_bytes(8)) . '.tmp';
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }

    private function resultWithInfo(mixed $info): TaskResult
    {
        $result = new TaskResult();
        $result->setInfo($info);

        return $result;
    }

    #[Test]
    public function processSendsFileOfTheTemporaryDirectory(): void
    {
        $file = $this->createFile($this->directory);
        $realPath = realpath($file);
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($file));

        self::assertTrue(
            $this->subject->process(['filename' => 'export', 'fileExt' => 'xml', 'type' => 'application/xml'], $records, $result)
        );

        self::assertSame($realPath, $this->download->sentFile);
        self::assertContains('Content-Type: application/xml', $this->download->headers);
        self::assertContains('X-Content-Type-Options: nosniff', $this->download->headers);
        self::assertContains('Content-Disposition: attachment; filename="export.xml"', $this->download->headers);
        self::assertContains('Content-Length: 7', $this->download->headers);
        self::assertTrue($this->download->buffersCleared);
        self::assertTrue($this->download->terminated);
    }

    #[Test]
    public function processEscapesQuotesAndBackslashesInTheFileName(): void
    {
        $file = $this->createFile($this->directory);
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($file));

        $this->subject->process(['filename' => 'foo"bar\\baz', 'fileExt' => 'xml'], $records, $result);

        self::assertContains('Content-Disposition: attachment; filename="foo\\"bar\\\\baz.xml"', $this->download->headers);
    }

    #[Test]
    public function processDeletesFileAfterSending(): void
    {
        $file = $this->createFile($this->directory);
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($file));

        $this->subject->process([], $records, $result);

        self::assertTrue($this->download->fileExistedWhenSent);
        self::assertFileDoesNotExist($file);
    }

    #[Test]
    public function processRefusesDownloadIfHeadersHaveBeenSent(): void
    {
        $file = $this->createFile($this->directory);
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($file));
        $this->download->headersAlreadySent = true;

        try {
            $this->subject->process([], $records, $result);
            self::fail('The file must not be sent after headers have been sent.');
        } catch (\RuntimeException $exception) {
            self::assertSame(FileDownload::ERROR_HEADERS_SENT, $exception->getCode());
        }

        self::assertNull($this->download->sentFile);
        self::assertSame([], $this->download->headers);
    }

    #[Test]
    public function processDoesNotDeleteRefusedFile(): void
    {
        $file = $this->createFile(Environment::getVarPath() . '/tests');
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($file));

        try {
            $this->subject->process([], $records, $result);
        } catch (InvalidArgumentException) {
        }

        self::assertFileExists($file);
        self::assertFalse($this->download->terminated);
    }

    #[Test]
    public function processSendsFileWrittenByDataTargetFileStream(): void
    {
        $target = new DataTargetFileStream(null, $this->createMock(PersistenceManagerInterface::class));
        $stream = new DataStream();
        $stream->setStreamBuffer('<a>1</a>');
        $result = new TaskResult();
        $result->setElements([$stream]);
        $target->persist($stream, []);
        $target->persistAll($result);
        $file = $result->getInfo()->getPathname();
        $records = [];

        self::assertTrue($this->subject->process([], $records, $result));

        self::assertSame(realpath($this->directory) . '/' . basename($file), $this->download->sentFile);
        self::assertFileDoesNotExist($file);
    }

    #[Test]
    public function processRefusesPathWhichIsNoFileInfo(): void
    {
        $file = $this->createFile($this->directory);
        $records = [];
        $result = $this->resultWithInfo($file);

        try {
            $this->subject->process([], $records, $result);
            self::fail('Only file objects of the target are sent.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(DownloadFileStream::ERROR_FILE_NOT_ALLOWED, $exception->getCode());
        }

        self::assertNull($this->download->sentFile);
        self::assertFileExists($file);
    }

    #[Test]
    public function processRefusesExistingFileOutsideOfTheTemporaryDirectoryAsString(): void
    {
        $records = [];
        $result = $this->resultWithInfo(__FILE__);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->subject->process([], $records, $result);
    }

    #[Test]
    public function processReturnsFalseForResultWhichIsNoTaskResult(): void
    {
        $records = [];
        $result = ['info' => new FileInfo(__FILE__)];

        self::assertFalse($this->subject->process([], $records, $result));
        self::assertNull($this->download->sentFile);
    }

    #[Test]
    public function processReturnsFalseForResultWithoutInfo(): void
    {
        $records = [];
        $result = new TaskResult();

        self::assertFalse($this->subject->process([], $records, $result));
        self::assertNull($this->download->sentFile);
    }

    #[Test]
    public function processReturnsFalseForMissingFile(): void
    {
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($this->directory . 'missing-' . bin2hex(random_bytes(8))));

        self::assertFalse($this->subject->process([], $records, $result));
        self::assertNull($this->download->sentFile);
    }

    #[Test]
    public function processReturnsFalseForStreamOutput(): void
    {
        $records = [];
        $result = $this->resultWithInfo(new FileInfo('php://output'));

        self::assertFalse($this->subject->process([], $records, $result));
        self::assertNull($this->download->sentFile);
    }

    #[Test]
    public function processRefusesFileOutsideOfTheTemporaryDirectory(): void
    {
        $records = [];
        $result = $this->resultWithInfo(new FileInfo(__FILE__));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->subject->process([], $records, $result);
    }

    #[Test]
    public function processRefusesDotDotSegmentsLeavingTheTemporaryDirectory(): void
    {
        $records = [];
        $outside = $this->createFile(\dirname($this->directory));
        $result = $this->resultWithInfo(new FileInfo($this->directory . '../' . basename($outside)));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->subject->process([], $records, $result);
    }

    #[Test]
    public function processRefusesSymbolicLinkToFileOutsideOfTheTemporaryDirectory(): void
    {
        $link = $this->directory . 'link-' . bin2hex(random_bytes(8));
        symlink(__FILE__, $link);
        $this->files[] = $link;
        $records = [];
        $result = $this->resultWithInfo(new FileInfo($link));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->subject->process([], $records, $result);
    }
}
