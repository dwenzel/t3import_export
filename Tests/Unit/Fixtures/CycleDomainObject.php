<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures;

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

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Domain object in a cycle of relations, with a relation to a backend user
 * after the cycle (tests of DomainObjectTableCheck)
 */
class CycleDomainObject extends AbstractEntity
{
    /**
     * @var \CPSIT\T3importExport\Tests\Unit\Fixtures\CyclePartnerDomainObject|null
     */
    protected $partner;

    /**
     * @var \TYPO3\CMS\Extbase\Domain\Model\BackendUser|null
     */
    protected $owner;
}
