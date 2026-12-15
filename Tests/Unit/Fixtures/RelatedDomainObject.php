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
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Domain object with relations to other domain objects (tests of
 * DomainObjectTableCheck)
 */
class RelatedDomainObject extends AbstractEntity
{
    /**
     * @var mixed
     */
    protected $owner;

    /**
     * @var ObjectStorage
     */
    protected $items;

    protected array $list = [];

    /**
     * Not initialised: skipped
     */
    protected ?object $notInitialised;

    /**
     * @var mixed
     */
    private $privateRelation;

    public function __construct()
    {
        $this->items = new ObjectStorage();
    }

    /**
     * @param mixed $owner
     */
    public function setOwner($owner): void
    {
        $this->owner = $owner;
    }

    public function getItems(): ObjectStorage
    {
        return $this->items;
    }

    public function setItems(ObjectStorage $items): void
    {
        $this->items = $items;
    }

    public function setList(array $list): void
    {
        $this->list = $list;
    }

    /**
     * @param mixed $privateRelation
     */
    public function setPrivateRelation($privateRelation): void
    {
        $this->privateRelation = $privateRelation;
    }
}
