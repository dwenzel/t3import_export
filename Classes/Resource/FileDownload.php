<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Resource;

/**
 * Sends a file as response of the request, deletes it and ends the request.
 */
class FileDownload
{
    public const ERROR_HEADERS_SENT = 1795400701;

    /**
     * @param string $file absolute path
     * @param array<string, string> $headers header name => value
     * @param bool $delete delete the file after sending it (also if the client aborts the request)
     * @throws \RuntimeException if headers have already been sent
     */
    public function send(string $file, array $headers, bool $delete = true): void
    {
        if ($this->headersSent()) {
            throw new \RuntimeException(
                'The file cannot be sent as download, because headers have already been sent.',
                self::ERROR_HEADERS_SENT
            );
        }
        if ($delete) {
            register_shutdown_function(static function () use ($file): void {
                if (is_file($file)) {
                    unlink($file);
                }
            });
        }
        $this->clearOutputBuffers();
        foreach ($headers as $name => $value) {
            $this->sendHeader($name . ': ' . $value);
        }
        $this->sendHeader('Content-Length: ' . filesize($file));
        readfile($file);
        if ($delete && is_file($file)) {
            unlink($file);
        }
        $this->terminate();
    }

    protected function headersSent(): bool
    {
        return headers_sent();
    }

    /**
     * Discards all output buffers: nothing else may precede the file
     */
    protected function clearOutputBuffers(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    protected function sendHeader(string $header): void
    {
        header($header);
    }

    /**
     * Ends the request: the response of TYPO3 must not follow the file
     */
    protected function terminate(): void
    {
        exit;
    }
}
