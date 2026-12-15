<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Model which reaches a protected table through a related model
 */
class Thread extends AbstractEntity
{
    protected ?Comment $firstComment = null;
}
