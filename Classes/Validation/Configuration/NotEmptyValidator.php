<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Validation\Configuration;

use TYPO3\CMS\Core\Utility\ArrayUtility;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2022 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/
class NotEmptyValidator implements ConfigurationValidatorInterface
{
    use ArrayAccessTrait;

    final public const string DEFAULT_DELIMITER = '/';
    final public const string DEFAULT_PATH = '';

    /**
     * @inheritDoc
     */
    public function isValid(array $config): bool
    {
        $value = $config;

        if (!empty($this->path)) {
            if (!ArrayUtility::isValidPath($config, $this->path, $this->delimiter)) {
                return false;
            }
            $value = ArrayUtility::getValueByPath(
                $config,
                $this->path,
                $this->delimiter
            );
        }
        return !empty($value);
    }
}
