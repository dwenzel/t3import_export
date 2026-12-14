<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

/**
 * Plain class with a property typed as domain object
 */
class PlainNested
{
    public ?ProtectedEntity $owner = null;
}
