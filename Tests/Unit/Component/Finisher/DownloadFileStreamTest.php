<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Finisher;

use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class DownloadFileStreamTest extends TestCase
{
    protected DownloadFileStream $subject;

    /**
     * @var FileDownload|MockObject
     */
    protected $fileDownload;

    protected TemporaryFileDirectory $temporaryFileDirectory;

    /**
     * @var string[]
     */
    protected array $files = [];

    protected string $outsideDirectory = '';

    protected function setUp(): void
    {
        $this->subject = new DownloadFileStream();
        $this->temporaryFileDirectory = new TemporaryFileDirectory();
        $this->fileDownload = $this->createMock(FileDownload::class);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        foreach ($this->files as $file) {
            if (is_link($file) || is_file($file)) {
                unlink($file);
            }
        }
        if ($this->outsideDirectory !== '') {
            GeneralUtility::rmdir($this->outsideDirectory, true);
        }
        parent::tearDown();
    }

    protected function createTemporaryFile(string $content = '<rows/>'): string
    {
        $file = $this->temporaryFileDirectory->create() . $this->temporaryFileDirectory->createFileName();
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }

    protected function createOutsideFile(): string
    {
        $this->outsideDirectory = sys_get_temp_dir() . '/' . uniqid('t3import-export-outside', true);
        mkdir($this->outsideDirectory);
        file_put_contents($this->outsideDirectory . '/outside.txt', 'content');

        return $this->outsideDirectory . '/outside.txt';
    }

    /**
     * @param mixed $info
     */
    protected function process($info, array $configuration = []): bool
    {
        $result = new TaskResult();
        $result->setInfo($info);
        $records = [];

        return $this->subject->process($configuration, $records, $result);
    }

    /**
     * @test
     */
    public function processReturnsFalseWithoutTaskResult(): void
    {
        $records = [];
        $result = [];
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::never())->method('send');

        self::assertFalse($this->subject->process([], $records, $result));
    }

    public function resultWithoutFileDataProvider(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'php://output' => [new FileInfo('php://output')],
            'php://filter' => ['php://filter/resource=/etc/hosts'],
            'missing file' => ['/path/which/does/not/exist'],
        ];
    }

    /**
     * @test
     * @dataProvider resultWithoutFileDataProvider
     * @param mixed $info
     */
    public function processReturnsFalseIfResultHasNoFile($info): void
    {
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::never())->method('send');

        self::assertFalse($this->process($info));
    }

    /**
     * @test
     */
    public function processSendsTemporaryFile(): void
    {
        $file = $this->createTemporaryFile();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::once())
            ->method('send')
            ->with(
                realpath($file),
                self::callback(static function (array $headers): bool {
                    return $headers['Content-Type'] === 'application/octet-stream'
                        && $headers['X-Content-Type-Options'] === 'nosniff'
                        && str_starts_with($headers['Content-Disposition'], 'attachment; filename="file_')
                        && str_ends_with($headers['Content-Disposition'], '.dat"');
                })
            );

        self::assertTrue($this->process(new FileInfo($file)));
    }

    /**
     * @test
     */
    public function processSendsTemporaryFileWithConfiguredTypeAndName(): void
    {
        $file = $this->createTemporaryFile();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::once())
            ->method('send')
            ->with(
                realpath($file),
                self::callback(static function (array $headers): bool {
                    return $headers['Content-Type'] === 'text/csv'
                        && $headers['Content-Disposition'] === 'attachment; filename="export.csv"';
                })
            );

        self::assertTrue($this->process($file, ['type' => 'text/csv', 'filename' => 'export', 'fileExt' => 'csv']));
    }

    /**
     * @test
     */
    public function processRefusesFileOutsideOfTemporaryDirectory(): void
    {
        $file = $this->createOutsideFile();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::never())->method('send');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->process(new FileInfo($file));
    }

    /**
     * @test
     */
    public function processRefusesDotDotPathOutOfTemporaryDirectory(): void
    {
        $file = $this->createOutsideFile();
        $path = $this->temporaryFileDirectory->create() . str_repeat('../', 20) . ltrim($file, '/');
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::never())->method('send');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->process($path);
    }

    /**
     * @test
     */
    public function processRefusesSymbolicLinkToFileOutsideOfTemporaryDirectory(): void
    {
        $file = $this->createOutsideFile();
        $link = $this->temporaryFileDirectory->create() . $this->temporaryFileDirectory->createFileName();
        symlink($file, $link);
        $this->files[] = $link;
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::never())->method('send');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        $this->process($link);
    }

    /**
     * @test
     */
    public function processDeletesTemporaryFileAfterSending(): void
    {
        $file = $this->createTemporaryFile('<rows/>');
        $fileDownload = $this->getMockBuilder(FileDownload::class)
            ->onlyMethods(['sendHeader', 'terminate', 'headersSent', 'clearOutputBuffers'])
            ->getMock();
        $fileDownload->method('headersSent')->willReturn(false);
        $fileDownload->expects(self::once())->method('terminate');
        GeneralUtility::addInstance(FileDownload::class, $fileDownload);
        $this->expectOutputString('<rows/>');

        self::assertTrue($this->process(new FileInfo($file)));
        self::assertFileDoesNotExist($file);
    }

    /**
     * @test
     */
    public function processEscapesQuotesAndBackslashesInFileName(): void
    {
        $file = $this->createTemporaryFile();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->fileDownload->expects(self::once())
            ->method('send')
            ->with(
                realpath($file),
                self::callback(static function (array $headers): bool {
                    return $headers['Content-Disposition'] === 'attachment; filename="ex\\"port\\\\name.csv"';
                })
            );

        self::assertTrue($this->process($file, ['filename' => 'ex"port\\name', 'fileExt' => 'csv']));
    }

    /**
     * @test
     */
    public function exceptionForFileOutsideOfTemporaryDirectoryDoesNotContainPath(): void
    {
        $file = $this->createOutsideFile();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);

        try {
            $this->process(new FileInfo($file));
            self::fail('Exception expected');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(DownloadFileStream::ERROR_FILE_NOT_ALLOWED, $exception->getCode());
            self::assertStringNotContainsString($this->temporaryFileDirectory->getPath(), $exception->getMessage());
            self::assertStringNotContainsString('transient', $exception->getMessage());
            self::assertStringNotContainsString($file, $exception->getMessage());
        }
    }
}
