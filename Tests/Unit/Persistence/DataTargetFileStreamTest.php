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
     * @var list<string>
     */
    protected array $createdFiles = [];

    /**
     * Set up
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    protected function setUp(): void
    {
        $this->mockPersistenceManager();
        $this->subject = new DataTargetFileStream(
            null,
            $this->persistenceManager
        );
        $this->subject->setTargetClass(self::TARGET_CLASS);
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

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    /**
     * Persists the buffers and returns the file info of the result
     */
    protected function persistBuffers(DataTargetFileStream $subject, string ...$buffers): ?FileInfo
    {
        $taskResult = new TaskResult();
        $taskResult->setElements([new DataStream()]);
        foreach ($buffers as $buffer) {
            $subject->persist($this->createDataStreamWithSampleBuffer($buffer));
        }
        $subject->persistAll($taskResult);
        $fileInfo = $taskResult->getInfo();
        if ($fileInfo instanceof FileInfo) {
            $this->createdFiles[] = $fileInfo->getPathname();
        }

        return $fileInfo;
    }

    /**
     * @test
     */
    public function persistWritesTemporaryFileIntoTransientDirectoryOfVarPath(): void
    {
        $fileInfo = $this->persistBuffers($this->subject, 'foo', 'bar');

        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $directory = Environment::getVarPath() . '/transient/t3import_export/';
        self::assertSame($directory, (new TemporaryFileDirectory())->getPath());
        self::assertSame($directory, $fileInfo->getPath() . '/');
        self::assertFileExists($fileInfo->getPathname());
        self::assertSame('foobar', file_get_contents($fileInfo->getPathname()));
    }

    /**
     * @test
     */
    public function persistDoesNotWriteIntoPublicTypo3temp(): void
    {
        $fileInfo = $this->persistBuffers($this->subject, 'foo');

        self::assertInstanceOf(FileInfo::class, $fileInfo);
        self::assertStringNotContainsString('tx_importexport_', $fileInfo->getPathname());
        self::assertStringStartsNotWith(
            Environment::getPublicPath() . '/typo3temp/tx_importexport_',
            $fileInfo->getPathname()
        );
    }

    /**
     * @test
     */
    public function persistUsesRandomFileNames(): void
    {
        $first = $this->persistBuffers($this->subject, 'foo');
        $secondSubject = new DataTargetFileStream(null, $this->persistenceManager);
        $second = $this->persistBuffers($secondSubject, 'bar');

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first->getFilename());
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $second->getFilename());
        self::assertNotSame($first->getFilename(), $second->getFilename());
    }

    /**
     * @test
     */
    public function persistAllDoesNotSetInfoWithoutTemporaryFile(): void
    {
        $taskResult = new TaskResult();
        $taskResult->setElements([new DataStream()]);
        $this->subject->persistAll($taskResult);

        self::assertNull($taskResult->getInfo());
    }

    public function createDataStreamWithSampleBuffer($buffer): DataStream
    {
        $ds = new DataStream();
        $ds->setStreamBuffer($buffer);
        return $ds;
    }
}
