<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Model with a group relation (no child table in the column map) to a model
 * which reaches a protected table
 */
class Board extends AbstractEntity
{
    protected ?Thread $topThread = null;
}
