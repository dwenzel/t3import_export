<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

/**
 * Plain class with a property typed as a model stored in a protected table
 */
class PlainNested
{
    private ?ProtectedUser $user = null;

    public function setUser(ProtectedUser $user): void
    {
        $this->user = $user;
    }
}
