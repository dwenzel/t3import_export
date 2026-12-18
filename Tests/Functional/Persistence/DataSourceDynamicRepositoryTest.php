<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Extensions\test_dynamic_repository\Classes\Domain\Model\Page;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Extensions\test_dynamic_repository\Classes\Domain\Model\PageWithoutRepository;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * DataSourceDynamicRepository reads records with the repository of a model
 */
class DataSourceDynamicRepositoryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'typo3conf/ext/t3import_export',
        'typo3conf/ext/t3import_export/Tests/Functional/Fixtures/Extensions/test_dynamic_repository',
    ];

    protected DataSourceDynamicRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'first', 'doktype' => 1]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 0, 'title' => 'second', 'doktype' => 1]);
        $this->subject = GeneralUtility::makeInstance(DataSourceDynamicRepository::class);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * @return string[]
     */
    protected function getTitles(iterable $records): array
    {
        $titles = [];
        foreach ($records as $record) {
            $titles[] = $record->getTitle();
        }
        sort($titles);
        return $titles;
    }

    /**
     * @test
     */
    public function getRecordsReadsRecordsWithTheRepositoryOfTheClass(): void
    {
        $records = $this->subject->getRecords(['class' => Page::class]);

        self::assertSame(['first', 'second'], $this->getTitles($records));
    }

    /**
     * @test
     */
    public function getRecordsAppliesConstraints(): void
    {
        $records = $this->subject->getRecords([
            'class' => Page::class,
            'constraints' => [
                'equals' => ['title' => 'second'],
            ],
        ]);

        self::assertSame(['second'], $this->getTitles($records));
    }

    /**
     * @test
     */
    public function getRecordsAppliesLogicalOr(): void
    {
        $records = $this->subject->getRecords([
            'class' => Page::class,
            'constraints' => [
                'or' => [
                    'equals' => ['title' => 'first'],
                    'like' => ['title' => 'sec%'],
                ],
            ],
        ]);

        self::assertSame(['first', 'second'], $this->getTitles($records));
    }

    /**
     * @test
     */
    public function getRecordsAppliesLogicalNot(): void
    {
        $records = $this->subject->getRecords([
            'class' => Page::class,
            'constraints' => [
                'not' => [
                    'equals' => ['title' => 'first'],
                ],
            ],
        ]);

        self::assertSame(['second'], $this->getTitles($records));
    }

    /**
     * @test
     */
    public function getRecordsRefusesClassWithoutRepository(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->subject->getRecords(['class' => PageWithoutRepository::class]);
    }
}
