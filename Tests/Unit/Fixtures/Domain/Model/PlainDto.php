<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model;

/**
 * Plain class (no domain object) with a nested plain object
 */
class PlainDto
{
    public ?PlainNested $nested = null;

    public string $title = '';
}
