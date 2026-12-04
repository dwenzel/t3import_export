<?php

declare(strict_types=1);

namespace Acme\TestComponentsDuplicate;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;

/**
 * Declares the identifier of `Acme\TestComponents\PrefixPreProcessor` a
 * second time, without `replace`: the container build fails.
 */
#[AsComponent('processor.acme.prefix@1')]
final class OtherPrefixPreProcessor implements PreProcessorInterface
{
    public function process(array $record): array
    {
        return $record;
    }
}
