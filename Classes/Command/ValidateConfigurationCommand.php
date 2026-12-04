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

use CPSIT\ImportExportCore\Configuration\ConfigurationHandler;
use CPSIT\ImportExportCore\Configuration\YamlConfigurationLoader;
use CPSIT\ImportExportCore\Schema\ComponentConfigurationValidatorInterface;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use CPSIT\ImportExportCore\Schema\JsonSchemaConfigurationValidator;
use CPSIT\T3importExport\Validation\Configuration\ComponentCheckResult;
use CPSIT\T3importExport\Validation\Configuration\TaskConfigurationCheck;
use Opis\JsonSchema\CompliantValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the configuration of the tasks against the JSON schemas of the
 * components (core and extension), see Documentation/Schemas.md.
 * Requires opis/json-schema.
 */
#[AsCommand(
    name: ValidateConfigurationCommand::DEFAULT_NAME,
    description: ValidateConfigurationCommand::MESSAGE_DESCRIPTION_COMMAND
)]
class ValidateConfigurationCommand extends Command
{
    final public const string DEFAULT_NAME = 't3import-export:config:validate';
    final public const string MESSAGE_DESCRIPTION_COMMAND = 'Checks the configuration of the tasks against the JSON schemas of the components.';
    final public const string OPTION_YAML_CONFIG = 'yaml-config';
    final public const string OPTION_TASK = 'task';
    final public const string MESSAGE_MISSING_LIBRARY = 'The check requires the package opis/json-schema: composer require opis/json-schema';

    /**
     * Exit code if the check could not be done, e.g. without opis/json-schema
     */
    final public const int EXIT_NOT_CHECKED = 2;

    public function __construct(
        protected readonly ConfigurationHandler $configurationHandler,
        protected readonly YamlConfigurationLoader $yamlLoader,
        protected readonly ComponentSchemaRegistry $schemaRegistry,
        protected readonly TaskConfigurationCheck $check,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                self::OPTION_YAML_CONFIG,
                'y',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'YAML configuration file, merged over the loaded configuration as with the import and export commands; can be repeated'
            )
            ->addOption(
                self::OPTION_TASK,
                't',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Only the task with this identifier; can be repeated'
            )
            ->setHelp(
                'Checks the "config" of each component of the import and export tasks against the JSON schema of its identifier.'
                . ' The tasks are read from the configured directories (yamlConfigurationDirectories) and the files given with --yaml-config.'
                . ' Components without identifier or schema, e.g. of other packages, are listed as not checked.'
                . ' A component referenced by class name gets a notice with its identifier.'
                . ' Exit code 0 if no errors were found, 1 with errors, 2 if the check could not be done (e.g. without opis/json-schema).'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->isValidatorAvailable()) {
            $io->error(self::MESSAGE_MISSING_LIBRARY);
            return self::EXIT_NOT_CHECKED;
        }

        // the loaded configuration is not changed
        $configurationHandler = clone $this->configurationHandler;
        foreach ((array)$input->getOption(self::OPTION_YAML_CONFIG) as $file) {
            try {
                $configurationHandler->addConfiguration($this->yamlLoader, (string)$file);
            } catch (\Exception $exception) {
                $io->error(sprintf('The file "%s" cannot be loaded: %s', $file, $exception->getMessage()));
                return self::EXIT_NOT_CHECKED;
            }
        }

        $onlyTasks = array_values(array_map(strval(...), (array)$input->getOption(self::OPTION_TASK)));
        $results = $this->check->check($configurationHandler->getTasks(), $this->createValidator(), $onlyTasks);
        if ($results === []) {
            $io->warning($onlyTasks === [] ? 'No tasks found.' : 'No tasks with these identifiers found.');
            return Command::SUCCESS;
        }

        return $this->render($io, $results);
    }

    /**
     * @param list<ComponentCheckResult> $results
     */
    protected function render(SymfonyStyle $io, array $results): int
    {
        $tasks = [];
        $errors = 0;
        $notChecked = 0;
        $notices = 0;
        $components = 0;
        $lines = [];
        foreach ($results as $result) {
            $tasks[$result->type . '.' . $result->task] = true;
            if ($result->location !== '') {
                $components++;
            }
            $label = $result->describeLocation() . $this->describeComponent($result);
            foreach ($result->errors as $error) {
                $lines[] = sprintf('<error>[ERROR]</error> %s: %s', $label, $error);
                $errors++;
            }
            if ($result->notCheckedReason !== null) {
                $lines[] = sprintf('<comment>[NOT CHECKED]</comment> %s: %s', $label, $result->notCheckedReason);
                $notChecked++;
            }
            foreach ($result->notices as $notice) {
                $lines[] = sprintf('<info>[NOTICE]</info> %s: %s', $label, $notice);
                $notices++;
            }
            if (!$result->hasErrors() && !$result->isNotChecked() && $io->isVerbose()) {
                $lines[] = sprintf('[OK] %s', $label);
            }
        }
        if ($lines !== []) {
            $io->writeln($lines);
            $io->newLine();
        }

        $summary = sprintf(
            'Checked %d component%s in %d task%s: %d error%s, %d component%s not checked, %d notice%s.',
            $components,
            $components === 1 ? '' : 's',
            count($tasks),
            count($tasks) === 1 ? '' : 's',
            $errors,
            $errors === 1 ? '' : 's',
            $notChecked,
            $notChecked === 1 ? '' : 's',
            $notices,
            $notices === 1 ? '' : 's'
        );
        if ($errors > 0) {
            $io->error($summary);
            return Command::FAILURE;
        }
        $io->success($summary);

        return Command::SUCCESS;
    }

    protected function describeComponent(ComponentCheckResult $result): string
    {
        if ($result->identifier !== null && $result->identifier !== $result->name) {
            return sprintf(' (%s, %s)', $result->name ?? 'default class', $result->identifier);
        }
        $name = $result->name ?? $result->identifier;

        return $name !== null ? ' (' . $name . ')' : '';
    }

    protected function isValidatorAvailable(): bool
    {
        return class_exists(CompliantValidator::class);
    }

    protected function createValidator(): ComponentConfigurationValidatorInterface
    {
        return new JsonSchemaConfigurationValidator($this->schemaRegistry);
    }
}
