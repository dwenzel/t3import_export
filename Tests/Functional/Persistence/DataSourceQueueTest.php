<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\PersistenceException;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Persistence\NullDataTarget;
use CPSIT\ImportExportCore\Processor\ValueRulesPreProcessor;
use CPSIT\ImportExportCore\Queue\QueueItemStatus;
use CPSIT\ImportExportCore\Queue\QueueRepositoryInterface;
use CPSIT\ImportExportCore\Service\DataTransferProcessor;
use CPSIT\T3importExport\Dbal\QueueRepositoryFactory;
use CPSIT\T3importExport\Persistence\DataSourceQueue;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Service\TransferService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The queue source reads from the queue table of the core and marks the
 * items as processing, finished or failed.
 */
#[CoversClass(DataSourceQueue::class)]
class DataSourceQueueTest extends FunctionalTestCase
{
    protected const array CONFIGURATION = ['identifier' => 'import.foo', 'limit' => 2];

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $repository = $this->get(QueueRepositoryInterface::class);
        foreach (['a', 'b', 'c'] as $data) {
            $repository->enqueue('import.foo', ['data' => $data]);
        }
        $repository->enqueue('import.bar', ['data' => 'd']);
    }

    /**
     * @return list<mixed>
     */
    private static function read(iterable $records): array
    {
        return is_array($records) ? array_values($records) : iterator_to_array($records, false);
    }

    /**
     * @return array<string, int> status by data
     */
    private function getStatusByData(): array
    {
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable(QueueRepositoryFactory::TABLE)
            ->select(['data', 'status'], QueueRepositoryFactory::TABLE, ['queue' => 'import.foo'], [], ['id' => 'ASC'])
            ->fetchAllAssociative();
        $status = [];
        foreach ($rows as $row) {
            $status[json_decode((string)$row['data'], true)['data']] = (int)$row['status'];
        }

        return $status;
    }

    #[Test]
    public function getRecordsReadsOldestNewItemsWithoutUidAndMarksThemAsProcessing(): void
    {
        $subject = $this->get(DataSourceQueue::class);

        $records = self::read($subject->getRecords(self::CONFIGURATION));

        self::assertSame([['data' => 'a'], ['data' => 'b']], $records);
        self::assertSame(
            ['a' => QueueItemStatus::Processing->value, 'b' => QueueItemStatus::Processing->value, 'c' => QueueItemStatus::New->value],
            $this->getStatusByData()
        );
    }

    #[Test]
    public function batchSizeOfEarlierVersionsIsUsedAsLimit(): void
    {
        $subject = $this->get(DataSourceQueue::class);

        $records = @self::read($subject->getRecords(['identifier' => 'import.foo', 'batchSize' => '1']));

        self::assertSame([['data' => 'a']], $records);
    }

    #[Test]
    public function completedItemsAreFinishedAndNotReadAgain(): void
    {
        $subject = $this->get(DataSourceQueue::class);
        self::read($subject->getRecords(self::CONFIGURATION));

        $subject->complete(new TaskResult());

        self::assertSame(
            ['a' => QueueItemStatus::Finished->value, 'b' => QueueItemStatus::Finished->value, 'c' => QueueItemStatus::New->value],
            $this->getStatusByData()
        );
        self::assertSame([['data' => 'c']], self::read($subject->getRecords(self::CONFIGURATION)));
    }

    #[Test]
    public function failedItemsAreMarkedAsFailed(): void
    {
        $subject = $this->get(DataSourceQueue::class);
        self::read($subject->getRecords(self::CONFIGURATION));

        $subject->fail();

        self::assertSame(
            ['a' => QueueItemStatus::Failed->value, 'b' => QueueItemStatus::Failed->value, 'c' => QueueItemStatus::New->value],
            $this->getStatusByData()
        );
    }

    /**
     * The target fails in the first batch, so the items read are marked as
     * failed.
     */
    #[Test]
    public function itemsOfAFailingTaskRunByTheTransferServiceAreMarkedAsFailed(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('queueToMissingTable', [
            'source' => [
                'class' => DataSourceQueue::class,
                'config' => self::CONFIGURATION,
            ],
            'target' => [
                'class' => DataTargetDB::class,
                'config' => ['table' => 'tx_t3importexport_missing_table'],
            ],
        ]);

        try {
            $this->get(TransferService::class)->run([$task]);
            self::fail('The task should fail.');
        } catch (\Throwable $exception) {
            self::assertNotSame('The task should fail.', $exception->getMessage());
        }

        self::assertSame(
            ['a' => QueueItemStatus::Failed->value, 'b' => QueueItemStatus::Failed->value, 'c' => QueueItemStatus::New->value],
            $this->getStatusByData()
        );
    }

    /**
     * The target writes on the same connection as the queue and fails in
     * its batch (uid 3 exists). The processor of the core rolls back the
     * target before it marks the items as failed, so the rollback does not
     * undo the failed status.
     */
    #[Test]
    public function itemsOfATaskWhoseTargetOnTheSameConnectionFailsInItsBatchAreMarkedAsFailed(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/dataTargetDBCategory.csv');
        $repository = $this->get(QueueRepositoryInterface::class);
        $repository->enqueue('import.categories', ['data' => '10']);
        $repository->enqueue('import.categories', ['data' => '3']);
        $task = $this->get(TransferTaskFactory::class)->create('queueToCategories', [
            'source' => [
                'class' => DataSourceQueue::class,
                'config' => ['identifier' => 'import.categories'],
            ],
            'preProcessors' => [
                10 => [
                    'class' => ValueRulesPreProcessor::class,
                    'config' => [
                        'rules' => [
                            ['rule' => 'rename', 'field' => 'uid', 'from' => 'data'],
                            ['rule' => 'default', 'field' => 'title', 'value' => 'Imported'],
                        ],
                    ],
                ],
            ],
            'target' => [
                'class' => DataTargetDB::class,
                'config' => ['table' => 'sys_category'],
            ],
        ]);

        $exception = null;
        try {
            $this->get(TransferService::class)->run([$task]);
        } catch (\Throwable $exception) {
        }

        // DataTargetDB wraps the exception of the database
        self::assertInstanceOf(PersistenceException::class, $exception);
        self::assertSame(DataTargetDB::PERSISTENCE_EXCEPTION_CODE, $exception->getCode());
        self::assertInstanceOf(UniqueConstraintViolationException::class, $exception->getPrevious());
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_category');
        self::assertFalse($connection->isTransactionActive());
        self::assertSame(0, $connection->count('*', 'sys_category', ['uid' => 10]));
        self::assertSame(2, $repository->count('import.categories', QueueItemStatus::Failed));
    }

    /**
     * TransferService does not read queue sources in advance, so the processor
     * of the core finishes the items of each batch that was written. The
     * target fails in the second batch (uid 3 exists): the items of the
     * first batch stay finished, the item of the failed batch is marked as
     * failed.
     */
    #[Test]
    public function itemsOfBatchesWrittenBeforeALaterBatchFailsAreFinished(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/dataTargetDBCategory.csv');
        $repository = $this->get(QueueRepositoryInterface::class);
        foreach (['10', '11', '3'] as $uid) {
            $repository->enqueue('import.categories', ['data' => $uid]);
        }
        $task = $this->get(TransferTaskFactory::class)->create('queueToCategoriesInBatches', [
            'source' => [
                'class' => DataSourceQueue::class,
                'config' => ['identifier' => 'import.categories'],
            ],
            'preProcessors' => [
                10 => [
                    'class' => ValueRulesPreProcessor::class,
                    'config' => [
                        'rules' => [
                            ['rule' => 'rename', 'field' => 'uid', 'from' => 'data'],
                            ['rule' => 'default', 'field' => 'title', 'value' => 'Imported'],
                        ],
                    ],
                ],
            ],
            'target' => [
                'class' => DataTargetDB::class,
                'config' => ['table' => 'sys_category'],
            ],
        ]);
        $subject = new TransferService(new DataTransferProcessor(2));

        $exception = null;
        try {
            $subject->run([$task]);
        } catch (\Throwable $exception) {
        }

        self::assertInstanceOf(PersistenceException::class, $exception);
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('sys_category');
        self::assertSame(1, $connection->count('*', 'sys_category', ['uid' => 10]));
        self::assertSame(1, $connection->count('*', 'sys_category', ['uid' => 11]));
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable(QueueRepositoryFactory::TABLE)
            ->select(['data', 'status'], QueueRepositoryFactory::TABLE, ['queue' => 'import.categories'], [], ['id' => 'ASC'])
            ->fetchAllAssociative();
        $status = [];
        foreach ($rows as $row) {
            $status[json_decode((string)$row['data'], true)['data']] = (int)$row['status'];
        }
        self::assertSame(
            ['10' => QueueItemStatus::Finished->value, '11' => QueueItemStatus::Finished->value, '3' => QueueItemStatus::Failed->value],
            $status
        );
    }

    #[Test]
    public function itemsOfATaskRunByTheTransferServiceAreFinished(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('queueToNull', [
            'source' => [
                'class' => DataSourceQueue::class,
                'config' => self::CONFIGURATION,
            ],
            'target' => [
                'class' => NullDataTarget::class,
            ],
        ]);

        $this->get(TransferService::class)->run([$task]);

        self::assertSame(
            ['a' => QueueItemStatus::Finished->value, 'b' => QueueItemStatus::Finished->value, 'c' => QueueItemStatus::New->value],
            $this->getStatusByData()
        );
    }
}
