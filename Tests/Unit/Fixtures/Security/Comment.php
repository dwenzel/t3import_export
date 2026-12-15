<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\Annotation\ORM\Lazy;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;

/**
 * Model with a lazy relation to a model which the tests map to a protected table
 */
class Comment extends AbstractEntity
{
    protected string $text = '';

    #[Lazy]
    protected ProtectedUser|LazyLoadingProxy|null $owner = null;
}
