<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Persistence;

use CPSIT\T3importExport\Persistence\DataTargetDB;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Options `allowedFields` and `ignoreIdentity` of DataTargetDB with a database
 */
class DataTargetDBFieldsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/t3import_export'];

    protected DataTargetDB $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getConnectionPool()->getConnectionForTable('pages')
            ->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'existing', 'doktype' => 1]);
        $this->subject = GeneralUtility::makeInstance(DataTargetDB::class);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function getPages(): array
    {
        return $this->getConnectionPool()->getConnectionForTable('pages')
            ->select(['uid', 'pid', 'title', 'doktype'], 'pages', [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
    }

    /**
     * @test
     */
    public function recordWithIdentityUpdatesExistingRecordByDefault(): void
    {
        $this->subject->persist(['__identity' => 1, 'title' => 'changed'], ['table' => 'pages']);

        $pages = $this->getPages();
        self::assertCount(1, $pages);
        self::assertSame('changed', $pages[0]['title']);
    }

    /**
     * @test
     */
    public function recordWithIdentityIsInsertedIfIdentityIsIgnored(): void
    {
        $this->subject->persist(
            ['__identity' => 1, 'title' => 'new'],
            ['table' => 'pages', 'ignoreIdentity' => '1']
        );

        $pages = $this->getPages();
        self::assertCount(2, $pages);
        self::assertSame('existing', $pages[0]['title']);
        self::assertSame('new', $pages[1]['title']);
    }

    /**
     * @test
     */
    public function onlyAllowedFieldsArePersisted(): void
    {
        $this->subject->persist(
            ['uid' => 1, 'title' => 'new', 'doktype' => 254, 'pid' => 0],
            ['table' => 'pages', 'allowedFields' => 'title,pid']
        );

        $pages = $this->getPages();
        self::assertCount(2, $pages);
        self::assertSame('existing', $pages[0]['title']);
        self::assertSame('new', $pages[1]['title']);
        self::assertNotSame(1, (int)$pages[1]['uid']);
        self::assertNotSame(254, (int)$pages[1]['doktype']);
    }
}
