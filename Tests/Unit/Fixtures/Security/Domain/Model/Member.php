<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * Model with a repository, mapped to a table in the tests
 */
class Member extends AbstractEntity
{
    protected string $name = '';
}
