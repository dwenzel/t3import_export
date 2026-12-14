<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Model with a transient property (no column map) typed as a plain class
 * which has a property typed as a model stored in a protected table
 */
class Note extends AbstractEntity
{
    protected ?PlainNested $transient = null;
}
