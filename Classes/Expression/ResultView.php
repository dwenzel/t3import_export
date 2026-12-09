<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Expression;

/**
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

use CPSIT\ImportExportCore\Domain\Model\TaskResult;

/**
 * Read-only view of a task result, passed to expressions as `result`
 * (e.g. `disable.expression`), so that an expression can read the messages
 * of the result but cannot change the result.
 */
final readonly class ResultView
{
    public function __construct(private TaskResult $result) {}

    public function hasMessageWithId(int $id): bool
    {
        return $this->result->hasMessageWithId($id);
    }
}
