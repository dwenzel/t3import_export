<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Finisher;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\Domain\Model\ResultInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Service\CacheService;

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
#[AsComponent('finisher.clear-cache@1')]
class ClearCache extends AbstractFinisher implements FinisherInterface, ConfigurableInterface
{
    /**
     * @var CacheService
     */
    protected $cacheService;

    /**
     * Injects the cache service
     */
    public function injectCacheService(CacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    /**
     *  Clears the page class depending on result and configuration
     *
     * Configuration examples (YAML):
     * 1. Clear all if any result
     * config:
     *   all: 1
     * 2. Clear selected pages (if any result)
     * config:
     *   pages: '1,3,5'
     * 3. Clear all if any result for a given class name
     * (the first item of the result must be an object of the given class)
     * config:
     *   classes:
     *     NameSpaced\ClassName\OfResult:
     *       all: 1
     * 4. Clear selected pages if any result for a given class name
     * (the first item of the result must be an object of the given class)
     * config:
     *   classes:
     *     NameSpaced\ClassName\OfResult:
     *       pages: '1,3,5'
     * @noinspection ReferencingObjectsInspection
     */
    public function process(array $configuration, array &$records, array|object &$result): bool
    {
        $items = $this->getResultItems($result);
        if ($items === []) {
            // nothing imported - do not clear any cache
            return true;
        }

        if ($this->shouldClearAll($configuration)) {
            $this->cacheService->clearPageCache();
            return true;
        }

        $pagesToClear = [];
        $this->addPagesToClear($configuration, $pagesToClear);

        if (
            isset($configuration['classes'])
            && is_array($configuration['classes'])
        ) {
            $firstItem = reset($items);
            $resultClass = is_object($firstItem) ? $firstItem::class : null;

            foreach ($configuration['classes'] as $key => $localConfig) {
                if ($key !== $resultClass) {
                    continue;
                }
                if ($this->shouldClearAll($localConfig)) {
                    $this->cacheService->clearPageCache();
                    return true;
                }

                $this->addPagesToClear($localConfig, $pagesToClear);
            }
        }

        if ((bool)$pagesToClear) {
            $this->cacheService->clearPageCache($pagesToClear);
        }

        return true;
    }

    /**
     * Returns the items of the result. The result is the task result of the
     * core or, for direct calls, an array.
     */
    protected function getResultItems(array|object $result): array
    {
        if (is_array($result)) {
            return $result;
        }
        if ($result instanceof ResultInterface) {
            return $result->toArray();
        }
        if ($result instanceof \Traversable) {
            return iterator_to_array($result, false);
        }

        return [];
    }

    /**
     * Tells whether all caches should be cleared
     * Returns true if $configuration['all'] can be interpreted as
     * 'true'
     *
     * @return bool
     */
    protected function shouldClearAll($configuration)
    {
        return isset($configuration['all'])
        && (bool)$configuration['all'];
    }

    protected function addPagesToClear($localConfig, &$pagesToClear)
    {
        if (isset($localConfig['pages'])) {
            $pages = GeneralUtility::intExplode(
                ',',
                $localConfig['pages'],
                true
            );
            $pagesToClear = array_unique(array_merge($pagesToClear, $pages));
        }
    }
}
