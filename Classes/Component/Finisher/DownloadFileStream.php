<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Finisher;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Domain\Model\ResultInterface;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/***************************************************************
 *  Copyright notice
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *  All rights reserved
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/
#[AsComponent('finisher.download-file@1')]
class DownloadFileStream extends AbstractFinisher implements FinisherInterface
{
    /**
     * Sends the temporary export file of the result (see `DataTargetFileStream`)
     * to the browser, deletes it and ends the request.
     *
     * @return bool true: without a file there is nothing to do; `false` would
     *   fail the task since core 0.8
     * @throws InvalidArgumentException (1797200301) if the file of the result
     *   exists, but is not in the directory of the temporary export files
     * @throws \RuntimeException (1797200302) if the headers were already sent
     * @noinspection ReferencingObjectsInspection
     */
    public function process(array $configuration, array &$records, array|object &$result): bool
    {
        if ($result instanceof ResultInterface) {
            $filePath = $this->getFilePath($result->getInfo());
            if ($filePath !== null) {
                $this->prepareFileToDownload($filePath, $configuration);
            }
        }

        return true;
    }

    /**
     * Returns the real path of the file in the info of the result: a file
     * info object (as set by DataTargetFileStream) of a regular file in the
     * directory of the temporary export files
     *
     * @return string|null null if the info names no existing file
     * @throws InvalidArgumentException if the file exists, but is not in the
     *   directory of the temporary export files
     */
    protected function getFilePath(mixed $info): ?string
    {
        if (!$info instanceof \SplFileInfo) {
            return null;
        }
        $temporaryFileDirectory = GeneralUtility::makeInstance(TemporaryFileDirectory::class);
        $filePath = $temporaryFileDirectory->resolveFile($info);
        if ($filePath === null && self::isExistingLocalFile($info->getPathname())) {
            throw new InvalidArgumentException(
                'The file of the result is not sent: only temporary files of the export (transient/t3import_export/ of the var directory) can be downloaded.',
                1797200301
            );
        }

        return $filePath;
    }

    /**
     * @param string $filePath real path of a file in the directory of the
     *   temporary export files
     * @throws \RuntimeException if the headers were already sent
     */
    protected function prepareFileToDownload(string $filePath, array $configuration): void
    {
        // only temporary files of the export, also if called by a subclass
        $resolvedPath = GeneralUtility::makeInstance(TemporaryFileDirectory::class)->resolveFile($filePath);
        if ($resolvedPath === null) {
            return;
        }
        $filePath = $resolvedPath;
        if ($this->headersSent()) {
            throw new \RuntimeException(
                'The file cannot be sent, since the headers of the response were already sent.',
                1797200302
            );
        }
        $cType = 'application/octet-stream';
        $fileName = 'file_' . time();
        $fileExt = '.dat';

        if (!empty($configuration['type'])) {
            $cType = $configuration['type'];
        }

        if (!empty($configuration['filename'])) {
            $fileName = $configuration['filename'];
        }

        if (!empty($configuration['fileExt'])) {
            $fileExt = $configuration['fileExt'];
            if ($fileExt[0] !== '.') {
                $fileExt = '.' . $fileExt;
            }
        }

        // the file is deleted also if the client aborts the download
        ignore_user_abort(true);
        register_shutdown_function(static function () use ($filePath): void {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        });
        $this->clearOutputBuffers();
        $this->sendHeader('Content-Description: File Transfer');
        $this->sendHeader('Content-Type: ' . $cType);
        $this->sendHeader('X-Content-Type-Options: nosniff');
        $this->sendHeader('Content-Disposition: attachment; filename="' . self::quoteFileName($fileName . $fileExt) . '"');
        $this->sendHeader('Expires: 0');
        $this->sendHeader('Cache-Control: must-revalidate');
        $this->sendHeader('Pragma: public');
        $this->sendHeader('Content-Length: ' . filesize($filePath));
        try {
            readfile($filePath);
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
        $this->terminate();
    }

    protected function sendHeader(string $header): void
    {
        header($header);
    }

    protected function headersSent(): bool
    {
        return headers_sent();
    }

    /**
     * Removes the output buffers, so that only the file is sent
     */
    protected function clearOutputBuffers(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    /**
     * Ends the request after the file has been sent
     */
    protected function terminate(): never
    {
        exit;
    }

    /**
     * The file name for the quoted string of `Content-Disposition`: control
     * characters are removed, `"` and `\` are escaped
     */
    private static function quoteFileName(string $fileName): string
    {
        return addcslashes((string)preg_replace('/[\x00-\x1f\x7f]/', '', $fileName), '"\\');
    }

    private static function isExistingLocalFile(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('/^[a-z][a-z0-9+.\-]+:/i', $path) === 1) {
            return false;
        }

        return file_exists($path);
    }
}
