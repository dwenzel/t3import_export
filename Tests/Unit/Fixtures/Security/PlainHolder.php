<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Security;

/**
 * Plain class (no domain object) with a nested plain class
 */
class PlainHolder
{
    public ?PlainNested $nested = null;
    public string $title = '';
}
