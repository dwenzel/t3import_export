<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Factory;

use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\T3importExport\Configuration\Extension;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Creates the component registry of the core with the extension setting
 * `allowClassNames` (default true).
 *
 * With `allowClassNames` off, tasks reference components only by registered
 * names: identifiers and short names (see Documentation/Developer/Components.rst).
 * The registrations are added to the service definition of the registry
 * when the container is built (ComponentPass of the core, Services.yaml).
 */
final readonly class ComponentRegistryFactory
{
    public const string SETTING_ALLOW_CLASS_NAMES = 'allowClassNames';

    public function __construct(private ExtensionConfiguration $extensionConfiguration) {}

    public function create(): ComponentRegistry
    {
        return new ComponentRegistry($this->allowClassNames());
    }

    public function allowClassNames(): bool
    {
        try {
            $value = $this->extensionConfiguration->get(Extension::KEY, self::SETTING_ALLOW_CLASS_NAMES);
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return true;
        }

        if (\is_bool($value)) {
            return $value;
        }
        if (\is_int($value) || \is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        }

        return true;
    }
}
