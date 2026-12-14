<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Dto\ImportBundle;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Mapped to an allowed table in the tests, with a transient property (no
 * column map) typed as a plain class
 */
class Order extends AbstractEntity
{
    protected ?ImportBundle $bundle = null;
}
