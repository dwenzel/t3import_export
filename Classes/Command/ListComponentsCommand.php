<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Command;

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

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentIdentifier;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the components registered in the component registry: identifiers
 * and short names with role and class, marked if deprecated, and the default
 * classes of the roles.
 */
#[AsCommand(
    name: ListComponentsCommand::DEFAULT_NAME,
    description: ListComponentsCommand::MESSAGE_DESCRIPTION_COMMAND
)]
class ListComponentsCommand extends Command
{
    final public const string DEFAULT_NAME = 't3import-export:components';
    final public const string MESSAGE_DESCRIPTION_COMMAND = 'Lists the registered component identifiers with role and class.';
    final public const string OPTION_ROLE = 'role';
    final public const string OPTION_FORMAT = 'format';
    final public const string FORMAT_TABLE = 'table';
    final public const string FORMAT_JSON = 'json';

    public function __construct(protected readonly ComponentRegistryInterface $registry)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                self::OPTION_ROLE,
                'r',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Only components of this role: the prefix of its identifiers (e.g. processor) or its key in a task (e.g. preProcessors); can be repeated'
            )
            ->addOption(
                self::OPTION_FORMAT,
                'f',
                InputOption::VALUE_REQUIRED,
                'Output format: table or json',
                self::FORMAT_TABLE
            )
            ->setHelp(
                'Lists the identifiers and short names that are registered for each role, with the class they resolve to.'
                . ' Deprecated identifiers are marked with the identifier to use instead. The default class of a role'
                . ' (used if a task names no component) is marked as well.'
                . ' The adapters of the extension (DataSourceDB, DataTargetDB, DataSourceQueue, DataTargetQueue) have no'
                . ' identifier and are listed with their short names. Deprecated classes without identifier are not listed;'
                . ' they are referenced by class name.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // errors go to the error output, so that the output of --format=json
        // stays JSON
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $format = (string)$input->getOption(self::OPTION_FORMAT);
        if (!in_array($format, [self::FORMAT_TABLE, self::FORMAT_JSON], true)) {
            $errorOutput->writeln(sprintf('<error>Invalid format "%s". Use table or json.</error>', $format));
            return Command::INVALID;
        }

        $roles = [];
        foreach ((array)$input->getOption(self::OPTION_ROLE) as $value) {
            $role = self::parseRole((string)$value);
            if (!$role instanceof ComponentRole) {
                $errorOutput->writeln(sprintf(
                    '<error>Invalid role "%s". Use one of: %s; or a task key: %s.</error>',
                    $value,
                    implode(', ', array_map(static fn(ComponentRole $role): string => $role->prefix(), ComponentRole::cases())),
                    implode(', ', array_map(static fn(ComponentRole $role): string => $role->taskKey(), ComponentRole::cases()))
                ));
                return Command::INVALID;
            }
            $roles[$role->value] = $role;
        }
        if ($roles === []) {
            $roles = ComponentRole::cases();
        }

        $rows = [];
        foreach (ComponentRole::cases() as $role) {
            if (in_array($role, $roles, true)) {
                array_push($rows, ...$this->collect($role));
            }
        }

        if ($format === self::FORMAT_JSON) {
            $output->writeln((string)json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return Command::SUCCESS;
        }

        if ($rows === []) {
            $output->writeln('No components found.');
            return Command::SUCCESS;
        }
        $table = new Table($output);
        $table->setHeaders(['Role', 'Task key', 'Identifier', 'Class', 'Notes']);
        foreach ($rows as $row) {
            $table->addRow([$row['role'], $row['taskKey'], $row['name'] ?? '-', $row['class'], implode('; ', self::notes($row))]);
        }
        $table->render();

        return Command::SUCCESS;
    }

    /**
     * @return list<array{role: string, taskKey: string, name: string|null, class: string, shortName: bool, deprecated: bool, replacement: string|null, default: bool}>
     */
    protected function collect(ComponentRole $role): array
    {
        $interface = $role->interface();
        $default = $this->resolveDefault($role);
        $registered = $this->registry->getRegistered($interface);
        ksort($registered, SORT_STRING);

        $rows = [];
        $defaultListed = false;
        foreach ($registered as $name => $className) {
            $name = (string)$name;
            $deprecation = self::deprecationOf($className, $name);
            $isDefault = $default !== null && $className === $default;
            $defaultListed = $defaultListed || $isDefault;
            $rows[] = [
                'role' => $role->prefix(),
                'taskKey' => $role->taskKey(),
                'name' => $name,
                'class' => $className,
                'shortName' => !ComponentIdentifier::isValid($name),
                'deprecated' => $deprecation !== false,
                'replacement' => is_string($deprecation) && $deprecation !== '' ? $deprecation : null,
                'default' => $isDefault,
            ];
        }
        if ($default !== null && !$defaultListed) {
            $rows[] = [
                'role' => $role->prefix(),
                'taskKey' => $role->taskKey(),
                'name' => null,
                'class' => $default,
                'shortName' => false,
                'deprecated' => false,
                'replacement' => null,
                'default' => true,
            ];
        }

        return $rows;
    }

    /**
     * The default class of a role, or null if none is set.
     */
    protected function resolveDefault(ComponentRole $role): ?string
    {
        try {
            return $this->registry->resolve($role->interface());
        } catch (InvalidConfigurationException) {
            return null;
        }
    }

    /**
     * The registry does not tell if a name is deprecated. The deprecation is
     * read from the `#[AsComponent]` attribute of the class for this
     * identifier: false, true or the identifier to use instead.
     */
    protected static function deprecationOf(string $className, string $name): bool|string
    {
        if (!class_exists($className)) {
            return false;
        }
        foreach ((new \ReflectionClass($className))->getAttributes(AsComponent::class) as $attribute) {
            $component = $attribute->newInstance();
            if ($component->identifier === $name) {
                return $component->deprecated;
            }
        }

        return false;
    }

    /**
     * @param array{shortName: bool, deprecated: bool, replacement: string|null, default: bool} $row
     * @return list<string>
     */
    protected static function notes(array $row): array
    {
        $notes = [];
        if ($row['default']) {
            $notes[] = 'default';
        }
        if ($row['shortName']) {
            $notes[] = 'short name';
        }
        if ($row['deprecated']) {
            $notes[] = $row['replacement'] !== null ? sprintf('deprecated, use %s', $row['replacement']) : 'deprecated';
        }

        return $notes;
    }

    protected static function parseRole(string $value): ?ComponentRole
    {
        foreach (ComponentRole::cases() as $role) {
            if ($value === $role->prefix() || $value === $role->taskKey()) {
                return $role;
            }
        }

        return null;
    }
}
