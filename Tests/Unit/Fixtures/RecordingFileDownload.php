<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures;

use CPSIT\T3importExport\Resource\FileDownload;

/**
 * Records the download instead of sending it
 */
class RecordingFileDownload extends FileDownload
{
    public bool $headersAlreadySent = false;
    public bool $buffersCleared = false;
    public bool $terminated = false;
    public bool $failOutput = false;
    public ?string $sentFile = null;
    public bool $fileExistedWhenSent = false;

    /**
     * @var list<string>
     */
    public array $headers = [];

    #[\Override]
    public function headersSent(): bool
    {
        return $this->headersAlreadySent;
    }

    #[\Override]
    protected function clearOutputBuffers(): void
    {
        $this->buffersCleared = true;
    }

    #[\Override]
    protected function sendHeader(string $header): void
    {
        $this->headers[] = $header;
    }

    #[\Override]
    protected function output(string $file): void
    {
        $this->sentFile = $file;
        $this->fileExistedWhenSent = is_file($file);
        if ($this->failOutput) {
            throw new \RuntimeException('output failed', 1);
        }
    }

    #[\Override]
    protected function terminate(): void
    {
        $this->terminated = true;
    }
}
