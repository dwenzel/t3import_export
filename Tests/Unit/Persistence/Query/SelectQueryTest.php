<?php

declare(strict_types=1);
namespace CPSIT\T3importExport\Tests\Unit\Persistence\Query;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Persistence\Query\QueryInterface;
use CPSIT\T3importExport\Persistence\Query\SelectQuery;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2022 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

class SelectQueryTest extends TestCase
{
    protected SelectQuery $subject;
    protected ConnectionPool|MockObject $connectionPool;
    protected Connection|MockObject $connection;
    protected DatabaseConnectionService|MockObject $connectionService;
    protected QueryBuilder|MockObject $builder;

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        // the tests use raw SQL (where)
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        $fluidBuilderMethods = [
            'select',
            'from',
            'where',
            'groupBy',
            'orderBy',
            'addOrderBy',
            'setMaxResults',
            'getRestrictions',
            // 'limit' method was removed from QueryBuilder
        ];

        $this->builder = $this->getMockBuilder(QueryBuilder::class)
            ->disableOriginalConstructor()
            ->onlyMethods($fluidBuilderMethods)
            ->getMock();

        // Create restrictions mock to handle getRestrictions()->removeAll()
        $restrictions = $this->createMock(\TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface::class);
        $restrictions->method('removeAll')->willReturnSelf();

        $this->builder->method('getRestrictions')->willReturn($restrictions);

        // Create connection mock
        $this->connection = $this->createMock(Connection::class);
        $this->connection->method('createQueryBuilder')->willReturn($this->builder);

        // Create connection pool mock
        $this->connectionPool = $this->createMock(ConnectionPool::class);
        $this->connectionPool->method('getConnectionForTable')
            ->willReturn($this->connection);

        // Create connection service mock
        $this->connectionService = $this->createMock(DatabaseConnectionService::class);
        $this->connectionService->method('getDatabase')->willReturn($this->connection);

        $this->subject = new SelectQuery($this->connectionPool, $this->connectionService);

        foreach ($fluidBuilderMethods as $method) {
            if ($method !== 'getRestrictions') {
                $this->builder->method($method)->willReturn($this->builder);
            }
        }
    }

    /**
     * valid config:
     * [
     *   'table' => 'foo',
     *   'where' => 'bar=4'
     *   'groupBy => 'baz'
     *   'orderBy' => 'boom'
     *   'limit' => '3'
     * ]
     * any key except `table` is optional
     *
     * @return array[]
      */
    public static function configurationDataProvider(): array
    {
        return [
            'where' => [['table' => 'foo', 'where' => 'bar'], 'where', 'bar'],
            'limit' => [['table' => 'foo', 'limit' => '2'], 'setMaxResults', 2],
            'orderBy' => [['table' => 'foo', 'orderBy' => 'moo'], 'addOrderBy', 'moo'],
            'groupBy' => [['table' => 'foo', 'groupBy' => 'foo'], 'groupBy', 'foo'],
        ];
    }

    #[Test]
    public function testWithConfigurationThrowsExceptionForMissingTable(): void
    {
        $missingFieldName = QueryInterface::TABLE;
        $config = [];

        $expectedMessage = sprintf(SelectQuery::MESSAGE_MISSING_FIELD, $missingFieldName);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(SelectQuery::CODE_MISSING_FIELD);
        $this->expectExceptionMessage($expectedMessage);

        $this->subject->withConfiguration($config);
    }

    #[Test]
    #[DataProvider('configurationDataProvider')]
    public function testWithConfigurationConfiguresQueryBuilder(array $config, string $expectedMethod, $expectedValue): void
    {
        $this->connectionPool->expects($this->once())
            ->method('getConnectionForTable')
            ->with($config[QueryInterface::TABLE])
            ->willReturn($this->connection);

        $this->connection->expects($this->once())
            ->method('createQueryBuilder');

        $this->builder->expects($this->once())
            ->method($expectedMethod)
            ->with(...[$expectedValue]);

        $this->subject->withConfiguration($config)->setQuery();
    }
}
