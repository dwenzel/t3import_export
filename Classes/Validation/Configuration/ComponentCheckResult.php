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

/**
 * Result of the check of one component of a task, or of the task itself
 * (`$location` empty), see `TaskConfigurationCheck`
 */
final readonly class ComponentCheckResult
{
    /**
     * @param string $type `import` or `export`
     * @param string $task identifier of the task
     * @param string $location key of the component in the task, e.g. `source` or `preProcessors.10`; empty for the task itself
     * @param string|null $name the value of `class` or `component`, null if not set
     * @param string|null $identifier the identifier whose schema was used, null if none
     * @param list<string> $errors violations of the schema and other errors, with the path of the option
     * @param list<string> $notices e.g. the identifier to use instead of a class name
     * @param string|null $notCheckedReason why the configuration was not checked against a schema, null if it was checked or has errors
     */
    public function __construct(
        public string $type,
        public string $task,
        public string $location,
        public ?string $name,
        public ?string $identifier,
        public array $errors = [],
        public array $notices = [],
        public ?string $notCheckedReason = null,
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Whether the configuration was not checked against a schema, e.g. of a
     * component without identifier
     */
    public function isNotChecked(): bool
    {
        return $this->notCheckedReason !== null;
    }

    /**
     * The task and the location, e.g. `import.tasks.news.preProcessors.10`
     */
    public function describeLocation(): string
    {
        return $this->type . '.tasks.' . $this->task . ($this->location !== '' ? '.' . $this->location : '');
    }
}
