<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\Finisher;

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[CoversClass(DownloadFileStream::class)]
class DownloadFileStreamTest extends TestCase
{
    /**
     * A file in the directory of the temporary export files
     */
    private string $file;

    /**
     * A file outside of the directory of the temporary export files
     */
    private string $otherFile;

    protected function setUp(): void
    {
        $directory = (new TemporaryFileDirectory())->getPath();
        GeneralUtility::mkdir_deep($directory);
        $this->file = $directory . 'test-' . bin2hex(random_bytes(6));
        file_put_contents($this->file, 'file content');
        $this->otherFile = (string)tempnam(sys_get_temp_dir(), 't3ie_download_');
        file_put_contents($this->otherFile, 'other content');
    }

    protected function tearDown(): void
    {
        foreach ([$this->file, $this->otherFile] as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Subject which records headers and throws instead of ending the process
     */
    private function createSubject(bool $headersSent = false): DownloadFileStream
    {
        return new class ($headersSent) extends DownloadFileStream {
            public array $headers = [];

            public function __construct(private readonly bool $testHeadersSent) {}

            #[\Override]
            protected function sendHeader(string $header): void
            {
                $this->headers[] = $header;
            }

            #[\Override]
            protected function headersSent(): bool
            {
                return $this->testHeadersSent;
            }

            #[\Override]
            protected function clearOutputBuffers(): void
            {
                // the output buffer of PHPUnit is kept
            }

            #[\Override]
            protected function terminate(): never
            {
                throw new \LogicException('terminated', 1763800000);
            }
        };
    }

    private function resultWithFile(string $file): TaskResult
    {
        $result = new TaskResult();
        $result->setInfo(new FileInfo($file));

        return $result;
    }

    /**
     * Sends the file of the result and returns the subject
     */
    private function download(TaskResult $result, array $configuration = []): DownloadFileStream
    {
        $subject = $this->createSubject();
        $records = [];
        try {
            $subject->process($configuration, $records, $result);
            self::fail('The request was not terminated');
        } catch (\LogicException $exception) {
            self::assertSame(1763800000, $exception->getCode());
        }

        return $subject;
    }

    #[Test]
    public function processReturnsTrueIfResultIsNoTaskResult(): void
    {
        $subject = $this->createSubject();
        $records = [];
        $result = ['foo'];

        self::assertTrue($subject->process([], $records, $result));
        self::assertSame([], $subject->headers);
    }

    #[Test]
    public function processReturnsTrueIfInfoIsNoFileInfo(): void
    {
        $subject = $this->createSubject();
        $records = [];
        $result = new TaskResult();
        $result->setInfo($this->file);

        self::assertTrue($subject->process([], $records, $result));
        self::assertSame([], $subject->headers);
        self::assertFileExists($this->file);
    }

    #[Test]
    public function processReturnsTrueIfResultHasNoInfo(): void
    {
        $subject = $this->createSubject();
        $records = [];
        $result = new TaskResult();

        self::assertTrue($subject->process([], $records, $result));
        self::assertSame([], $subject->headers);
    }

    #[Test]
    public function processReturnsTrueIfFileOfFileInfoDoesNotExist(): void
    {
        $subject = $this->createSubject();
        $records = [];
        $result = $this->resultWithFile($this->file . '.missing');

        self::assertTrue($subject->process([], $records, $result));
        self::assertSame([], $subject->headers);
    }

    public static function configurationDataProvider(): array
    {
        return [
            'type and file name' => [
                ['type' => 'text/csv', 'filename' => 'export', 'fileExt' => 'csv'],
                'text/csv',
                'export.csv',
            ],
            'extension with leading dot' => [
                ['filename' => 'export', 'fileExt' => '.xml'],
                'application/octet-stream',
                'export.xml',
            ],
            'default type and extension' => [
                ['filename' => 'export'],
                'application/octet-stream',
                'export.dat',
            ],
            'quote, backslash and line break in the file name' => [
                ['filename' => "ex\"port\\\r\nname", 'fileExt' => 'csv'],
                'application/octet-stream',
                'ex\\"port\\\\name.csv',
            ],
        ];
    }

    #[Test]
    #[DataProvider('configurationDataProvider')]
    public function processSendsAndDeletesTheTemporaryFile(array $configuration, string $type, string $fileName): void
    {
        $this->expectOutputString('file content');
        $subject = $this->download($this->resultWithFile($this->file), $configuration);

        self::assertSame(
            [
                'Content-Description: File Transfer',
                'Content-Type: ' . $type,
                'X-Content-Type-Options: nosniff',
                'Content-Disposition: attachment; filename="' . $fileName . '"',
                'Expires: 0',
                'Cache-Control: must-revalidate',
                'Pragma: public',
                'Content-Length: 12',
            ],
            $subject->headers
        );
        self::assertFileDoesNotExist($this->file);
    }

    #[Test]
    public function processUsesGeneratedFileNameByDefault(): void
    {
        $this->expectOutputString('file content');
        $subject = $this->download($this->resultWithFile($this->file));

        self::assertMatchesRegularExpression(
            '/^Content-Disposition: attachment; filename="file_\d+\.dat"$/',
            $subject->headers[3]
        );
    }

    #[Test]
    public function processRefusesAFileOutsideOfTheTemporaryDirectory(): void
    {
        $subject = $this->createSubject();
        $records = [];
        $result = $this->resultWithFile($this->otherFile);

        try {
            $subject->process([], $records, $result);
            self::fail('No exception was thrown');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1797200301, $exception->getCode());
        }
        self::assertSame([], $subject->headers);
        self::assertFileExists($this->otherFile);
        $this->expectOutputString('');
    }

    #[Test]
    public function processRefusesASymbolicLinkOutOfTheTemporaryDirectory(): void
    {
        unlink($this->file);
        symlink($this->otherFile, $this->file);
        $subject = $this->createSubject();
        $records = [];
        $result = $this->resultWithFile($this->file);

        try {
            $subject->process([], $records, $result);
            self::fail('No exception was thrown');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1797200301, $exception->getCode());
        }
        self::assertFileExists($this->otherFile);
        $this->expectOutputString('');
    }

    #[Test]
    public function processRefusesToSendIfHeadersWereSent(): void
    {
        $subject = $this->createSubject(true);
        $records = [];
        $result = $this->resultWithFile($this->file);

        try {
            $subject->process([], $records, $result);
            self::fail('No exception was thrown');
        } catch (\RuntimeException $exception) {
            self::assertSame(1797200302, $exception->getCode());
        }
        self::assertSame([], $subject->headers);
        $this->expectOutputString('');
    }

    #[Test]
    public function prepareFileToDownloadSendsOnlyTemporaryFiles(): void
    {
        $subject = new class () extends DownloadFileStream {
            public bool $terminated = false;

            public function __construct() {}

            public function download(string $file): void
            {
                $this->prepareFileToDownload($file, []);
            }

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
                throw new \LogicException('terminated', 1763800000);
            }
        };

        $subject->download($this->otherFile);

        self::assertFileExists($this->otherFile);
        $this->expectOutputString('');
    }
}
