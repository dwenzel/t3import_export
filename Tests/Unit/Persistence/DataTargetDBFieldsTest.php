<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\T3importExport\Messaging\Message;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Tests\Unit\Traits\MockDatabaseTrait;
use PHPUnit\Framework\TestCase;

/**
 * Options `allowedFields` and `ignoreIdentity` of DataTargetDB
 *
 * @coversDefaultClass \CPSIT\T3importExport\Persistence\DataTargetDB
 */
class DataTargetDBFieldsTest extends TestCase
{
    use MockDatabaseTrait;

    protected DataTargetDB $subject;

    protected function setUp(): void
    {
        $this->mockConnectionService();
        $this->connectionPool->method('getConnectionForTable')
            ->willReturn($this->connection);

        $this->subject = new DataTargetDB($this->connectionPool, $this->connectionService);
    }

    /**
     * @return array<string, array{array}>
     */
    public function invalidConfigurationDataProvider(): array
    {
        return [
            'allowedFields is integer' => [['table' => 'foo', 'allowedFields' => 5]],
            'allowedFields is empty array' => [['table' => 'foo', 'allowedFields' => []]],
            'allowedFields array with non-string' => [['table' => 'foo', 'allowedFields' => ['bar', ['baz']]]],
            'allowedFields array with empty string' => [['table' => 'foo', 'allowedFields' => ['bar', ' ']]],
            'allowedFields is empty' => [['table' => 'foo', 'allowedFields' => '']],
            'allowedFields contains only separators' => [['table' => 'foo', 'allowedFields' => ' , ']],
            'ignoreIdentity is array' => [['table' => 'foo', 'ignoreIdentity' => ['1']]],
        ];
    }

    /**
     * @test
     * @dataProvider invalidConfigurationDataProvider
     */
    public function isConfigurationValidReturnsFalseForInvalidOptions(array $configuration): void
    {
        self::assertFalse($this->subject->isConfigurationValid($configuration));
    }

    /**
     * @test
     */
    public function isConfigurationValidReturnsTrueForValidOptions(): void
    {
        self::assertTrue(
            $this->subject->isConfigurationValid(
                ['table' => 'foo', 'allowedFields' => 'title, bodytext', 'ignoreIdentity' => '1']
            )
        );
    }

    /**
     * @test
     */
    public function persistInsertsAllFieldsWithoutAllowedFields(): void
    {
        $record = ['title' => 'foo', 'uid' => 5, 'pid' => 7];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', $record);

        self::assertTrue($this->subject->persist($record, ['table' => 'tt_content']));
    }

    /**
     * @test
     */
    public function persistRemovesFieldsWhichAreNotAllowed(): void
    {
        $record = ['title' => 'foo', 'bodytext' => 'bar', 'uid' => 5, 'CType' => 'html'];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', ['title' => 'foo', 'bodytext' => 'bar']);

        $this->subject->persist($record, ['table' => 'tt_content', 'allowedFields' => 'title,bodytext,header']);
    }

    /**
     * @test
     */
    public function isConfigurationValidAcceptsAllowedFieldsAsArrayOfStrings(): void
    {
        self::assertTrue(
            $this->subject->isConfigurationValid(['table' => 'foo', 'allowedFields' => ['title', 'bodytext']])
        );
    }

    /**
     * @test
     */
    public function persistRemovesFieldsWhichAreNotInAllowedFieldsArray(): void
    {
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', ['title' => 'foo']);

        $this->subject->persist(
            ['title' => 'foo', 'pid' => 3],
            ['table' => 'tt_content', 'allowedFields' => ['10' => 'title', '20' => 'header']]
        );
    }

    /**
     * @test
     */
    public function persistUpdatesByIdentityWithAllowedFields(): void
    {
        $record = ['__identity' => 12, 'title' => 'foo', 'cruser_id' => 1];
        $this->connection->expects(self::never())->method('insert');
        $this->connection->expects(self::once())
            ->method('update')
            ->with('tt_content', ['title' => 'foo'], ['uid' => 12]);

        $this->subject->persist($record, ['table' => 'tt_content', 'allowedFields' => 'title']);
    }

    /**
     * @test
     */
    public function persistUpdatesByIdentityByDefault(): void
    {
        $record = ['__identity' => 12, 'title' => 'foo'];
        $this->connection->expects(self::never())->method('insert');
        $this->connection->expects(self::once())
            ->method('update')
            ->with('tt_content', ['title' => 'foo'], ['uid' => 12]);

        $this->subject->persist($record, ['table' => 'tt_content']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public function ignoreIdentityDataProvider(): array
    {
        return [
            'integer' => [1],
            'string' => ['1'],
            'boolean' => [true],
        ];
    }

    /**
     * @test
     * @dataProvider ignoreIdentityDataProvider
     */
    public function persistInsertsRecordWithIdentityIfIdentityIsIgnored(mixed $ignoreIdentity): void
    {
        $record = ['__identity' => 12, 'title' => 'foo'];
        $this->connection->expects(self::never())->method('update');
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', ['title' => 'foo']);

        $this->subject->persist($record, ['table' => 'tt_content', 'ignoreIdentity' => $ignoreIdentity]);
    }

    /**
     * @test
     */
    public function persistUpdatesByIdentityIfIgnoreIdentityIsDisabled(): void
    {
        $record = ['__identity' => 12, 'title' => 'foo'];
        $this->connection->expects(self::once())
            ->method('update')
            ->with('tt_content', ['title' => 'foo'], ['uid' => 12]);

        $this->subject->persist($record, ['table' => 'tt_content', 'ignoreIdentity' => '0']);
    }

    /**
     * @test
     */
    public function persistAllReportsRemovedFieldsOnce(): void
    {
        $configuration = ['table' => 'tt_content', 'allowedFields' => 'title'];
        $this->subject->persist(['title' => 'a', 'uid' => 1], $configuration);
        $this->subject->persist(['title' => 'b', 'pid' => 2, 'uid' => 3], $configuration);
        $this->subject->persist(['title' => 'c'], $configuration);

        $this->subject->persistAll(null, $configuration);
        $messages = $this->subject->getAndPurgeMessages();

        self::assertCount(1, $messages);
        /** @var Message $message */
        $message = $messages[0];
        self::assertSame(1795400501, $message->getId());
        self::assertStringContainsString('uid, pid', $message->getMessage());
        self::assertStringContainsString('tt_content', $message->getMessage());
        self::assertStringContainsString('(2 records)', $message->getMessage());

        $this->subject->persistAll(null, $configuration);
        self::assertSame([], $this->subject->getAndPurgeMessages());
    }

    /**
     * @test
     */
    public function persistAllReportsNothingWithoutRemovedFields(): void
    {
        $configuration = ['table' => 'tt_content', 'allowedFields' => 'title'];
        $this->subject->persist(['title' => 'a'], $configuration);

        $this->subject->persistAll(null, $configuration);

        self::assertSame([], $this->subject->getAndPurgeMessages());
    }

    /**
     * @test
     */
    public function allowedFieldsWorkInSubclassWhoseConstructorDoesNotCallParentConstructor(): void
    {
        $subject = new class ($this->connectionPool, $this->connectionService) extends DataTargetDB {
            public function __construct($connectionPool, $connectionService)
            {
                $this->connectionPool = $connectionPool;
                $this->connectionService = $connectionService;
            }
        };
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', ['title' => 'a']);
        $configuration = ['table' => 'tt_content', 'allowedFields' => 'title'];

        $subject->persist(['title' => 'a', 'uid' => 1], $configuration);
        $subject->persistAll(null, $configuration);

        $messages = $subject->getAndPurgeMessages();
        self::assertCount(1, $messages);
        self::assertSame(1795400501, $messages[0]->getId());
    }

    /**
     * @test
     */
    public function getMessagesReturnsEmptyArrayWithoutConstructor(): void
    {
        $subject = (new \ReflectionClass(DataTargetDB::class))->newInstanceWithoutConstructor();

        self::assertSame([], $subject->getMessages());
        self::assertSame([], $subject->getAndPurgeMessages());
    }
}
