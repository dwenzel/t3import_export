<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Validation\Configuration;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2026 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use CPSIT\ImportExportCore\Exception\ImportExportExceptionInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentIdentifier;
use CPSIT\ImportExportCore\Factory\ComponentIdentifierRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\ImportExportCore\Schema\ComponentConfigurationValidatorInterface;
use CPSIT\T3importExport\Security\RawSqlOptions;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Checks the components of tasks against the JSON schemas of their
 * identifiers, as the component factory of the core does when the
 * validation at runtime is enabled, without creating the components.
 *
 * For each component, the class is resolved like in the component factory
 * (identifier, short name, class name, or the default class of the role).
 * The schema is looked up by the identifier in `class` or `component`, or
 * else by the identifier registered for the class. Components without
 * identifier or schema, e.g. of other packages, are reported as not checked.
 * A component referenced by class name or short name gets a notice with its
 * identifier. A task whose configuration refers to a protected table (see
 * `Security\TableAccessCheck`) gets an error.
 */
class TaskConfigurationCheck
{
    public function __construct(
        protected readonly ComponentRegistryInterface $registry,
    ) {}

    /**
     * @param array<array-key, mixed> $tasks tasks by type (`import`, `export`) and identifier, see `ConfigurationHandler::getTasks()`
     * @param list<string> $onlyTasks identifiers of the tasks to check; all if empty
     * @return list<ComponentCheckResult>
     */
    public function check(array $tasks, ComponentConfigurationValidatorInterface $validator, array $onlyTasks = []): array
    {
        $results = [];
        foreach ($tasks as $type => $tasksOfType) {
            if (!is_array($tasksOfType)) {
                continue;
            }
            foreach ($tasksOfType as $task => $settings) {
                $task = (string)$task;
                if ($onlyTasks !== [] && !in_array($task, $onlyTasks, true)) {
                    continue;
                }
                array_push($results, ...$this->checkTask((string)$type, $task, $settings, $validator));
                $protectedTableResult = $this->checkProtectedTables((string)$type, $task, $settings);
                if ($protectedTableResult !== null) {
                    $results[] = $protectedTableResult;
                }
            }
        }

        return $results;
    }

    /**
     * @return list<ComponentCheckResult>
     */
    protected function checkTask(string $type, string $task, mixed $settings, ComponentConfigurationValidatorInterface $validator): array
    {
        if (!is_array($settings)) {
            return [new ComponentCheckResult($type, $task, '', null, null, ['The task must be a map.'])];
        }
        $results = [];
        foreach (ComponentRole::cases() as $role) {
            $key = $role->taskKey();
            if (!$role->isList()) {
                if (!isset($settings[$key])) {
                    $results[] = new ComponentCheckResult($type, $task, $key, null, null, [sprintf('The task has no %s.', $key)]);
                    continue;
                }
                $results[] = $this->checkComponent($type, $task, $key, $role, $settings[$key], $validator);
                continue;
            }
            $components = $settings[$key] ?? [];
            if (!is_array($components)) {
                $results[] = new ComponentCheckResult($type, $task, $key, null, null, [sprintf('%s must be a list or a map of components.', $key)]);
                continue;
            }
            foreach ($components as $position => $component) {
                $results[] = $this->checkComponent($type, $task, $key . '.' . $position, $role, $component, $validator);
            }
        }

        return $results;
    }

    protected function checkComponent(
        string $type,
        string $task,
        string $location,
        ComponentRole $role,
        mixed $settings,
        ComponentConfigurationValidatorInterface $validator
    ): ComponentCheckResult {
        if (!is_array($settings)) {
            return new ComponentCheckResult($type, $task, $location, null, null, ['The component must be a map.']);
        }
        $class = $this->valueOrNull($settings['class'] ?? null);
        $component = $this->valueOrNull($settings['component'] ?? null);
        $name = $component ?? $class;
        if ($class !== null && $component !== null) {
            return new ComponentCheckResult($type, $task, $location, null, null, ['"class" and "component" must not both be set; "component" is a synonym of "class".']);
        }
        if ($name !== null && !is_string($name)) {
            return new ComponentCheckResult($type, $task, $location, null, null, [sprintf('"%s" must be a string.', $component !== null ? 'component' : 'class')]);
        }
        $configuration = $settings['config'] ?? [];
        if (!is_array($configuration)) {
            return new ComponentCheckResult($type, $task, $location, $name, null, ['"config" must be a map.']);
        }

        $notices = [];
        set_error_handler(static function (int $level, string $message) use (&$notices): bool {
            $notices[] = $message;
            return true;
        }, E_USER_DEPRECATED);
        try {
            $className = $this->registry->resolve($role->interface(), $name);
        } catch (ImportExportExceptionInterface $exception) {
            return new ComponentCheckResult($type, $task, $location, $name, null, [$exception->getMessage()], $notices);
        } finally {
            restore_error_handler();
        }

        try {
            $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
            $tableAccessCheck->assertRawSqlAllowed(RawSqlOptions::of($className, $configuration), 'The configuration of the component');
            $tableAccessCheck->assertComponentClassesAllowed($className, $configuration, 'The configuration of the component');
        } catch (InvalidConfigurationException $exception) {
            if ($exception->getCode() !== TableAccessCheck::ERROR_CLASS_NOT_FOUND) {
                return new ComponentCheckResult($type, $task, $location, $name, null, [$exception->getMessage() . ' The task cannot be run.'], $notices);
            }
            // e.g. a class of an extension that is not installed here
            $notices[] = $exception->getMessage() . ' The task cannot be run without it.';
        }

        $identifier = $name !== null && ComponentIdentifier::isValid($name) ? $name : null;
        if ($identifier === null && $this->registry instanceof ComponentIdentifierRegistryInterface) {
            $identifier = $this->registry->identifierOf($role->interface(), $className);
            if ($identifier !== null && $name !== null) {
                $notices[] = sprintf('Referenced by %s; the identifier is "%s".', str_contains($name, '\\') ? 'class name' : 'name', $identifier);
            }
        }
        if ($identifier === null) {
            return new ComponentCheckResult(
                $type,
                $task,
                $location,
                $name,
                null,
                [],
                $notices,
                sprintf('The class "%s" has no identifier.', $className)
            );
        }
        if (!$validator->hasSchema($identifier)) {
            return new ComponentCheckResult($type, $task, $location, $name, $identifier, [], $notices, 'There is no schema for the identifier.');
        }

        try {
            $violations = $validator->validate($identifier, $configuration);
        } catch (ImportExportExceptionInterface $exception) {
            return new ComponentCheckResult($type, $task, $location, $name, $identifier, [$exception->getMessage()], $notices);
        }
        $errors = [];
        foreach ($violations as $violation) {
            $errors[] = $violation->describePath() . ': ' . $violation->message;
        }

        return new ComponentCheckResult($type, $task, $location, $name, $identifier, $errors, $notices);
    }

    /**
     * An error if the configuration of the task refers to a protected table:
     * the task factory refuses such a task, see `TableAccessCheck`
     */
    private function checkProtectedTables(string $type, string $task, mixed $settings): ?ComponentCheckResult
    {
        $table = GeneralUtility::makeInstance(TableAccessCheck::class)->findDeniedTableInTask($settings);
        if ($table === null) {
            return null;
        }

        return new ComponentCheckResult($type, $task, '', null, null, [
            sprintf('The configuration of the task refers to the table "%s", which is protected: import and export tasks cannot read or write it. The task cannot be run.', $table),
        ]);
    }

    /**
     * Empty values count as not set, as in the component factory of the core
     */
    protected function valueOrNull(mixed $value): mixed
    {
        return $value === null || $value === '' || $value === false ? null : $value;
    }
}
