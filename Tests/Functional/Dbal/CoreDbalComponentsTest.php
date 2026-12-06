<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Dbal;

use CPSIT\ImportExportCore\Dbal\ConnectionProviderInterface;
use CPSIT\ImportExportCore\Dbal\DataSourceDBAL;
use CPSIT\ImportExportCore\Dbal\DataTargetDBAL;
use CPSIT\ImportExportCore\Dbal\LookupPreProcessor;
use CPSIT\ImportExportCore\Dbal\RelationListPreProcessor;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\MissingResourceException;
use CPSIT\ImportExportCore\Factory\ComponentFactoryInterface;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;
use CPSIT\ImportExportCore\Processor\NotEmptyFilter;
use CPSIT\ImportExportCore\Processor\SetValuesPreProcessor;
use CPSIT\T3importExport\Dbal\Typo3ConnectionProvider;
use CPSIT\T3importExport\Service\TransferService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The DBAL components of the core (source, target, relation list and
 * lookup pre-processors) and the not-empty filter on TYPO3 tables, with the
 * connections of TYPO3.
 */
#[CoversClass(Typo3ConnectionProvider::class)]
#[CoversClass(LookupPreProcessor::class)]
#[CoversClass(NotEmptyFilter::class)]
class CoreDbalComponentsTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    private const string SECOND_CONNECTION = 'Second';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (isset($GLOBALS['TYPO3_CONF_VARS']['DB']['Connections'][self::SECOND_CONNECTION])) {
            $this->get(ConnectionPool::class)->getConnectionByName(self::SECOND_CONNECTION)->close();
            unset(
                $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections'][self::SECOND_CONNECTION],
                $GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']['pages']
            );
        }
        parent::tearDown();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchPages(): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('uid', 'pid', 'title')
            ->from('pages')
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    #[Test]
    public function connectionProviderIsTheProviderOfTheExtension(): void
    {
        self::assertInstanceOf(Typo3ConnectionProvider::class, $this->get(ConnectionProviderInterface::class));
    }

    #[Test]
    public function defaultConnectionOfTheCoreIsTheDefaultConnectionOfTypo3(): void
    {
        $provider = $this->get(ConnectionProviderInterface::class);
        $connectionPool = $this->get(ConnectionPool::class);

        self::assertTrue($provider->hasConnection(ConnectionProviderInterface::DEFAULT_CONNECTION));
        self::assertSame(
            $connectionPool->getConnectionByName(ConnectionPool::DEFAULT_CONNECTION_NAME),
            $provider->getConnection(ConnectionProviderInterface::DEFAULT_CONNECTION)
        );
        self::assertSame(
            $provider->getConnection(ConnectionPool::DEFAULT_CONNECTION_NAME),
            $provider->getConnection(ConnectionProviderInterface::DEFAULT_CONNECTION)
        );
    }

    #[Test]
    public function connectionThatIsNotConfiguredThrows(): void
    {
        $this->expectException(MissingResourceException::class);

        $this->get(ConnectionProviderInterface::class)->getConnection('Missing');
    }

    #[Test]
    public function sourceReadsTypo3Table(): void
    {
        $source = GeneralUtility::makeInstance(DataSourceDBAL::class);
        $configuration = [
            'table' => 'pages',
            'fields' => ['uid', 'title'],
            'where' => ['pid' => 1],
            'orderBy' => ['uid' => 'DESC'],
        ];

        self::assertTrue($source->isConfigurationValid($configuration));
        self::assertSame(
            [
                ['uid' => 3, 'title' => 'Subpage 2'],
                ['uid' => 2, 'title' => 'Subpage 1'],
            ],
            iterator_to_array($source->getRecords($configuration), false)
        );
    }

    #[Test]
    public function sourceReadsTypo3TableInPagesOfTheCursorField(): void
    {
        $source = GeneralUtility::makeInstance(DataSourceDBAL::class);
        $configuration = [
            'table' => 'pages',
            'connection' => ConnectionPool::DEFAULT_CONNECTION_NAME,
            'fields' => ['uid', 'title'],
            'filter' => ['field' => 'uid', 'op' => '>', 'value' => 1],
            'cursorField' => 'uid',
            'pageSize' => 1,
        ];

        self::assertSame(
            [
                ['uid' => 2, 'title' => 'Subpage 1'],
                ['uid' => 3, 'title' => 'Subpage 2'],
            ],
            iterator_to_array($source->getRecords($configuration), false)
        );
        self::assertSame('3', $source->getCursor());
    }

    #[Test]
    public function targetInsertsAndUpdatesRowsOfTypo3Table(): void
    {
        $target = GeneralUtility::makeInstance(DataTargetDBAL::class);
        $configuration = ['table' => 'pages', 'key' => ['uid'], 'idField' => 'uid'];
        $updated = ['uid' => 2, 'title' => 'Updated'];
        $inserted = ['pid' => 1, 'title' => 'Inserted'];

        self::assertTrue($target->isConfigurationValid($configuration));
        // since core 0.8, persist() returns true for updates as well
        self::assertTrue($target->persist($updated, $configuration));
        self::assertTrue($target->persist($inserted, $configuration));
        self::assertSame('2', $target->getTargetId($updated, 0));
        $insertedId = $target->getTargetId($inserted, 1);
        $target->persistAll(null, $configuration);

        self::assertSame(
            [
                ['uid' => 1, 'pid' => 0, 'title' => 'Root'],
                ['uid' => 2, 'pid' => 1, 'title' => 'Updated'],
                ['uid' => 3, 'pid' => 1, 'title' => 'Subpage 2'],
                ['uid' => (int)$insertedId, 'pid' => 1, 'title' => 'Inserted'],
            ],
            $this->fetchPages()
        );
        self::assertGreaterThan(3, (int)$insertedId);
    }

    #[Test]
    public function targetWritesBatchesInTransactionsOfTypo3Connection(): void
    {
        $target = GeneralUtility::makeInstance(DataTargetDBAL::class);
        $configuration = ['table' => 'pages', 'key' => ['uid'], 'idField' => 'uid'];

        $target->persist(['uid' => 2, 'title' => 'Committed'], $configuration);
        $target->flushBatch(new TaskResult());
        $target->persist(['uid' => 3, 'title' => 'Rolled back'], $configuration);
        $target->fail(new \RuntimeException('Task failed'));

        self::assertFalse($this->get(ConnectionPool::class)->getConnectionForTable('pages')->isTransactionActive());
        self::assertSame(
            ['Root', 'Committed', 'Subpage 2'],
            array_column($this->fetchPages(), 'title')
        );
    }

    #[Test]
    public function taskCopiesRowsWithSourceAndTargetOfTheCore(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('copyPages', [
            'source' => [
                'class' => DataSourceDBAL::class,
                'config' => [
                    'table' => 'pages',
                    'fields' => ['title'],
                    'where' => ['pid' => 1],
                    'orderBy' => ['uid' => 'ASC'],
                ],
            ],
            'preProcessors' => [
                10 => [
                    'class' => SetValuesPreProcessor::class,
                    'config' => ['values' => ['pid' => 3]],
                ],
            ],
            'target' => [
                'class' => DataTargetDBAL::class,
                'config' => ['table' => 'pages', 'idField' => 'uid'],
            ],
        ]);

        $this->get(TransferService::class)->run([$task]);

        $copies = array_values(array_filter($this->fetchPages(), static fn (array $page): bool => $page['pid'] === 3));
        self::assertSame(['Subpage 1', 'Subpage 2'], array_column($copies, 'title'));
    }

    #[Test]
    public function relationListPreProcessorReadsTypo3RelationTable(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_category_record_mm.csv');
        $preProcessor = $this->get(ComponentFactoryInterface::class)->create(PreProcessorInterface::class, [
            'class' => RelationListPreProcessor::class,
            'config' => [
                'table' => 'sys_category_record_mm',
                'targetField' => 'categories',
                'localField' => 'uid_foreign',
                'foreignField' => 'uid_local',
                'sortField' => 'sorting_foreign',
                'where' => ['tablenames' => 'pages', 'fieldname' => 'categories'],
                'separator' => ',',
            ],
        ]);

        self::assertInstanceOf(RelationListPreProcessor::class, $preProcessor);
        self::assertSame(
            ['uid' => 2, 'categories' => '4,5'],
            $preProcessor->process(['uid' => 2])
        );
        self::assertSame(
            ['uid' => 1, 'categories' => ''],
            $preProcessor->process(['uid' => 1])
        );
    }

    #[Test]
    public function lookupPreProcessorReadsTypo3Table(): void
    {
        $preProcessor = $this->get(ComponentFactoryInterface::class)->create(PreProcessorInterface::class, [
            'component' => 'processor.lookup@1',
            'config' => [
                'table' => 'pages',
                'match' => ['uid' => 'parent'],
                'values' => ['deleted' => 0],
                'columns' => ['title', 'slug'],
                'prefix' => 'parent_',
            ],
        ]);

        self::assertInstanceOf(LookupPreProcessor::class, $preProcessor);
        self::assertSame(
            ['uid' => 2, 'parent' => '1', 'parent_title' => 'Root', 'parent_slug' => '/'],
            $preProcessor->process(['uid' => 2, 'parent' => '1'])
        );
        // no row: the record is kept unchanged (`onMissing: keep`)
        self::assertSame(
            ['uid' => 1, 'parent' => 0],
            $preProcessor->process(['uid' => 1, 'parent' => 0])
        );
    }

    #[Test]
    public function lookupPreProcessorUsesTheFirstRowOfTheOrder(): void
    {
        $preProcessor = $this->get(ComponentFactoryInterface::class)->create(PreProcessorInterface::class, [
            'component' => 'processor.lookup@1',
            'config' => [
                'table' => 'pages',
                'connection' => ConnectionPool::DEFAULT_CONNECTION_NAME,
                'match' => ['pid' => 'uid'],
                'columns' => ['title'],
                'prefix' => 'last_child_',
                'orderBy' => ['uid' => 'DESC'],
            ],
        ]);

        self::assertSame(
            ['uid' => 1, 'last_child_title' => 'Subpage 2'],
            $preProcessor->process(['uid' => 1])
        );
    }

    /**
     * The lookup copies the title of the parent page into the record; the
     * not-empty filter skips the record of the root page, which has no
     * parent. Both are referenced by their identifiers.
     */
    #[Test]
    public function taskRunsLookupAndNotEmptyFilter(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('copyParentTitles', [
            'source' => [
                'class' => DataSourceDBAL::class,
                'config' => [
                    'table' => 'pages',
                    'fields' => ['pid'],
                    'orderBy' => ['uid' => 'ASC'],
                ],
            ],
            'preProcessors' => [
                10 => [
                    'component' => 'processor.lookup@1',
                    'config' => [
                        'table' => 'pages',
                        'match' => ['uid' => 'pid'],
                        'values' => ['deleted' => 0],
                        'columns' => ['title'],
                    ],
                ],
            ],
            'filters' => [
                10 => [
                    'component' => 'filter.not-empty@1',
                    'config' => ['fields' => ['title']],
                ],
            ],
            'target' => [
                'class' => DataTargetDBAL::class,
                'config' => ['table' => 'pages', 'idField' => 'uid'],
            ],
        ]);

        $this->get(TransferService::class)->run([$task]);

        // the target inserts a new page for each of the two subpages; the
        // root page has no parent and is skipped by the filter
        $pages = $this->fetchPages();
        self::assertCount(5, $pages);
        self::assertSame(
            [['pid' => 1, 'title' => 'Root'], ['pid' => 1, 'title' => 'Root']],
            array_map(
                static fn (array $page): array => ['pid' => $page['pid'], 'title' => $page['title']],
                \array_slice($pages, 3)
            )
        );
    }

    #[Test]
    public function targetWritesWithTheConnectionOfTheTableMapping(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections'][self::SECOND_CONNECTION]
            = $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections'][ConnectionPool::DEFAULT_CONNECTION_NAME];
        $GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping']['pages'] = self::SECOND_CONNECTION;
        $provider = $this->get(Typo3ConnectionProvider::class);
        $connectionName = $provider->getConnectionNameForTable('pages');
        $target = GeneralUtility::makeInstance(DataTargetDBAL::class);
        $configuration = ['table' => 'pages', 'connection' => $connectionName, 'key' => ['uid'], 'idField' => 'uid'];

        self::assertSame(self::SECOND_CONNECTION, $connectionName);
        self::assertSame($provider->getConnectionForTable('pages'), $provider->getConnection($connectionName));
        // `Second` points to the same database as `Default`; that the target
        // uses a different connection object proves that the name is routed
        self::assertNotSame(
            $provider->getConnection(ConnectionProviderInterface::DEFAULT_CONNECTION),
            $provider->getConnection($connectionName)
        );

        $target->persist(['uid' => 2, 'title' => 'Second connection'], $configuration);
        $target->persistAll(null, $configuration);

        self::assertSame('Second connection', $this->fetchPages()[1]['title']);
    }
}
