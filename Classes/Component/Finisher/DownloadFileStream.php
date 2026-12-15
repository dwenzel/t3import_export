<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Finisher;

use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\FileDownload;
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
/**
 * Sends the file of the task result as download, deletes the file and ends
 * the request.
 *
 * Only files written by `DataTargetFileStream` (and `DataTargetXMLStream`)
 * are sent: the info of the result must be a `FileInfo` object of a regular
 * file in the directory of the temporary files (see `TemporaryFileDirectory`).
 */
class DownloadFileStream extends AbstractFinisher implements FinisherInterface
{
    public const ERROR_FILE_NOT_ALLOWED = 1795400301;

    /**
     * @return bool false if the result has no file, true after sending the file
     * @throws InvalidArgumentException if the file of the result is not in the directory of the temporary files
     * @throws \RuntimeException if headers have already been sent (see FileDownload)
     * @noinspection ReferencingObjectsInspection
     */
    public function process(array $configuration, array &$records, array|object &$result): bool
    {
        if (!$result instanceof TaskResult) {
            return false;
        }
        $info = $result->getInfo();
        $temporaryFileDirectory = GeneralUtility::makeInstance(TemporaryFileDirectory::class);
        $filePath = $info instanceof FileInfo ? $temporaryFileDirectory->resolveFile($info) : null;
        if ($filePath === null) {
            if ($this->isExistingLocalFile($info)) {
                throw new InvalidArgumentException(
                    'The file of the result is not sent: only files of DataTargetFileStream in '
                    . TemporaryFileDirectory::RELATIVE_PATH . ' of the var directory can be downloaded.',
                    self::ERROR_FILE_NOT_ALLOWED
                );
            }

            return false;
        }

        $this->prepareFileToDownload($filePath, $configuration);

        return true;
    }

    private function isExistingLocalFile(mixed $info): bool
    {
        if ($info instanceof \SplFileInfo) {
            $info = $info->getPathname();
        }
        if (!is_string($info) || $info === '' || str_contains($info, "\0")) {
            return false;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]+:/i', $info) === 1) {
            return false;
        }

        return file_exists($info);
    }

    /**
     * Sends the file, deletes it and ends the request
     *
     * @param string $filePath real path of a file in the directory of the temporary files
     */
    protected function prepareFileToDownload(string $filePath, array $configuration): void
    {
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

        GeneralUtility::makeInstance(FileDownload::class)->send(
            $filePath,
            [
                'Content-Description' => 'File Transfer',
                'Content-Type' => $cType,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'attachment; filename="' . addcslashes($fileName . $fileExt, '"\\') . '"',
                'Expires' => '0',
                'Cache-Control' => 'must-revalidate',
                'Pragma' => 'public',
            ]
        );
    }
}
