<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Resource\FileDownload;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RecordingFileDownload;
use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass \CPSIT\T3importExport\Resource\FileDownload
 */
class FileDownloadTest extends TestCase
{
    protected RecordingFileDownload $subject;

    protected string $file = '';

    protected function setUp(): void
    {
        $this->subject = new RecordingFileDownload();
        $directory = new TemporaryFileDirectory();
        $this->file = $directory->create() . $directory->createFileName();
        file_put_contents($this->file, 'foo');
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    protected function send(bool $delete = true): string
    {
        ob_start();
        try {
            $this->subject->send($this->file, ['Content-Type' => 'text/plain'], $delete);
        } finally {
            $output = (string)ob_get_clean();
        }

        return $output;
    }

    /**
     * @test
     */
    public function sendClearsBuffersSendsHeadersAndFileAndEndsRequest(): void
    {
        self::assertSame('foo', $this->send());
        self::assertTrue($this->subject->buffersCleared);
        self::assertSame(['Content-Type: text/plain', 'Content-Length: 3'], $this->subject->headers);
        self::assertTrue($this->subject->terminated);
    }

    /**
     * @test
     */
    public function sendDeletesFileByDefault(): void
    {
        $this->send();

        self::assertFileDoesNotExist($this->file);
    }

    /**
     * @test
     */
    public function sendKeepsFileIfRequested(): void
    {
        $this->send(false);

        self::assertFileExists($this->file);
    }

    /**
     * @test
     */
    public function sendRefusesIfHeadersHaveBeenSent(): void
    {
        $this->subject->sent = true;

        try {
            $this->send();
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(FileDownload::ERROR_HEADERS_SENT, $exception->getCode());
        }
        self::assertSame([], $this->subject->headers);
        self::assertFalse($this->subject->buffersCleared);
        self::assertFalse($this->subject->terminated);
        self::assertFileExists($this->file);
    }
}
