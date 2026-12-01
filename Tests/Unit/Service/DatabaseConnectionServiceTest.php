<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Service;

use CPSIT\T3importExport\Exception\MissingDatabaseException;
use CPSIT\T3importExport\Service\DatabaseConnectionService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class DatabaseConnectionServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function isRegisteredReturnsTrueForConfiguredConnection(): void
    {
        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionNames')->willReturn(['Default', 'legacy']);

        $subject = new DatabaseConnectionService($connectionPool);

        self::assertTrue($subject->isRegistered('legacy'));
    }

    #[Test]
    public function isRegisteredReturnsFalseForUnknownConnection(): void
    {
        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionNames')->willReturn(['Default']);

        $subject = new DatabaseConnectionService($connectionPool);

        self::assertFalse($subject->isRegistered('legacy'));
    }

    #[Test]
    public function getDatabaseReturnsConnectionByName(): void
    {
        $connection = $this->createStub(Connection::class);
        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getConnectionNames')->willReturn(['Default', 'legacy']);
        $connectionPool->expects($this->once())->method('getConnectionByName')
            ->with('legacy')
            ->willReturn($connection);

        $subject = new DatabaseConnectionService($connectionPool);

        self::assertSame($connection, $subject->getDatabase('legacy'));
    }

    #[Test]
    public function getDatabaseThrowsExceptionForUnknownConnection(): void
    {
        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getConnectionNames')->willReturn(['Default']);
        $connectionPool->expects($this->never())->method('getConnectionByName');

        $subject = new DatabaseConnectionService($connectionPool);

        $this->expectException(MissingDatabaseException::class);
        $this->expectExceptionCode(1_449_363_030);

        $subject->getDatabase('legacy');
    }

    #[Test]
    public function constructorUsesConnectionPoolFromGeneralUtilityByDefault(): void
    {
        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionNames')->willReturn(['fromGeneralUtility']);
        GeneralUtility::addInstance(ConnectionPool::class, $connectionPool);

        $subject = new DatabaseConnectionService();

        self::assertTrue($subject->isRegistered('fromGeneralUtility'));
    }
}
