<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Entity with a property without column (no TCA) of a plain class
 */
class TransientEntity extends AbstractEntity
{
    public ?PlainNested $helper = null;
}
