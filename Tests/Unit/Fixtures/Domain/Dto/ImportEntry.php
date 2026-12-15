<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Dto;

use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedRecord;

/**
 * Plain class with a property typed as a model mapped to a protected table in the tests
 */
class ImportEntry
{
    private mixed $value = null;

    public ?ProtectedRecord $record = null;

    public function __construct(mixed $value = null)
    {
        $this->value = $value;
    }
}
