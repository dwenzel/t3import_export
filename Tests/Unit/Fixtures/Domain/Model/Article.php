<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Mapped to an allowed table in the tests, with relations
 */
class Article extends AbstractEntity
{
    protected ?Article $parent = null;

    protected mixed $owner = null;

    /**
     * @var ObjectStorage<AbstractEntity>
     */
    protected ObjectStorage $editors;

    protected array $items = [];

    public function __construct()
    {
        $this->editors = new ObjectStorage();
    }

    public function setParent(?Article $parent): void
    {
        $this->parent = $parent;
    }

    public function setOwner(mixed $owner): void
    {
        $this->owner = $owner;
    }

    public function setEditors(ObjectStorage $editors): void
    {
        $this->editors = $editors;
    }

    public function setItems(array $items): void
    {
        $this->items = $items;
    }
}
