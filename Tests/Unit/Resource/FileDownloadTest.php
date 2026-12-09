<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RecordingFileDownload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileDownload::class)]
class FileDownloadTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = (new TemporaryFileDirectory())->create() . 'download-' . bin2hex(random_bytes(8));
        file_put_contents($this->file, 'foo');
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    #[Test]
    public function sendSendsHeadersAndFileAndDeletesTheFile(): void
    {
        $download = new RecordingFileDownload();

        $download->send($this->file, ['Content-Type' => 'text/plain']);

        self::assertSame(['Content-Type: text/plain', 'Content-Length: 3'], $download->headers);
        self::assertSame($this->file, $download->sentFile);
        self::assertTrue($download->buffersCleared);
        self::assertTrue($download->terminated);
        self::assertFileDoesNotExist($this->file);
    }

    #[Test]
    public function sendKeepsTheFileWithoutDelete(): void
    {
        $download = new RecordingFileDownload();

        $download->send($this->file, [], false);

        self::assertFileExists($this->file);
    }

    #[Test]
    public function sendRefusesIfHeadersHaveBeenSent(): void
    {
        $download = new RecordingFileDownload();
        $download->headersAlreadySent = true;

        try {
            $download->send($this->file, []);
            self::fail('The file must not be sent.');
        } catch (\RuntimeException $exception) {
            self::assertSame(FileDownload::ERROR_HEADERS_SENT, $exception->getCode());
        }

        self::assertNull($download->sentFile);
        self::assertFalse($download->buffersCleared);
    }
}
