<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Service;

use CPSIT\ImportExportCore\Domain\Model\ResultInterface;
use CPSIT\ImportExportCore\Domain\Model\TransferTask;
use CPSIT\ImportExportCore\Persistence\BatchAwareInterface;
use CPSIT\ImportExportCore\Persistence\BatchCompletableSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\ImportExportCore\Service\DataTransferProcessor;
use CPSIT\T3importExport\Persistence\CompletableSourceInterface;
use CPSIT\T3importExport\Service\TransferService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(TransferService::class)]
class TransferServiceTest extends TestCase
{
    /**
     * @var list<string>
     */
    public array $calls = [];

    protected function createSource(array $records): DataSourceInterface
    {
        $test = $this;
        return new class ($records, $test) implements CompletableSourceInterface, DataSourceInterface {
            public function __construct(private readonly array $records, private readonly TransferServiceTest $test) {}

            public function getRecords(array $configuration): iterable
            {
                $this->test->calls[] = 'read';
                return $this->records;
            }

            public function complete(ResultInterface $result): void
            {
                $this->test->calls[] = 'complete';
            }

            public function fail(): void
            {
                $this->test->calls[] = 'fail';
            }
        };
    }

    /**
     * A source that is told after each batch, like DataSourceQueue
     */
    protected function createBatchCompletableSource(array $records): DataSourceInterface
    {
        $test = $this;
        return new class ($records, $test) implements BatchCompletableSourceInterface, CompletableSourceInterface, DataSourceInterface {
            public function __construct(private readonly array $records, private readonly TransferServiceTest $test) {}

            public function getRecords(array $configuration): iterable
            {
                $this->test->calls[] = 'read batch source';
                return $this->records;
            }

            public function completeBatch(int $recordCount, ResultInterface $result): void
            {
                $this->test->calls[] = 'completeBatch ' . $recordCount;
            }

            public function complete(ResultInterface $result): void
            {
                $this->test->calls[] = 'complete';
            }

            public function fail(): void
            {
                $this->test->calls[] = 'fail';
            }
        };
    }

    /**
     * A batch aware target that fails for the record with uid $failingUid
     */
    protected function createBatchAwareTarget(int $failingUid = 0): DataTargetInterface
    {
        $test = $this;
        return new class ($failingUid, $test) implements BatchAwareInterface, DataTargetInterface {
            public function __construct(private readonly int $failingUid, private readonly TransferServiceTest $test) {}

            public function persist($object, ?array $configuration = null)
            {
                if ($object['uid'] === $this->failingUid) {
                    throw new \RuntimeException('target failed', 1796900001);
                }
                $this->test->calls[] = 'persist ' . $object['uid'];
                return true;
            }

            public function flushBatch(ResultInterface $result): void
            {
                $this->test->calls[] = 'flushBatch';
            }

            public function persistAll($result = null, ?array $configuration = null) {}
        };
    }

    protected function createTarget(bool $fail = false): DataTargetInterface
    {
        $test = $this;
        return new class ($fail, $test) implements DataTargetInterface {
            public function __construct(private readonly bool $fail, private readonly TransferServiceTest $test) {}

            public function persist($object, ?array $configuration = null)
            {
                if ($this->fail) {
                    throw new \RuntimeException('target failed', 1795000001);
                }
                $this->test->calls[] = 'persist ' . $object['uid'];
                return true;
            }

            public function persistAll($result = null, ?array $configuration = null) {}
        };
    }

    protected function createTask(string $identifier, array $records, bool $fail = false): TransferTask
    {
        $task = new TransferTask();
        $task->setIdentifier($identifier);
        $task->setSource($this->createSource($records));
        $task->setTarget($this->createTarget($fail));

        return $task;
    }

    #[Test]
    public function runProcessesTasksAndReturnsRecords(): void
    {
        $subject = new TransferService(new DataTransferProcessor());

        $result = $subject->run([$this->createTask('foo', [['uid' => 1], ['uid' => 2]])]);

        self::assertSame([['uid' => 1], ['uid' => 2]], $result);
        self::assertSame(['read', 'persist 1', 'persist 2', 'complete'], $this->calls);
    }

    #[Test]
    public function runOnlyReadsRecordsInDryRun(): void
    {
        $subject = new TransferService(new DataTransferProcessor());

        self::assertSame([], $subject->run([$this->createTask('foo', [['uid' => 1]])], true));
        self::assertSame(['read'], $this->calls);
    }

    #[Test]
    public function runTellsSourcesAboutFailureAndRethrowsException(): void
    {
        $subject = new TransferService(new DataTransferProcessor());

        try {
            $subject->run([$this->createTask('foo', [['uid' => 1]], true)]);
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1795000001, $exception->getCode());
        }
        self::assertSame(['read', 'fail'], $this->calls);
    }

    #[Test]
    public function runReadsBatchCompletableSourcesWhileProcessingAndCompletesTheirBatches(): void
    {
        $subject = new TransferService(new DataTransferProcessor(1));
        $queueTask = new TransferTask();
        $queueTask->setIdentifier('queue');
        $queueTask->setSource($this->createBatchCompletableSource([['uid' => 2], ['uid' => 3]]));
        $queueTask->setTarget($this->createBatchAwareTarget());

        $result = $subject->run([$this->createTask('foo', [['uid' => 1]]), $queueTask]);

        self::assertSame([['uid' => 1], ['uid' => 2], ['uid' => 3]], $result);
        self::assertSame(
            [
                'read', 'persist 1', 'complete',
                'read batch source', 'persist 2', 'flushBatch', 'completeBatch 1',
                'persist 3', 'flushBatch', 'completeBatch 1', 'complete',
            ],
            $this->calls
        );
    }

    #[Test]
    public function runCompletesBatchesWrittenBeforeALaterBatchFails(): void
    {
        $subject = new TransferService(new DataTransferProcessor(1));
        $task = new TransferTask();
        $task->setIdentifier('queue');
        $task->setSource($this->createBatchCompletableSource([['uid' => 1], ['uid' => 2]]));
        $task->setTarget($this->createBatchAwareTarget(2));

        try {
            $subject->run([$task]);
            self::fail('Exception expected');
        } catch (\RuntimeException $exception) {
            self::assertSame(1796900001, $exception->getCode());
        }
        self::assertSame(
            ['read batch source', 'persist 1', 'flushBatch', 'completeBatch 1', 'fail'],
            $this->calls
        );
    }

    #[Test]
    public function runDoesNotReadBatchCompletableSourcesInDryRun(): void
    {
        $subject = new TransferService(new DataTransferProcessor());
        $queueTask = new TransferTask();
        $queueTask->setIdentifier('queue');
        $queueTask->setSource($this->createBatchCompletableSource([['uid' => 2]]));
        $queueTask->setTarget($this->createBatchAwareTarget());

        self::assertSame([], $subject->run([$this->createTask('foo', [['uid' => 1]]), $queueTask], true));
        self::assertSame(['read'], $this->calls);
    }

    #[Test]
    public function runLogsWarningsForFileOptionsOfVersion3(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories'] = ['fileadmin/import'];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with(self::stringContains("['fileSourceDirectories']"));
        $subject = new TransferService(new DataTransferProcessor(), $logger);

        try {
            $subject->run([$this->createTask('foo', [['uid' => 1]])]);
        } finally {
            $GLOBALS['TYPO3_CONF_VARS'] = $configuration;
        }
    }

    #[Test]
    public function runLogsNoWarningWithoutFileOptionsOfVersion3(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $subject = new TransferService(new DataTransferProcessor(), $logger);

        try {
            $subject->run([$this->createTask('foo', [['uid' => 1]])]);
        } finally {
            $GLOBALS['TYPO3_CONF_VARS'] = $configuration;
        }
    }
}
