<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component;

use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\RenderContentInterface;
use CPSIT\T3importExport\Expression\ExpressionEvaluatorTrait;
use CPSIT\T3importExport\Expression\ResultView;
use CPSIT\T3importExport\RenderContentTrait;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\Exception\ContentRenderingException;

/***************************************************************
 *  Copyright notice
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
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
 * Class AbstractComponent
 */
abstract class AbstractComponent implements ConfigurableInterface, RenderContentInterface
{
    use ConfigurableTrait;
    use RenderContentTrait;
    use ExpressionEvaluatorTrait;

    /**
     * Tells if the component is disabled
     *
     * `disable` may be
     * - `1` or `true`
     * - an array with `if.result.hasMessage` (comma separated message ids)
     * - an array with `expression`: evaluated with the variables `record` and
     *   `result` (a read-only `ResultView` of the task result or null)
     * - a content object (deprecated, see #75)
     *
     * @throws ContentRenderingException
     */
    public function isDisabled(array $configuration, array $record = [], ?TaskResult $result = null): bool
    {
        if (!isset($configuration['disable'])) {
            return false;
        }

        $disable = $configuration['disable'];
        if ($disable === true || $disable === 1 || $disable === '1') {
            return true;
        }
        if (is_array($disable)) {
            if (isset($disable['if']['result']['hasMessage'])) {
                $messageIds = GeneralUtility::intExplode(
                    ',',
                    (string)$disable['if']['result']['hasMessage'],
                    true
                );
                foreach ($messageIds as $id) {
                    if ($result instanceof TaskResult && $result->hasMessageWithId($id)) {
                        return true;
                    }
                }
            }

            if (isset($disable['expression'])) {
                return $this->getExpressionEvaluator()->isTrue(
                    (string)$disable['expression'],
                    [
                        'record' => $record,
                        'result' => $result instanceof TaskResult ? new ResultView($result) : null,
                    ]
                );
            }

            DeprecationUtility::trigger(
                'Disabling components with TypoScript content objects is deprecated since 3.1 and will be removed in 4.0. Use disable.expression instead.'
            );

            return $this->renderContent($record, $disable) === '1';
        }

        return false;
    }
}
