<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Finisher;

use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RecordingFileDownload;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @coversDefaultClass \CPSIT\T3importExport\Component\Finisher\DownloadFileStream
 */
class DownloadFileStreamTest extends TestCase
{
    /**
     * @var list<string>
     */
    protected array $createdFiles = [];

    protected string $outsideDirectory = '';

    protected RecordingFileDownload $fileDownload;

    protected DownloadFileStream $subject;

    protected function setUp(): void
    {
        $this->fileDownload = new RecordingFileDownload();
        GeneralUtility::addInstance(FileDownload::class, $this->fileDownload);
        $this->subject = new class () extends DownloadFileStream {
            public function __construct()
            {
            }
        };
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        foreach ($this->createdFiles as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        if ($this->outsideDirectory !== '') {
            GeneralUtility::rmdir($this->outsideDirectory, true);
        }
        parent::tearDown();
    }

    protected function getTemporaryDirectory(): string
    {
        return (new TemporaryFileDirectory())->create();
    }

    protected function createTemporaryFile(string $content): string
    {
        $file = $this->getTemporaryDirectory() . bin2hex(random_bytes(16));
        file_put_contents($file, $content);
        $this->createdFiles[] = $file;

        return $file;
    }

    protected function createOutsideFile(string $content): string
    {
        $this->outsideDirectory = Environment::getVarPath() . '/' . uniqid('download-outside', true);
        GeneralUtility::mkdir_deep($this->outsideDirectory);
        $file = $this->outsideDirectory . '/file.txt';
        file_put_contents($file, $content);

        return $file;
    }

    /**
     * @return array{0: bool, 1: string}
     */
    protected function process(mixed $info, array $configuration = []): array
    {
        $result = new TaskResult();
        $result->setInfo($info);
        $records = [];
        ob_start();
        try {
            $returnValue = $this->subject->process($configuration, $records, $result);
        } finally {
            $output = (string)ob_get_clean();
        }

        return [$returnValue, $output];
    }

    /**
     * @test
     */
    public function processSendsAndDeletesFileOfTemporaryDirectory(): void
    {
        $file = $this->createTemporaryFile('<rows/>');

        [$returnValue, $output] = $this->process(
            new FileInfo($file),
            ['type' => 'application/xml', 'filename' => 'export', 'fileExt' => 'xml']
        );

        self::assertTrue($returnValue);
        self::assertSame('<rows/>', $output);
        self::assertTrue($this->fileDownload->terminated);
        self::assertTrue($this->fileDownload->buffersCleared);
        self::assertContains('Content-Type: application/xml', $this->fileDownload->headers);
        self::assertContains('X-Content-Type-Options: nosniff', $this->fileDownload->headers);
        self::assertContains('Content-Disposition: attachment; filename="export.xml"', $this->fileDownload->headers);
        self::assertContains('Content-Length: 7', $this->fileDownload->headers);
        self::assertFileDoesNotExist($file);
    }

    /**
     * @test
     */
    public function processAcceptsPathOfFileInTemporaryDirectory(): void
    {
        $file = $this->createTemporaryFile('foo');

        [$returnValue, $output] = $this->process($file);

        self::assertTrue($returnValue);
        self::assertSame('foo', $output);
        self::assertFileDoesNotExist($file);
    }

    /**
     * @test
     */
    public function processRefusesFileIfHeadersHaveBeenSent(): void
    {
        $file = $this->createTemporaryFile('foo');
        $this->fileDownload->sent = true;

        try {
            $this->process($file);
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(FileDownload::ERROR_HEADERS_SENT, $exception->getCode());
        }
        self::assertSame([], $this->fileDownload->headers);
        self::assertFalse($this->fileDownload->terminated);
        self::assertFileExists($file);
    }

    /**
     * @test
     */
    public function processThrowsForFileOutsideOfTemporaryDirectory(): void
    {
        $file = $this->createOutsideFile('secret');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(DownloadFileStream::ERROR_FILE_NOT_ALLOWED);

        try {
            $this->process(new FileInfo($file));
        } finally {
            self::assertSame([], $this->fileDownload->headers);
            self::assertFileExists($file);
        }
    }

    /**
     * @test
     */
    public function processEscapesQuotesAndBackslashesInFileName(): void
    {
        $file = $this->createTemporaryFile('foo');

        $this->process($file, ['filename' => 'a"b\\c', 'fileExt' => 'xml']);

        self::assertContains(
            'Content-Disposition: attachment; filename="a\\"b\\\\c.xml"',
            $this->fileDownload->headers
        );
    }

    /**
     * @test
     */
    public function exceptionForFileOutsideOfTemporaryDirectoryDoesNotContainThePath(): void
    {
        $file = $this->createOutsideFile('secret');

        try {
            $this->process($file);
            self::fail('Exception expected');
        } catch (InvalidArgumentException $exception) {
            self::assertStringNotContainsString(Environment::getVarPath(), $exception->getMessage());
            self::assertStringNotContainsString('transient', $exception->getMessage());
        }
    }

    /**
     * @test
     */
    public function processThrowsForFileOfDirectoryWithSamePrefix(): void
    {
        $directory = rtrim($this->getTemporaryDirectory(), '/') . '-other';
        GeneralUtility::mkdir_deep($directory);
        $this->outsideDirectory = $directory;
        $file = $directory . '/file.txt';
        file_put_contents($file, 'secret');

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->process($file);
        } finally {
            self::assertSame([], $this->fileDownload->headers);
            self::assertFileExists($file);
        }
    }

    /**
     * @test
     */
    public function processThrowsForFileReachedWithDotDotSegments(): void
    {
        $file = $this->createOutsideFile('secret');
        $path = $this->getTemporaryDirectory() . '../../' . basename(dirname($file)) . '/file.txt';
        self::assertFileExists($path);

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->process($path);
        } finally {
            self::assertSame([], $this->fileDownload->headers);
            self::assertFileExists($file);
        }
    }

    /**
     * @test
     */
    public function processThrowsForSymbolicLinkToFileOutsideOfTemporaryDirectory(): void
    {
        $file = $this->createOutsideFile('secret');
        $link = $this->getTemporaryDirectory() . bin2hex(random_bytes(16));
        symlink($file, $link);
        $this->createdFiles[] = $link;

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->process(new FileInfo($link));
        } finally {
            self::assertSame([], $this->fileDownload->headers);
            self::assertFileExists($file);
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public function resultWithoutFileDataProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'array' => [['foo']],
            'output stream' => ['php://output'],
            'output stream as file info' => [new FileInfo('php://output')],
            'missing file' => ['/does/not/exist'],
            'control character' => ["foo\nbar"],
        ];
    }

    /**
     * @test
     * @dataProvider resultWithoutFileDataProvider
     */
    public function processReturnsFalseAndSendsNothingIfResultHasNoFile(mixed $info): void
    {
        [$returnValue, $output] = $this->process($info);

        self::assertFalse($returnValue);
        self::assertSame('', $output);
        self::assertFalse($this->fileDownload->terminated);
        self::assertSame([], $this->fileDownload->headers);
    }

    /**
     * @test
     */
    public function processReturnsFalseForResultWhichIsNoTaskResult(): void
    {
        $records = [];
        $result = [];

        self::assertFalse($this->subject->process([], $records, $result));
        self::assertFalse($this->fileDownload->terminated);
    }
}
