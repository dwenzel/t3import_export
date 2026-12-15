<?php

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

use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Tests\Unit\Traits\MockDatabaseTrait;
use PHPUnit\Framework\TestCase;

/**
 * Class DataTargetDBTest
 *
 * @package CPSIT\T3importExport\Tests\Unit\Persistence
 */
class DataTargetDBTest extends TestCase
{
    use MockDatabaseTrait;

    public const VALID_CONFIG_EMPTY_FIELD = [
        DataTargetDB::FIELD_TABLE => 'foo',
        DataTargetDB::FIELD_SKIP => [
            DataTargetDB::FIELD_IF_EMPTY => [
                DataTargetDB::FIELD_FIELD => 'bar'
            ]
        ]
    ];

    public const VALID_CONFIG_NOT_EMPTY_FIELD = [
        DataTargetDB::FIELD_TABLE => 'foo',
        DataTargetDB::FIELD_SKIP => [
            DataTargetDB::FIELD_IF_NOT_EMPTY => [
                DataTargetDB::FIELD_FIELD => 'bar'
            ]
        ]
    ];

    /**
     * @var DataTargetDB
     */
    protected $subject;

    /**
     * set up subject
     */
    public function setUp(): void
    {
        $this->mockConnectionService();
        $this->connectionPool->method('getConnectionForTable')
            ->willReturn($this->connection);

        $this->subject = new DataTargetDB($this->connectionPool, $this->connectionService);
    }

    public function invalidConfigurationDataProvider(): array
    {
        return [
            'missing field table' => [
                []
            ],
            'field `unsetKeys` is not string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_UNSET_KEYS => []
                ]
            ],
            'skip must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => 'bar'
                ]
            ],
            'skip must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => []
                ]
            ],
            'ifEmpty must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => 'baz'
                    ]
                ]
            ],
            'ifEmpty must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => []
                    ]
                ]
            ],
            'ifNotEmpty must not be string' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => 'baz'
                    ]
                ]
            ],
            'ifNotEmpty must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => []
                    ]
                ]
            ],
            'ifEmpty.field must not be array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => [
                            DataTargetDB::FIELD_FIELD => []
                        ]
                    ]
                ]
            ],
            'ifEmpty.field must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_EMPTY => [
                            DataTargetDB::FIELD_FIELD => ''
                        ]
                    ]
                ]
            ],
            'ifNotEmpty.field must not be array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => [
                            DataTargetDB::FIELD_FIELD => []
                        ]
                    ]
                ]
            ],
            'allowedFields must be string or array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_ALLOWED_FIELDS => 5
                ]
            ],
            'allowedFields must not be empty string' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => '']
            ],
            'allowedFields must not be list of empty items' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => ' , ,']
            ],
            'allowedFields must not be empty array' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => []]
            ],
            'allowedFields must not be null' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => null]
            ],
            'allowedFields array must contain strings only' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => ['title', 5]]
            ],
            'allowedFields array must not contain empty strings' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => ['title', ' ']]
            ],
            'allowedFields array must not contain arrays' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_ALLOWED_FIELDS => ['title', ['pid']]]
            ],
            'ignoreIdentity must be scalar' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_IGNORE_IDENTITY => ['1']]
            ],
            'ifNotEmpty.field must not be empty' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_SKIP => [
                        DataTargetDB::FIELD_IF_NOT_EMPTY => [
                            DataTargetDB::FIELD_FIELD => ''
                        ]
                    ]
                ]
            ],

        ];
    }

    /**
     * @param array $invalidConfig
     * @dataProvider invalidConfigurationDataProvider
     */
    public function testIsConfigurationValidReturnsFalseForInvalidConfig(array $invalidConfig): void
    {
        self::assertFalse(
            $this->subject->isConfigurationValid($invalidConfig)
        );
    }

    public function validConfigurationDataProvider(): array
    {
        return [
            'minimal config' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo'
                ]
            ],
            'table + unsetKeys ' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_UNSET_KEYS => 'bar,baz'
                ]
            ],
            'skip if field `bar` is empty' => [
                self::VALID_CONFIG_EMPTY_FIELD
            ],
            'table + allowedFields as string + ignoreIdentity' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_ALLOWED_FIELDS => 'bar, baz',
                    DataTargetDB::FIELD_IGNORE_IDENTITY => '1'
                ]
            ],
            'table + allowedFields as array' => [
                [
                    DataTargetDB::FIELD_TABLE => 'foo',
                    DataTargetDB::FIELD_ALLOWED_FIELDS => ['bar', 'baz']
                ]
            ],
            'table + ignoreIdentity as bool' => [
                [DataTargetDB::FIELD_TABLE => 'foo', DataTargetDB::FIELD_IGNORE_IDENTITY => true]
            ],
            'skip if field `bar` is not empty' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD
            ],
        ];
    }

    /**
     * @param array $configuration
     * @dataProvider validConfigurationDataProvider
     */
    public function testIsConfigurationValidReturnsTrueForValidConfiguration(array $configuration): void
    {
        $this->assertTrue(
            $this->subject->isConfigurationValid($configuration)
        );
    }

    /**
     * @test
     */
    public function persistUnSetsConfiguredKeys()
    {

        $tableName = 'baz';
        $keyToUnset = 'foo';
        $configuration = [
            DataTargetDB::FIELD_TABLE => $tableName,
            DataTargetDB::FIELD_UNSET_KEYS => $keyToUnset
        ];

        $record = [
            $keyToUnset => 'bar'
        ];
        $expectedRecord = [];
        $this->connection->expects($this->once())
            ->method('insert')
            ->with(
                ...[
                    $tableName,
                    $expectedRecord
                ]
            );

        $this->subject->persist(
            $record,
            $configuration
        );
    }

    /**
     * @test
     */
    public function persistUpdatesRecordsWithIdentityKey()
    {
        $tableName = 'baz';
        $configuration = [
            DataTargetDB::FIELD_TABLE => $tableName,
        ];

        $identity = 'foo';
        $record = [
            DataTargetDB::DEFAULT_IDENTITY_FIELD => $identity,
            'barField' => 'boom'
        ];

        $expectedIdentifiers = ['uid' => $identity];
        $expectedRecord = [
            'barField' => 'boom'
        ];
        $this->connection->expects($this->once())
            ->method('update')
            ->with(
                ...[
                $tableName,
                $expectedRecord,
                $expectedIdentifiers
            ]);

        $this->subject->persist(
            $record,
            $configuration
        );
    }

    public function skipIfDataProvider(): array
    {
        return [
            // $configuration, $record
            'skip b/c field `bar` is empty string' => [
                self::VALID_CONFIG_EMPTY_FIELD,
                ['bar' => '']
            ],
            'skip b/c field `bar` is empty array' => [
                self::VALID_CONFIG_EMPTY_FIELD,
                ['bar' => []]
            ],
            'skip b/c field `bar` is not empty string' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => 'lala']
            ],
            'skip b/c field `bar` is not empty array' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => ['baz']]
            ],
            'skip b/c field `bar` is not empty but float' => [
                self::VALID_CONFIG_NOT_EMPTY_FIELD,
                ['bar' => 3.12]
            ],
        ];
    }

    /**
     * @param array $configuration
     * @param array $record
     * @throws InvalidConfigurationException
     * @dataProvider skipIfDataProvider
     */
    public function testPersistSkipsIfRecordMatchesCondition(array $configuration, array $record): void
    {
        self::assertFalse(
            $this->subject->persist($record, $configuration)
        );

        $this->connectionPool->expects(self::never())
            ->method('getConnectionForTable');
    }

    /**
     * @test
     */
    public function persistWritesAllFieldsWithoutAllowedFields(): void
    {
        $record = ['title' => 'foo', 'pid' => 5, 'deleted' => 0];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('baz', $record);

        $this->subject->persist($record, [DataTargetDB::FIELD_TABLE => 'baz']);
        $this->subject->persistAll();

        self::assertSame([], $this->subject->getMessages());
    }

    public function allowedFieldsDataProvider(): array
    {
        return [
            'comma separated list' => ['title, pid'],
            'array' => [['title', 'pid']],
        ];
    }

    /**
     * @test
     * @dataProvider allowedFieldsDataProvider
     * @param string|array $allowedFields
     */
    public function persistWritesOnlyAllowedFields($allowedFields): void
    {
        $record = ['title' => 'foo', 'pid' => 5, 'uid' => 1, 'deleted' => 1, 'bodytext' => 'x'];
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('baz', ['title' => 'foo', 'pid' => 5]);

        $this->subject->persist(
            $record,
            [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_ALLOWED_FIELDS => $allowedFields]
        );
        self::assertSame([], $this->subject->getMessages());
        $this->subject->persistAll();

        $messages = $this->subject->getMessages();
        self::assertCount(1, $messages);
        $message = reset($messages);
        self::assertSame(DataTargetDB::NOTICE_FIELDS_NOT_ALLOWED, $message->getId());
        self::assertStringContainsString('uid, deleted, bodytext', $message->getMessage());
        self::assertStringContainsString('baz', $message->getMessage());
    }

    /**
     * @test
     */
    public function persistAllReportsFieldsWhichAreNotAllowedOncePerTable(): void
    {
        $configuration = [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_ALLOWED_FIELDS => 'title'];
        $otherConfiguration = [DataTargetDB::FIELD_TABLE => 'other', DataTargetDB::FIELD_ALLOWED_FIELDS => 'title'];

        $this->subject->persist(['title' => 'a', 'uid' => 1], $configuration);
        $this->subject->persist(['title' => 'b'], $configuration);
        $this->subject->persist(['title' => 'c', 'uid' => 3, 'pid' => 1], $configuration);
        $this->subject->persist(['title' => 'd', 'hidden' => 0], $otherConfiguration);
        $this->subject->persistAll(null, $configuration);

        $messages = array_values($this->subject->getAndPurgeMessages());
        self::assertCount(2, $messages);
        self::assertStringStartsWith(
            'The fields uid, pid are not in allowedFields and were not written into table baz (records with these fields: 2).',
            $messages[0]->getMessage()
        );
        self::assertStringStartsWith(
            'The fields hidden are not in allowedFields and were not written into table other (records with these fields: 1).',
            $messages[1]->getMessage()
        );

        $this->subject->persistAll(null, $configuration);
        self::assertSame([], $this->subject->getMessages());
    }

    /**
     * @test
     */
    public function persistSetsConnectionPropertyWithoutDeprecation(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;
            return true;
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            $this->subject->persist(['title' => 'a'], [DataTargetDB::FIELD_TABLE => 'baz']);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations);
        self::assertTrue(property_exists($this->subject, 'connection'));
        self::assertSame($this->connection, $this->subject->connection);
    }

    /**
     * @test
     */
    public function messagesWorkIfSubclassConstructorDoesNotSetMessageContainer(): void
    {
        $connectionPool = $this->connectionPool;
        $subject = new class ($connectionPool) extends DataTargetDB {
            public function __construct($connectionPool)
            {
                $this->connectionPool = $connectionPool;
            }
        };

        $subject->persist(['title' => 'a', 'uid' => 1], [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_ALLOWED_FIELDS => 'title']);
        $subject->persistAll();

        self::assertCount(1, $subject->getAndPurgeMessages());
        self::assertSame([], $subject->getMessages());
    }

    /**
     * @test
     */
    public function persistKeepsIdentityWithAllowedFields(): void
    {
        $this->connection->expects(self::never())->method('insert');
        $this->connection->expects(self::once())
            ->method('update')
            ->with('baz', ['title' => 'foo'], ['uid' => 7]);

        $this->subject->persist(
            [DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'title' => 'foo', 'hidden' => 0],
            [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_ALLOWED_FIELDS => 'title']
        );
    }

    /**
     * @test
     */
    public function persistInsertsRecordWithIdentityIfIdentityIsIgnored(): void
    {
        $this->connection->expects(self::never())->method('update');
        $this->connection->expects(self::once())
            ->method('insert')
            ->with('baz', ['title' => 'foo']);

        $this->subject->persist(
            [DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'title' => 'foo'],
            [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_IGNORE_IDENTITY => 1]
        );
    }

    /**
     * @test
     */
    public function persistUpdatesRecordWithIdentityIfIgnoreIdentityIsFalse(): void
    {
        $this->connection->expects(self::never())->method('insert');
        $this->connection->expects(self::once())
            ->method('update')
            ->with('baz', ['title' => 'foo'], ['uid' => 7]);

        $this->subject->persist(
            [DataTargetDB::DEFAULT_IDENTITY_FIELD => 7, 'title' => 'foo'],
            [DataTargetDB::FIELD_TABLE => 'baz', DataTargetDB::FIELD_IGNORE_IDENTITY => '0']
        );
    }
}
