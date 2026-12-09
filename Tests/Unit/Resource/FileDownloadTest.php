<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Resource\FileDownload;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FileDownloadTest extends TestCase
{
    /**
     * @var FileDownload|MockObject
     */
    protected $subject;

    protected string $file = '';

    /**
     * @var string[]
     */
    protected array $sentHeaders = [];

    protected function setUp(): void
    {
        $this->subject = $this->getMockBuilder(FileDownload::class)
            ->onlyMethods(['sendHeader', 'terminate', 'headersSent', 'clearOutputBuffers'])
            ->getMock();
        $this->subject->method('sendHeader')->willReturnCallback(function (string $header): void {
            $this->sentHeaders[] = $header;
        });
        $this->file = tempnam(sys_get_temp_dir(), 't3import-export-download');
        file_put_contents($this->file, '<rows/>');
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    /**
     * @test
     */
    public function sendSendsHeadersAndFileAndEndsRequest(): void
    {
        $this->subject->method('headersSent')->willReturn(false);
        $this->subject->expects(self::once())->method('clearOutputBuffers');
        $this->subject->expects(self::once())->method('terminate');
        $this->expectOutputString('<rows/>');

        $this->subject->send($this->file, ['Content-Type' => 'application/xml']);

        self::assertSame(['Content-Type: application/xml', 'Content-Length: 7'], $this->sentHeaders);
    }

    /**
     * @test
     */
    public function sendDeletesFileByDefault(): void
    {
        $this->subject->method('headersSent')->willReturn(false);
        $this->expectOutputString('<rows/>');

        $this->subject->send($this->file, []);

        self::assertFileDoesNotExist($this->file);
    }

    /**
     * @test
     */
    public function sendKeepsFileIfRequested(): void
    {
        $this->subject->method('headersSent')->willReturn(false);
        $this->expectOutputString('<rows/>');

        $this->subject->send($this->file, [], false);

        self::assertFileExists($this->file);
    }

    /**
     * @test
     */
    public function sendRefusesIfHeadersWereSentAlready(): void
    {
        $this->subject->method('headersSent')->willReturn(true);
        $this->subject->expects(self::never())->method('clearOutputBuffers');
        $this->subject->expects(self::never())->method('sendHeader');
        $this->subject->expects(self::never())->method('terminate');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(FileDownload::ERROR_HEADERS_SENT);
        $this->expectOutputString('');

        $this->subject->send($this->file, ['Content-Type' => 'application/xml']);
    }
}
