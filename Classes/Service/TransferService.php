<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Service;

use CPSIT\ImportExportCore\Domain\Model\Dto\TaskDemand;
use CPSIT\ImportExportCore\Domain\Model\TransferTaskInterface;
use CPSIT\ImportExportCore\Persistence\BatchCompletableSourceInterface;
use CPSIT\ImportExportCore\Service\DataTransferProcessor;
use CPSIT\ImportExportCore\Service\DemandProcessor;
use CPSIT\T3importExport\Configuration\FileOptionsCheck;
use CPSIT\T3importExport\Persistence\CompletableSourceInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs tasks with the processor of the core.
 *
 * The records of the tasks are read before any task is processed
 * (`DataTransferProcessor::buildQueue()`), as in earlier versions: all sources
 * of a set are read before a task writes, and a dry run reads the records
 * without processing them. Tasks whose source implements
 * `BatchCompletableSourceInterface` of the core (e.g. `DataSourceQueue`) are
 * not read in advance: the processor reads their records while it processes
 * the task, so that the source is told after each batch that was written
 * (`completeBatch()`). Items of a queue whose batch was written stay finished
 * if a later batch fails. A dry run does not read these sources, so it claims
 * no queue items.
 *
 * If a task fails, the sources that can be completed are told so (fail()),
 * e.g. to mark claimed queue items as failed. The core processor only
 * completes sources of tasks that succeeded.
 */
class TransferService
{
    public function __construct(
        private readonly DataTransferProcessor $processor,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * @param array<array-key, TransferTaskInterface> $tasks
     * @param bool $dryRun only read the records, do not process them
     * @return array the processed records
     */
    public function run(array $tasks, bool $dryRun = false): array
    {
        foreach (FileOptionsCheck::messages() as $message) {
            $this->logger?->warning($message);
        }
        $readInAdvance = new TaskDemand();
        $readInAdvance->setTasks(array_filter(
            $tasks,
            static fn(TransferTaskInterface $task): bool => !$task->getSource() instanceof BatchCompletableSourceInterface
        ));
        $this->processor->buildQueue($readInAdvance);
        if ($dryRun) {
            return [];
        }

        $demand = new TaskDemand();
        $demand->setTasks($tasks);
        try {
            $result = (new DemandProcessor($this->processor))->process($demand);
        } catch (\Throwable $exception) {
            foreach ($tasks as $task) {
                $source = $task->getSource();
                if ($source instanceof CompletableSourceInterface) {
                    $source->fail();
                }
            }
            throw $exception;
        }

        return $result->toArray();
    }
}
