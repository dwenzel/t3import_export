<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Mapped to an allowed table in the tests, with a relation typed as ProtectedRecord
 */
class Team extends AbstractEntity
{
    /**
     * @var ObjectStorage<ProtectedRecord>
     */
    protected ObjectStorage $members;

    public function __construct()
    {
        $this->members = new ObjectStorage();
    }
}
