<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component;

use CPSIT\ImportExportCore\Dbal\LookupPreProcessor;
use CPSIT\ImportExportCore\Factory\ComponentFactoryInterface;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The migrations from `LookUpDB` and `SetL10nParent` to `processor.lookup@1`
 * in the documentation give the same records as the deprecated components
 * (#235).
 */
#[CoversClass(LookupPreProcessor::class)]
#[CoversClass(LookUpDB::class)]
#[CoversClass(SetL10nParent::class)]
class LookupMigrationTest extends FunctionalTestCase
{
    /**
     * Start and end time like the default restrictions of TYPO3
     */
    private const array VISIBILITY_FILTER = [
        ['field' => 'starttime', 'op' => '<=', 'value' => ['date' => 'P0D']],
        [
            'any' => [
                ['field' => 'endtime', 'op' => '=', 'value' => 0],
                ['field' => 'endtime', 'op' => '>', 'value' => ['date' => 'P0D']],
            ],
        ],
    ];

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * The tests use SQL in options, which needs the opt-in
     */
    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => ['t3import_export' => ['allowRawSql' => true]],
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/lookupMigrationPages.csv');
        DeprecationUtility::reset();
        set_error_handler(static fn (): bool => true, E_USER_DEPRECATED);
    }

    #[\Override]
    protected function tearDown(): void
    {
        restore_error_handler();
        DeprecationUtility::reset();
        parent::tearDown();
    }

    /**
     * The configuration of the migration example of SetL10nParent.rst, for
     * the table `pages` and the match column `slug` with the prefix `/`
     */
    private function parentLookupConfiguration(array $additional = []): array
    {
        return array_replace([
            'table' => 'pages',
            'connection' => 'Default',
            'match' => [
                'slug' => ['field' => 'l10n_parent', 'prefix' => '/'],
            ],
            'values' => [
                'deleted' => 0,
                'hidden' => 0,
            ],
            'filter' => [
                'all' => self::VISIBILITY_FILTER,
            ],
            'columns' => [
                ['column' => 'uid', 'field' => 'l10n_parent'],
                ['column' => 'uid', 'field' => 'l10n_source'],
            ],
        ], $additional);
    }

    private function createLookup(array $configuration): PreProcessorInterface
    {
        return $this->get(ComponentFactoryInterface::class)->create(PreProcessorInterface::class, [
            'component' => 'processor.lookup@1',
            'config' => $configuration,
        ]);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function translationsDataProvider(): array
    {
        return [
            'visible parent' => [
                ['title' => 'News EN', 'l10n_parent' => 'news'],
                ['title' => 'News EN', 'l10n_parent' => 2, 'l10n_source' => 2],
            ],
            'parent visible by start and end time' => [
                ['title' => 'Visible EN', 'l10n_parent' => 'visible'],
                ['title' => 'Visible EN', 'l10n_parent' => 8, 'l10n_source' => 8],
            ],
            'deleted parent' => [
                ['title' => 'Deleted EN', 'l10n_parent' => 'deleted'],
                ['title' => 'Deleted EN', 'l10n_parent' => 'deleted'],
            ],
            'hidden parent' => [
                ['title' => 'Hidden EN', 'l10n_parent' => 'hidden'],
                ['title' => 'Hidden EN', 'l10n_parent' => 'hidden'],
            ],
            'parent with start time in the future' => [
                ['title' => 'Future EN', 'l10n_parent' => 'future'],
                ['title' => 'Future EN', 'l10n_parent' => 'future'],
            ],
            'parent with end time in the past' => [
                ['title' => 'Expired EN', 'l10n_parent' => 'expired'],
                ['title' => 'Expired EN', 'l10n_parent' => 'expired'],
            ],
            'unknown parent' => [
                ['title' => 'Unknown EN', 'l10n_parent' => 'unknown'],
                ['title' => 'Unknown EN', 'l10n_parent' => 'unknown'],
            ],
            'empty value' => [
                ['title' => 'Empty EN', 'l10n_parent' => ''],
                ['title' => 'Empty EN', 'l10n_parent' => ''],
            ],
        ];
    }

    /**
     * The migration example of SetL10nParent.rst
     */
    #[Test]
    #[DataProvider('translationsDataProvider')]
    public function lookupWritesTheParentLikeSetL10nParent(array $record, array $expected): void
    {
        $setL10nParent = $this->get(SetL10nParent::class);
        $lookup = $this->createLookup($this->parentLookupConfiguration());
        $converted = $record;
        $unused = [];

        $setL10nParent->process(
            [
                'subject' => ['parentField' => 'l10n_parent'],
                'parent' => [
                    'table' => 'pages',
                    'matchField' => 'slug',
                    'identityField' => 'uid',
                    'prefix' => '/',
                ],
                'setL10nSource' => 1,
            ],
            $converted,
            $unused
        );

        self::assertSame($expected, $converted);
        self::assertSame($converted, $lookup->process($record));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function pageListsDataProvider(): array
    {
        return [
            'rows in the order of the list' => [
                ['uid' => 10, 'pageIds' => ['3', '7', '2']],
                [
                    'uid' => 10,
                    'pageIds' => ['3', '7', '2'],
                    'pages' => [
                        ['id' => 3, 'title' => 'Events'],
                        ['id' => 7, 'title' => 'Expired'],
                        ['id' => 2, 'title' => 'News'],
                    ],
                ],
            ],
            'unknown values are left out' => [
                ['uid' => 11, 'pageIds' => ['99', '4']],
                [
                    'uid' => 11,
                    'pageIds' => ['99', '4'],
                    'pages' => [
                        ['id' => 4, 'title' => 'Deleted'],
                    ],
                ],
            ],
            'no row removes the target field' => [
                ['uid' => 12, 'pageIds' => ['99'], 'pages' => 'old value'],
                ['uid' => 12, 'pageIds' => ['99']],
            ],
            'an empty list removes the target field' => [
                ['uid' => 13, 'pageIds' => [], 'pages' => 'old value'],
                ['uid' => 13, 'pageIds' => []],
            ],
        ];
    }

    /**
     * The IN example of LOOK_UP_DB.rst: several rows in the order of a list
     * (without `limit`)
     */
    #[Test]
    #[DataProvider('pageListsDataProvider')]
    public function lookupWritesRowsInTheOrderOfAListLikeLookUpDb(array $record, array $expected): void
    {
        $lookUpDb = $this->get(LookUpDB::class);
        $lookup = $this->createLookup([
            'table' => 'pages',
            'connection' => 'Default',
            'match' => [
                'uid' => ['field' => 'pageIds', 'op' => 'in', 'keepOrder' => true],
            ],
            'columns' => [
                ['column' => 'uid', 'field' => 'id'],
                'title',
            ],
            'multiple' => ['field' => 'pages'],
            'onMissing' => 'remove',
        ]);
        $processed = $record;

        $lookUpDb->process(
            [
                'targetField' => 'pages',
                'select' => [
                    'table' => 'pages',
                    'fields' => 'uid,title',
                    'where' => [
                        'IN' => [
                            'field' => 'uid',
                            'keepOrder' => 1,
                            'values' => ['field' => 'pageIds'],
                        ],
                    ],
                ],
                'fields' => [
                    'uid' => ['mapTo' => 'id'],
                    'title' => ['mapTo' => 'title'],
                ],
            ],
            $processed
        );

        self::assertSame($expected, $processed);
        self::assertSame($processed, $lookup->process($record));
    }

    #[Test]
    public function onMissingRemoveRemovesTheFieldsOfAnUnresolvedParent(): void
    {
        $lookup = $this->createLookup($this->parentLookupConfiguration(['onMissing' => 'remove']));

        self::assertSame(
            ['title' => 'Hidden EN'],
            $lookup->process(['title' => 'Hidden EN', 'l10n_parent' => 'hidden', 'l10n_source' => 'hidden'])
        );
        self::assertSame(
            ['title' => 'News EN', 'l10n_parent' => 2, 'l10n_source' => 2],
            $lookup->process(['title' => 'News EN', 'l10n_parent' => 'news'])
        );
    }

    /**
     * The warning of SetL10nParent.rst: with an integer match column and
     * without prefix, the value 0 matches the rows whose column is 0;
     * SetL10nParent does not change the record. A filter excludes the value.
     */
    #[Test]
    public function filterExcludesTheValueZeroOfAnIntegerMatchColumn(): void
    {
        $setL10nParent = $this->get(SetL10nParent::class);
        $record = ['title' => 'Root EN', 'l10n_parent' => 0];
        $converted = $record;
        $unused = [];
        $configuration = [
            'table' => 'pages',
            'connection' => 'Default',
            'match' => ['pid' => 'l10n_parent'],
            'columns' => [['column' => 'uid', 'field' => 'l10n_parent']],
            'orderBy' => ['uid' => 'ASC'],
        ];

        self::assertFalse($setL10nParent->process(
            [
                'subject' => ['parentField' => 'l10n_parent'],
                'parent' => ['table' => 'pages', 'matchField' => 'pid', 'identityField' => 'uid'],
            ],
            $converted,
            $unused
        ));
        self::assertSame($record, $converted);
        // without the filter, the root page (pid 0) is found
        self::assertSame(
            ['title' => 'Root EN', 'l10n_parent' => 1],
            $this->createLookup($configuration)->process($record)
        );
        $configuration['filter'] = ['field' => 'pid', 'op' => '<>', 'value' => 0];
        $lookup = $this->createLookup($configuration);
        self::assertSame($converted, $lookup->process($record));
        // other values are still found: the first child of the root page
        self::assertSame(
            ['title' => 'News EN', 'l10n_parent' => 2],
            $lookup->process(['title' => 'News EN', 'l10n_parent' => 1])
        );
    }

    #[Test]
    public function multipleLimitAppliesAfterTheOrderOfTheListLikeLimitOfLookUpDb(): void
    {
        $record = ['uid' => 10, 'pageIds' => ['3', '7', '2']];
        $processed = $record;

        $this->get(LookUpDB::class)->process(
            [
                'targetField' => 'pages',
                'select' => [
                    'table' => 'pages',
                    'fields' => 'uid,title',
                    'where' => [
                        'IN' => [
                            'field' => 'uid',
                            'keepOrder' => 1,
                            'values' => ['field' => 'pageIds'],
                        ],
                    ],
                    'limit' => 2,
                ],
                'fields' => [
                    'uid' => ['mapTo' => 'id'],
                    'title' => ['mapTo' => 'title'],
                ],
            ],
            $processed
        );
        $lookup = $this->createLookup([
            'table' => 'pages',
            'connection' => 'Default',
            'match' => [
                'uid' => ['field' => 'pageIds', 'op' => 'in', 'keepOrder' => true],
            ],
            'columns' => [['column' => 'uid', 'field' => 'id'], 'title'],
            'multiple' => ['field' => 'pages', 'limit' => 2],
            'onMissing' => 'remove',
        ]);

        self::assertSame(
            [['id' => 3, 'title' => 'Events'], ['id' => 7, 'title' => 'Expired']],
            $processed['pages']
        );
        self::assertSame($processed, $lookup->process($record));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function singleRowDataProvider(): array
    {
        return [
            'row found' => [
                ['slug' => 'events'],
                ['slug' => 'events', 'page_uid' => 3, 'page_name' => 'Events'],
            ],
            'deleted row' => [
                ['slug' => 'deleted'],
                ['slug' => 'deleted'],
            ],
            'unknown value' => [
                ['slug' => 'unknown'],
                ['slug' => 'unknown'],
            ],
        ];
    }

    /**
     * The example "Single row" of LOOK_UP_DB.rst, on the table `pages`
     */
    #[Test]
    #[DataProvider('singleRowDataProvider')]
    public function lookupCopiesASingleRowLikeLookUpDb(array $record, array $expected): void
    {
        $processed = $record;
        $this->get(LookUpDB::class)->process(
            [
                'targetField' => 'page_uid',
                'select' => [
                    'table' => 'pages',
                    'fields' => 'uid,title',
                    'where' => [
                        'AND' => [
                            'condition' => 'deleted=0 AND slug=',
                            'prefix' => '/',
                            'value' => 'slug',
                        ],
                    ],
                    'orderBy' => 'uid DESC',
                    'singleRow' => true,
                ],
                'fields' => [
                    'uid' => ['mapTo' => 'page_uid'],
                    'title' => ['mapTo' => 'page_name'],
                ],
            ],
            $processed
        );
        $lookup = $this->createLookup([
            'table' => 'pages',
            'connection' => 'Default',
            'match' => [
                'slug' => ['field' => 'slug', 'prefix' => '/'],
            ],
            'values' => ['deleted' => 0],
            'columns' => [
                ['column' => 'uid', 'field' => 'page_uid'],
                ['column' => 'title', 'field' => 'page_name'],
            ],
            'orderBy' => ['uid' => 'DESC'],
            'onMissing' => 'remove',
        ]);

        self::assertSame($expected, $processed);
        self::assertSame($processed, $lookup->process($record));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function operatorsDataProvider(): array
    {
        return [
            'first row after the value' => [
                ['minUid' => 1],
                ['minUid' => 1, 'page_uid' => 2],
            ],
            'second row of the OR group' => [
                ['minUid' => 2],
                ['minUid' => 2, 'page_uid' => 3],
            ],
            'no row' => [
                ['minUid' => 3, 'page_uid' => 'old value'],
                ['minUid' => 3],
            ],
        ];
    }

    /**
     * The example "OR and other operators" of LOOK_UP_DB.rst, on the table
     * `pages`
     */
    #[Test]
    #[DataProvider('operatorsDataProvider')]
    public function lookupCombinesOperatorsAndOrGroupsLikeLookUpDb(array $record, array $expected): void
    {
        $processed = $record;
        $this->get(LookUpDB::class)->process(
            [
                'targetField' => 'page_uid',
                'select' => [
                    'table' => 'pages',
                    'fields' => 'uid',
                    'where' => [
                        'AND' => [
                            'condition' => "(title='News' OR title='Events') AND uid>",
                            'value' => 'minUid',
                        ],
                    ],
                    'orderBy' => 'uid ASC',
                    'singleRow' => true,
                ],
                'fields' => [
                    'uid' => ['mapTo' => 'page_uid'],
                ],
            ],
            $processed
        );
        $lookup = $this->createLookup([
            'table' => 'pages',
            'connection' => 'Default',
            'match' => [
                'uid' => ['field' => 'minUid', 'op' => '>'],
            ],
            'filter' => [
                'any' => [
                    ['field' => 'title', 'op' => '=', 'value' => 'News'],
                    ['field' => 'title', 'op' => '=', 'value' => 'Events'],
                ],
            ],
            'columns' => [['column' => 'uid', 'field' => 'page_uid']],
            'orderBy' => ['uid' => 'ASC'],
            'onMissing' => 'remove',
        ]);

        self::assertSame($expected, $processed);
        self::assertSame($processed, $lookup->process($record));
    }
}
