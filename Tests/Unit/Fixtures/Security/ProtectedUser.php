<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Model which the tests map to a protected table
 */
class ProtectedUser extends AbstractEntity
{
    protected string $username = '';
}
