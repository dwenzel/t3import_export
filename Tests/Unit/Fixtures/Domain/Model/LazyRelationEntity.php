<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\Attribute\ORM\Lazy;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;

/**
 * Entity with lazy relations, which are not loaded when it is read
 */
class LazyRelationEntity extends AbstractEntity
{
    #[Lazy]
    public ProtectedEntity|LazyLoadingProxy|null $owner = null;

    #[Lazy]
    public RelatedEntity|LazyLoadingProxy|null $other = null;
}
