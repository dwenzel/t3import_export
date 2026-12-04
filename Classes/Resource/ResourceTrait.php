<?php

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

use CPSIT\T3importExport\Exception\InvalidArgumentException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

trait ResourceTrait
{

    /**
     * Wrapper method for testing purposes
     *
     * @param $path
     * @return string
     * @codeCoverageIgnore
     */
    protected function getAbsoluteFilePath($path)
    {
        return GeneralUtility::getFileAbsFileName($path);
    }

    /**
     * Loads a resource from file or URL
     *
     * URLs (`scheme://...`, also as `file`) are loaded only with http and
     * https and only from hosts in
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
     * (see `FileSourceGuard`). Redirects are followed by the `UrlSourceLoader`,
     * which checks every target. Local files are read only from the
     * directories in `fileSourceDirectories`.
     *
     * @param array $configuration Must contain a file or url key as resource path
     * @return mixed|null Loaded resource; null if it does not exist or cannot be loaded
     * @throws InvalidArgumentException if the URL, a redirect or the file is not allowed
     */
    public function loadResource(array $configuration)
    {
        $resource = null;
        $resourcePath = '';
        if (isset($configuration['file'])) {
            $resourcePath = $configuration['file'];
        }

        if (isset($configuration['url'])) {
            $resourcePath = $configuration['url'];
        }

        $resourcePath = (string)$resourcePath;
        if (FileSourceGuard::isUrl($resourcePath)) {
            // only http(s) URLs of allowed hosts; every redirect is checked
            $stream = (new UrlSourceLoader(
                GeneralUtility::makeInstance(RequestFactory::class),
                new FileSourceGuard()
            ))->open($resourcePath);

            return $stream === null ? null : $stream->getContents();
        }

        if (trim($resourcePath) === '') {
            return null;
        }
        $file = $this->resolveResourceFile($resourcePath);
        if ($file !== null) {
            $resource = file_get_contents($file);
        }

        return $resource;
    }

    /**
     * Real path of a local file of the configuration. Files are read only
     * from the directories in
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
     * (see `FileSourceGuard`), also for `EXT:` paths.
     *
     * @return string|null real path; null if the file does not exist
     * @throws InvalidArgumentException if the path is not allowed
     */
    protected function resolveResourceFile(string $path): ?string
    {
        $realPath = (new FileSourceGuard())->resolveConfiguredFile($path);

        return is_file($realPath) ? $realPath : null;
    }
}
