<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Entity with related objects: a single object, an object storage and a list
 */
class RelatedEntity extends AbstractEntity
{
    public ?object $related = null;

    public ?RelatedEntity $parent = null;

    /**
     * @var ObjectStorage<AbstractEntity>
     */
    public ObjectStorage $items;

    /**
     * @var list<mixed>
     */
    public array $list = [];

    public function __construct()
    {
        $this->items = new ObjectStorage();
    }
}
