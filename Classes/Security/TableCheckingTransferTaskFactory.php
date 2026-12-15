<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\ImportExportCore\Domain\Model\TransferTask;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentFactoryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;

/**
 * Task factory of the core that refuses a task whose configuration refers to
 * a protected table (see `TableAccessCheck`), before any component of the task
 * is created. The display text of the task (`label`, `description`) is not
 * searched. It also refuses SQL in options without `allowRawSql` (see
 * `RawSqlOptions`) and the domain object classes of the Extbase components
 * that are stored in protected tables or do not exist.
 *
 * It is registered as the service `CPSIT\ImportExportCore\Factory\TransferTaskFactory`,
 * so the commands, the scheduler, the backend modules and the set factory of
 * the core create tasks with it.
 */
final class TableCheckingTransferTaskFactory extends TransferTaskFactory
{
    private readonly TableAccessCheck $tableAccessCheck;

    public function __construct(
        ComponentFactoryInterface $componentFactory,
        ?TableAccessCheck $tableAccessCheck = null,
        private readonly ?ComponentRegistryInterface $componentRegistry = null,
    ) {
        parent::__construct($componentFactory);
        $this->tableAccessCheck = $tableAccessCheck ?? new TableAccessCheck();
    }

    /**
     * @param array<string, mixed> $settings
     * @throws InvalidConfigurationException if the configuration is invalid
     *                                       or refers to a protected table
     */
    #[\Override]
    public function create(string $identifier, array $settings): TransferTask
    {
        // the display text of the task is not searched
        $this->tableAccessCheck->assertConfigurationAllowed(
            array_diff_key($settings, array_flip(TableAccessCheck::TASK_DISPLAY_KEYS)),
            sprintf('The configuration of task "%s"', $identifier)
        );
        $this->assertRawSqlAllowed($identifier, $settings);

        return parent::create($identifier, $settings);
    }

    /**
     * Refuses raw SQL options of the components (see `RawSqlOptions`),
     * unless they are allowed, see `TableAccessCheck::assertRawSqlAllowed()`
     *
     * @param array<string, mixed> $settings
     * @throws InvalidConfigurationException if a raw SQL option is refused
     */
    private function assertRawSqlAllowed(string $identifier, array $settings): void
    {
        foreach (ComponentRole::cases() as $role) {
            $entries = $settings[$role->taskKey()] ?? null;
            if (!\is_array($entries)) {
                continue;
            }
            if (!$role->isList()) {
                $entries = [$entries];
            }
            foreach ($entries as $key => $component) {
                if (!\is_array($component) || !\is_array($component['config'] ?? [])) {
                    continue;
                }
                $className = $this->componentClass($role->interface(), $component);
                if ($className === null) {
                    continue;
                }
                $subject = sprintf(
                    'The configuration of task "%s" (%s%s)',
                    $identifier,
                    $role->taskKey(),
                    $role->isList() ? '.' . $key : ''
                );
                $this->tableAccessCheck->assertRawSqlAllowed(RawSqlOptions::of($className, $component['config'] ?? []), $subject);
                $this->tableAccessCheck->assertComponentClassesAllowed($className, $component['config'] ?? [], $subject);
            }
        }
    }

    /**
     * The class of a component as the registry resolves it, or null if it
     * cannot be resolved (the factory of the core reports that); no
     * deprecation is triggered here
     *
     * @param array<array-key, mixed> $component
     */
    private function componentClass(string $interface, array $component): ?string
    {
        if ($this->componentRegistry === null) {
            return null;
        }
        // empty values count as not set, as in the component factory of the core
        $name = self::valueOrNull($component['component'] ?? null) ?? self::valueOrNull($component['class'] ?? null);
        if ($name === null) {
            try {
                return $this->componentRegistry->resolve($interface);
            } catch (\Throwable) {
                return null;
            }
        }
        if (!\is_string($name)) {
            return null;
        }
        $registered = $this->componentRegistry->getRegistered($interface);
        if (isset($registered[$name])) {
            return $registered[$name];
        }
        $className = ltrim($name, '\\');

        return class_exists($className) ? $className : null;
    }

    private static function valueOrNull(mixed $value): mixed
    {
        return $value === null || $value === '' || $value === false ? null : $value;
    }
}
