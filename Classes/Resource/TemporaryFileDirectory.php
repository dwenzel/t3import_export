<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Resource;

/**
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Directory of the temporary export files: `transient/t3import_export/` of
 * the var directory (`Environment::getVarPath()`), outside of the public
 * directory in Composer installations. File names are random.
 */
class TemporaryFileDirectory
{
    public const RELATIVE_PATH = 'transient/t3import_export/';

    /**
     * @return string absolute path with trailing slash
     */
    public function getPath(): string
    {
        return Environment::getVarPath() . '/' . self::RELATIVE_PATH;
    }

    /**
     * Creates the directory if it does not exist
     *
     * @return string absolute path with trailing slash
     * @throws \RuntimeException if the directory cannot be created
     */
    public function create(): string
    {
        $path = $this->getPath();
        if (!is_dir($path)) {
            GeneralUtility::mkdir_deep($path);
        }

        return $path;
    }

    /**
     * A random file name (32 hexadecimal characters)
     */
    public function createFileName(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Real path of a regular file in this directory or below it
     *
     * @param mixed $path path or \SplFileInfo
     * @return string|null real path, null if the path is not a regular file in this directory
     */
    public function resolveFile($path): ?string
    {
        if ($path instanceof \SplFileInfo) {
            $path = $path->getPathname();
        }
        if (!is_string($path) || $path === '' || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            return null;
        }
        // no stream wrappers (php://, phar:// ...), a drive letter is allowed
        if (preg_match('/^[a-z][a-z0-9+.\-]+:/i', $path)) {
            return null;
        }
        $directory = realpath($this->getPath());
        $file = realpath($path);
        if ($directory === false || $file === false || !is_file($file)) {
            return null;
        }
        if (!str_starts_with($file, rtrim($directory, '/\\') . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $file;
    }
}
