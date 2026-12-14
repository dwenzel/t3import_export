<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Repository;

use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedEntity;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * Repository whose name refers to a class that does not exist
 * (`Domain\Model\BackendUser`); it manages `ProtectedEntity`
 *
 * @extends Repository<ProtectedEntity>
 */
class BackendUserRepository extends Repository
{
    public function __construct()
    {
        parent::__construct();
        $this->objectType = ProtectedEntity::class;
    }
}
