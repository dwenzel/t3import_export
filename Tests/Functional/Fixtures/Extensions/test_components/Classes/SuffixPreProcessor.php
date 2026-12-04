<?php

declare(strict_types=1);

namespace Acme\TestComponents;

use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;

/**
 * Adds a suffix to the value of a field. Registered with the tag
 * `import_export.component` in Configuration/Services.yaml, as for a class
 * one does not own.
 */
final class SuffixPreProcessor implements PreProcessorInterface, ConfigurableInterface
{
    use ConfigurableTrait;

    public function isConfigurationValid(array $configuration): bool
    {
        return isset($configuration['field']) && \is_string($configuration['field'])
            && \is_string($configuration['suffix'] ?? '');
    }

    public function process(array $record): array
    {
        $field = $this->configuration['field'];
        if (isset($record[$field]) && \is_string($record[$field])) {
            $record[$field] .= $this->configuration['suffix'] ?? '';
        }

        return $record;
    }
}
