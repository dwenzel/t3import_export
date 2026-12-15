<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Model with relations, mapped to an ordinary table in the tests
 */
class Article extends AbstractEntity
{
    public ?object $author = null;

    public ?Article $parent = null;

    public ObjectStorage $related;

    public array $list = [];

    public mixed $lazy = null;

    public function __construct()
    {
        $this->related = new ObjectStorage();
    }
}
