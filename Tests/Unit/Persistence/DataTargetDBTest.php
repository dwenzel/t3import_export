<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

/***************************************************************
 *  Copyright notice
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *  All rights reserved
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Class DataTargetDBTest
 */
class DataTargetDBTest extends TestCase
{
    final public const array VALID_CONFIG_EMPTY_FIELD = [
        DataTargetDB::FIELD_TABLE => 'foo',
        DataTargetDB::FIELD_SKIP => [
            DataTargetDB::FIELD_IF_EMPTY => [
                DataTargetDB::FIELD_FIELD => 'bar',
            ],
        ],
    ];

    final public const array VALID_CONFIG_NOT_EMPTY_FIELD = [
        DataTargetDB::FIELD_TABLE => 'foo',
        DataTargetDB::FIELD_SKIP => [
            DataTargetDB::FIELD_IF_NOT_EMPTY => [
                DataTargetDB::FIELD_FIELD => 'bar',
            ],
        ],
    ];

    /**
     * @var DataTargetDB
     */
    protected $subject;

    /**
     * @var ConnectionPool&MockObject
     */
    protected ConnectionPool $connectionPool;

    /**
     * @var Connection&MockObject
     */
    protected Connection $connection;

    /**
     * @var DatabaseConnectionService&MockObject
     */
    protected DatabaseConnectionService $connectionService;

    /**
     * set up subject
     */
    protected function setUp(): void
    {
        // Create connection mock
        $this->connection = $this->createMock(Connection::class);

        // Create connection pool mock
        $this->connectionPool = $this->createMock(ConnectionPool::class);
        $this->connectionPool->method('getConnectionForTable')
            ->willReturn($this->connection);

        // Create connection service mock
        $this->connectionService = $this->createMock(DatabaseConnectionService::class);
        $this->connectionService->method('getDatabase')->willReturn($this->connection);

        $this->subject = new DataTargetDB($this->connectionPool, $this->connectionService);
    }

    public static function invalidConfigurationDataProvider(): array
    {
        return [
            'missing field table' => [
                [],
            ],
            'field `unsetKeys` is not string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_UNSET_KEYS => [],
                ],
            ],
            'skip must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => 'bar',
                ],
            ],
            'skip must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [],
                ],
            ],
            'ifEmpty must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => 'baz',
                    ],
                ],
            ],
            'ifEmpty must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => [],
                    ],
                ],
            ],
            'ifNotEmpty must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => 'baz',
                    ],
                ],
            ],
            'ifNotEmpty must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => [],
                    ],
                ],
            ],
            'ifEmpty.field must not be array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => [
                            DataTargetDB::FIELD_FIELD => [],
                        ],
                    ],
                ],
            ],
            'ifEmpty.field must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => [
                            DataTargetDB::FIELD_FIELD => '',
                        ],
                    ],
                ],
            ],
            'ifNotEmpty.field must not be array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => [
                            DataTargetDB::FIELD_FIELD => [],
                        ],
                    ],
                ],
            ],
            'ifNotEmpty.field must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => [
                            DataTargetDB::FIELD_FIELD => '',
                        ],
                    ],
                ],
            ],

        ];
    }

    #[DataProvider('invalidConfigurationDataProvider')]
    public function testIsConfigurationValidReturnsFalseForInvalidConfig(array $invalidConfig): void
    {
        self::assertFalse(
            $this->subject->isConfigurationValid($invalidConfig)
        );
    }

    public static function validConfigurationDataProvider(): array
    {
        return [
            'minimal config' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                ],
            ],
            'table + unsetKeys ' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_UNSET_KEYS => 'bar,baz',
                ],
            ],
            'skip if field `bar` is empty' => [
                self::VALID_CONFIG_EMPTY_FIELD,
            ],
            'allowedFields as list' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_ALLOWED_FIELDS => 'header, bodytext',
                ],
            ],
            'allowedFields as array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_ALLOWED_FIELDS => ['header', 'bodytext'],
                ],
            ],
            'ignoreIdentity' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_IGNORE_IDENTITY => true,
                ],
            ],
            'skip if field `bar` is not empty' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
            ],
        ];
    }

    #[DataProvider('validConfigurationDataProvider')]
    public function testIsConfigurationValidReturnsTrueForValidConfiguration(array $configuration): void
    {
        $this->assertTrue(
            $this->subject->isConfigurationValid($configuration)
        );
    }

    #[Test]
    public function persistUnSetsConfiguredKeys()
    {
        $tableName = 'baz';
        $keyToUnset = 'foo';
        $configuration = [
            DataTargetDB::FIELD_TABLE => $tableName,
            DataTargetDB::FIELD_UNSET_KEYS => $keyToUnset,
        ];

        $record = [
            $keyToUnset => 'bar',
        ];
        $expectedRecord = [];
        $this->connection->expects($this->once())
            ->method('insert')
            ->with(
                ...[
                    $tableName,
                    $expectedRecord,
                ]
            );

        $this->subject->persist(
            $record,
            $configuration
        );
    }

    #[Test]
    public function persistUpdatesRecordsWithIdentityKey()
    {
        $tableName = 'baz';
        $configuration = [
            DataTargetDB::FIELD_TABLE => $tableName,
        ];

        $identity = 'foo';
        $record = [
            DataTargetDB::DEFAULT_IDENTITY_FIELD => $identity,
            'barField' => 'boom',
        ];

        $expectedIdentifiers = ['uid' => $identity];
        $expectedRecord = [
            'barField' => 'boom',
        ];
        $this->connection->expects($this->once())
            ->method('update')
            ->with(
                ...[
                $tableName,
                $expectedRecord,
                $expectedIdentifiers,
            ]
            );

        $this->subject->persist(
            $record,
            $configuration
        );
    }

    public static function skipIfDataProvider(): array
    {
        return [
            // $configuration, $record
            'skip b/c field `bar` is empty string' => [
                self::VALID_CONFIG_EMPTY_FIELD,
                ['bar' => ''],
            ],
            'skip b/c field `bar` is empty array' => [
                self::VALID_CONFIG_EMPTY_FIELD,
                ['bar' => []],
            ],
            'skip b/c field `bar` is not empty string' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => 'lala'],
            ],
            'skip b/c field `bar` is not empty array' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => ['baz']],
            ],
            'skip b/c field `bar` is not empty but float' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => 3.12],
            ],
        ];
    }

    /**
     * @throws InvalidConfigurationException
     */
    #[DataProvider('skipIfDataProvider')]
    public function testPersistSkipsIfRecordMatchesCondition(array $configuration, array $record): void
    {
        self::assertFalse(
            $this->subject->persist($record, $configuration)
        );

        $this->connectionPool->expects(self::never())
            ->method('getConnectionForTable');
    }

    public static function invalidAllowedFieldsDataProvider(): \Generator
    {
        yield 'empty string' => [''];
        yield 'only commas' => [' , '];
        yield 'empty array' => [[]];
        yield 'integer' => [1];
        yield 'array with integer' => [['header', 1]];
        yield 'array with empty string' => [['header', '']];
        yield 'nested array' => [[['header']]];
    }

    #[Test]
    #[DataProvider('invalidAllowedFieldsDataProvider')]
    public function isConfigurationValidReturnsFalseForInvalidAllowedFields(mixed $allowedFields): void
    {
        self::assertFalse(
            $this->subject->isConfigurationValid([
                DataTargetDB::FIELD_TABLE => 'foo',
                DataTargetDB::FIELD_ALLOWED_FIELDS => $allowedFields,
            ])
        );
    }

    #[Test]
    public function isConfigurationValidReturnsFalseForInvalidIgnoreIdentity(): void
    {
        self::assertFalse(
            $this->subject->isConfigurationValid([
                DataTargetDB::FIELD_TABLE => 'foo',
                DataTargetDB::FIELD_IGNORE_IDENTITY => ['1'],
            ])
        );
    }

    #[Test]
    public function isConfigurationValidReturnsFalseForAllowedFieldsNull(): void
    {
        // e.g. `allowedFields:` without value in YAML
        self::assertFalse(
            $this->subject->isConfigurationValid([
                DataTargetDB::FIELD_TABLE => 'foo',
                DataTargetDB::FIELD_ALLOWED_FIELDS => null,
            ])
        );
    }

    #[Test]
    public function persistWritesNoFieldForAllowedFieldsNull(): void
    {
        $configuration = [
            DataTargetDB::FIELD_TABLE => 'tt_content',
            DataTargetDB::FIELD_ALLOWED_FIELDS => null,
        ];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', []);

        $this->subject->persist(['header' => 'Header', 'pid' => 5], $configuration);
    }

    #[Test]
    public function persistWritesOnlyAllowedFields(): void
    {
        $configuration = [
            DataTargetDB::FIELD_TABLE => 'tt_content',
            DataTargetDB::FIELD_ALLOWED_FIELDS => 'header, bodytext',
        ];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('tt_content', ['header' => 'Header', 'bodytext' => 'Text']);

        $this->subject->persist(
            ['header' => 'Header', 'bodytext' => 'Text', 'pid' => 5, 'deleted' => 1],
            $configuration
        );
        $result = new TaskResult();
        $this->subject->persistAll($result, $configuration);

        $messages = $result->getMessages();
        self::assertCount(1, $messages);
        self::assertSame(DataTargetDB::NOTICE_FIELDS_NOT_ALLOWED, $messages[0]->getId());
        self::assertSame(Message::SEVERITY_NOTICE, $messages[0]->getSeverity());
        self::assertStringContainsString('The fields pid, deleted of 1 records', $messages[0]->getMessage());
        self::assertStringContainsString('table tt_content', $messages[0]->getMessage());
    }

    #[Test]
    public function persistAllReportsDroppedFieldsOncePerTable(): void
    {
        $configuration = [
            DataTargetDB::FIELD_TABLE => 'tt_content',
            DataTargetDB::FIELD_ALLOWED_FIELDS => ['header'],
        ];
        $this->connection->expects(self::exactly(4))->method('insert');

        $this->subject->persist(['header' => 'a', 'pid' => 1], $configuration);
        $this->subject->persist(['header' => 'b', 'pid' => 2], $configuration);
        $this->subject->persist(['header' => 'c'], $configuration);
        $this->subject->persist(['header' => 'd', 'pid' => 3, 'hidden' => 1], $configuration);
        $result = new TaskResult();
        $this->subject->persistAll($result, $configuration);

        $messages = $result->getAndPurgeMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('The fields pid, hidden of 3 records', $messages[0]->getMessage());

        // nothing left for the next call
        $this->subject->persistAll($result, $configuration);
        self::assertSame([], $result->getMessages());
    }

    #[Test]
    public function persistAllWithoutTaskResultDoesNotFail(): void
    {
        $configuration = [DataTargetDB::FIELD_TABLE => 'tt_content', DataTargetDB::FIELD_ALLOWED_FIELDS => 'header'];
        $this->subject->persist(['header' => 'a', 'pid' => 1], $configuration);

        $this->subject->persistAll(null, $configuration);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function persistKeepsIdentityWithAllowedFields(): void
    {
        $configuration = [
            DataTargetDB::FIELD_TABLE => 'tt_content',
            DataTargetDB::FIELD_ALLOWED_FIELDS => 'header',
        ];
        $this->connection->expects(self::once())
            ->method('update')
            ->with('tt_content', ['header' => 'Header'], ['uid' => 7]);

        $this->subject->persist(
            [DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'header' => 'Header', 'bodytext' => 'Text'],
            $configuration
        );
    }

    #[Test]
    public function persistInsertsRecordWithIdentityIfIdentityIsIgnored(): void
    {
        $configuration = [
            DataTargetDB::FIELD_TABLE => 'tt_content',
            DataTargetDB::FIELD_IGNORE_IDENTITY => true,
        ];
        $this->connection->expects(self::never())->method('update');
        $this->connection->expects(self::exactly(2))
            ->method('insert')
            ->with('tt_content', ['header' => 'Header']);

        $this->subject->persist([DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'header' => 'Header'], $configuration);
        $this->subject->persist([DataTargetDB::DEFAULT_IDENTITY_FIELD => 8, 'header' => 'Header'], $configuration);
        $result = new TaskResult();
        $this->subject->persistAll($result, $configuration);

        $messages = $result->getMessages();
        self::assertCount(1, $messages);
        self::assertSame(DataTargetDB::NOTICE_IDENTITY_IGNORED, $messages[0]->getId());
        self::assertStringContainsString('of 2 records', $messages[0]->getMessage());
    }

    #[Test]
    public function persistUpdatesRecordWithIdentityByDefault(): void
    {
        $this->connection->expects(self::once())
            ->method('update')
            ->with('tt_content', ['header' => 'Header', 'pid' => 3], ['uid' => 7]);

        $configuration = [DataTargetDB::FIELD_TABLE => 'tt_content', DataTargetDB::FIELD_IGNORE_IDENTITY => false];
        $this->subject->persist(
            [DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'header' => 'Header', 'pid' => 3],
            $configuration
        );
        $result = new TaskResult();
        $this->subject->persistAll($result, $configuration);

        self::assertSame([], $result->getMessages());
    }

    #[Test]
    public function messagesWorkForSubclassWithOwnConstructor(): void
    {
        $subject = new class ($this->connectionPool, $this->connectionService) extends DataTargetDB {
            public function __construct(ConnectionPool $connectionPool, DatabaseConnectionService $connectionService)
            {
                // a subclass which does not call the parent constructor
                $this->connectionPool = $connectionPool;
                $this->connectionService = $connectionService;
            }
        };
        $configuration = [DataTargetDB::FIELD_TABLE => 'tt_content', DataTargetDB::FIELD_ALLOWED_FIELDS => 'header'];

        $subject->persist(['header' => 'a', 'pid' => 1], $configuration);
        $result = new TaskResult();
        $subject->persistAll($result, $configuration);

        self::assertCount(1, $result->getMessages());
    }
}
