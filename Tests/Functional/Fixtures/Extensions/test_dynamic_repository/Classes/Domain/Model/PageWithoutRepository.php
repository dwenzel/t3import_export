<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Fixtures\Extensions\test_dynamic_repository\Classes\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

class PageWithoutRepository extends AbstractEntity
{
    protected string $title = '';

    public function getTitle(): string
    {
        return $this->title;
    }
}
