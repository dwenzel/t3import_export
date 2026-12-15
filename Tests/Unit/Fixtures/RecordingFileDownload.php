<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures;

use CPSIT\T3importExport\Resource\FileDownload;

/**
 * Records headers and the end of the request instead of sending or ending it
 */
class RecordingFileDownload extends FileDownload
{
    /**
     * @var list<string>
     */
    public array $headers = [];

    public bool $terminated = false;

    public bool $buffersCleared = false;

    public bool $sent = false;

    protected function headersSent(): bool
    {
        return $this->sent;
    }

    protected function clearOutputBuffers(): void
    {
        $this->buffersCleared = true;
    }

    protected function sendHeader(string $header): void
    {
        $this->headers[] = $header;
    }

    protected function terminate(): void
    {
        $this->terminated = true;
    }
}
