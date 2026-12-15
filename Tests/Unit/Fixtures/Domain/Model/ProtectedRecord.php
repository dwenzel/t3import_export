<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Mapped to a protected table in the tests
 */
class ProtectedRecord extends AbstractEntity
{
    protected string $title = '';
}
