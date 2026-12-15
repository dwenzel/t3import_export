<?php

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\DataStreamInterface;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Tests\Unit\Traits\MockBasicFileUtilityTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockPersistenceManagerTrait;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

/**
 * Class DataTargetRepositoryTest
 *
 * @package CPSIT\T3importExport\Tests\Unit\Persistence
 * @coversDefaultClass \CPSIT\T3importExport\Persistence\DataTargetFileStream
 */
class DataTargetFileStreamTest extends TestCase
{
    use MockBasicFileUtilityTrait,
        MockPersistenceManagerTrait;

    protected const TARGET_CLASS = 'foo';

    protected DataTargetFileStream $subject;

    /**
     * Set up
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    public function setUp(): void
    {
        $this->mockPersistenceManager();
        $this->subject = new DataTargetFileStream(
            self::TARGET_CLASS,
            null,
            $this->persistenceManager
        );
        $this->mockBasicFileUtility();
    }

    public function testPersistDataSteamInTaskResultIterator(): void
    {
        $this->markTestSkipped('should rewrite it mocking file access');
        $taskResult = new TaskResult();
        $taskResult->setElements(
            [
                $this->createDataStreamWithSampleBuffer('aaaaaaa'),
                $this->createDataStreamWithSampleBuffer('bbbbbbb'),
                $this->createDataStreamWithSampleBuffer('ccccccc'),
                $this->createDataStreamWithSampleBuffer('ddddddd'),
            ]
        );


        $absPath = GeneralUtility::getFileAbsFileName(DataTargetFileStream::TEMP_DIRECTORY . uniqid('', true));
        $tmpPath = $absPath . '/' . uniqid('', true);
        @mkdir($absPath, 0777, true);
        $this->fileUtility->expects($this->once())
            ->method('getUniqueName')
            ->willReturn($tmpPath);
        $mockFileInfo = new FileInfo($tmpPath);

        /** @var DataStreamInterface $streamObject */
        foreach ($taskResult as $streamObject) {
            $this->subject->persist($streamObject, ['flush' => true]);
            $this->assertNull($streamObject->getStreamBuffer());
        }

        $this->subject->persistAll($taskResult);

        $this->assertSame(
            $mockFileInfo,
            $taskResult->getInfo()
        );
        $this->assertFileExists($tmpPath);

        $content = file_get_contents($tmpPath);
        /** @noinspection SpellCheckingInspection */
        $this->assertEquals('aaaaaaabbbbbbbcccccccddddddd', $content);

        unlink($tmpPath);
        rmdir($absPath);
    }

    /**
     * @test
     */
    public function persistWritesTemporaryFileWithRandomNameBelowVarDirectory(): void
    {
        $taskResult = new TaskResult();
        $taskResult->setElements([
            $this->createDataStreamWithSampleBuffer('aaa'),
            $this->createDataStreamWithSampleBuffer('bbb'),
        ]);

        foreach ($taskResult as $streamObject) {
            $this->subject->persist($streamObject, ['flush' => true]);
        }
        $this->subject->persistAll($taskResult);

        $fileInfo = $taskResult->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $path = $fileInfo->getPathname();
        try {
            self::assertSame(
                realpath(Environment::getVarPath() . '/' . TemporaryFileDirectory::RELATIVE_PATH),
                realpath(dirname($path))
            );
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', basename($path));
            self::assertStringNotContainsString(DataTargetFileStream::TEMP_DIRECTORY, $path);
            self::assertSame('aaabbb', file_get_contents($path));
            self::assertNotNull((new TemporaryFileDirectory())->resolveFile($fileInfo));
        } finally {
            unlink($path);
        }
    }

    /**
     * @test
     */
    public function persistWritesEachTargetIntoOwnTemporaryFile(): void
    {
        $other = new DataTargetFileStream(self::TARGET_CLASS, null, $this->persistenceManager);
        $first = new TaskResult();
        $first->setElements([$this->createDataStreamWithSampleBuffer('first')]);
        $second = new TaskResult();
        $second->setElements([$this->createDataStreamWithSampleBuffer('second')]);

        $this->subject->persist($first->current());
        $this->subject->persistAll($first);
        $other->persist($second->current());
        $other->persistAll($second);

        $firstPath = $first->getInfo()->getPathname();
        $secondPath = $second->getInfo()->getPathname();
        try {
            self::assertNotSame($firstPath, $secondPath);
            self::assertSame('first', file_get_contents($firstPath));
            self::assertSame('second', file_get_contents($secondPath));
        } finally {
            unlink($firstPath);
            unlink($secondPath);
        }
    }

    /**
     * @test
     */
    public function persistAllDoesNotSetInfoWithoutTemporaryFile(): void
    {
        $taskResult = new TaskResult();
        $taskResult->setElements([$this->createDataStreamWithSampleBuffer('aaa')]);

        $this->subject->persistAll($taskResult);

        self::assertNull($taskResult->getInfo());
    }

    /**
     * @test
     */
    public function exceptionForMissingTemporaryDirectoryDoesNotContainPath(): void
    {
        $path = Environment::getVarPath() . '/transient/t3import_export/';
        $temporaryFileDirectory = $this->getMockBuilder(TemporaryFileDirectory::class)
            ->onlyMethods(['create'])
            ->getMock();
        $temporaryFileDirectory->method('create')
            ->willThrowException(new \RuntimeException('Could not create directory "' . $path . '"!', 1170251401));
        GeneralUtility::addInstance(TemporaryFileDirectory::class, $temporaryFileDirectory);
        GeneralUtility::addInstance(TemporaryFileDirectory::class, $temporaryFileDirectory);

        try {
            $this->subject->persist($this->createDataStreamWithSampleBuffer('aaa'));
            self::fail('Exception expected');
        } catch (FileOperationErrorException $exception) {
            self::assertSame(1795600101, $exception->getCode());
            self::assertStringNotContainsString($path, $exception->getMessage());
            self::assertStringNotContainsString('transient', $exception->getMessage());
        } finally {
            GeneralUtility::purgeInstances();
        }
    }

    public function createDataStreamWithSampleBuffer($buffer): DataStream
    {
        $ds = new DataStream();
        $ds->setStreamBuffer($buffer);
        return $ds;
    }
}
