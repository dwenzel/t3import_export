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
     * URLs are loaded only with http and https and only from hosts in
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']`
     * (see `FileSourceGuard`). Redirects are followed by the `UrlSourceLoader`,
     * which checks every target.
     *
     * @param array $configuration Must contain a file or url key as resource path
     * @return mixed|null Loaded resource
     * @throws InvalidArgumentException if the URL or a redirect is not allowed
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

        $absoluteFilePath = $this->getAbsoluteFilePath($resourcePath);
        if ($absoluteFilePath && is_file($absoluteFilePath) === true) {
            $resource = file_get_contents($absoluteFilePath);
        }

        return $resource;
    }
}
