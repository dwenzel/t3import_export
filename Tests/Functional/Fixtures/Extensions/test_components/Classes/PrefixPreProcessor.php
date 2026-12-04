<?php

declare(strict_types=1);

namespace Acme\TestComponents;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;

/**
 * Adds a prefix to the value of a field. Registered with the attribute.
 */
#[AsComponent('processor.acme.prefix@1')]
final class PrefixPreProcessor implements PreProcessorInterface, ConfigurableInterface
{
    use ConfigurableTrait;

    public function isConfigurationValid(array $configuration): bool
    {
        return isset($configuration['field']) && \is_string($configuration['field'])
            && \is_string($configuration['prefix'] ?? '');
    }

    public function process(array $record): array
    {
        $field = $this->configuration['field'];
        if (isset($record[$field]) && \is_string($record[$field])) {
            $record[$field] = ($this->configuration['prefix'] ?? '') . $record[$field];
        }

        return $record;
    }
}
