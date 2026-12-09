<?php

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\DataStreamInterface;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use CPSIT\T3importExport\Tests\Unit\Traits\MockBasicFileUtilityTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockObjectManagerTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockPersistenceManagerTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockXmlWriterTrait;
use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Utility\File\BasicFileUtility;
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
class DataTargetXMLStreamTest extends TestCase
{
    use MockBasicFileUtilityTrait,
        MockXmlWriterTrait,
        MockPersistenceManagerTrait,
        MockObjectManagerTrait;

    protected const TARGET_CLASS = 'baz';

    protected DataTargetXMLStream $subject;

    protected string $templateDirectory = '';

    /**
     * Set up
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    public function setUp(): void
    {
        $this->mockBasicFileUtility()
            ->mockPersistenceManager()
            ->mockXmlWriter();
        $this->subject = new DataTargetXMLStream(
            self::TARGET_CLASS,
            null,
            $this->persistenceManager
        );
    }

    /**
     * @outputBuffering enabled
     * @throws FileOperationErrorException
     */
    public function testPersistDataStreamInTaskResultIteratorWithDirectOutput(): void
    {
        $this->markTestIncomplete('test fails after refactoring');
        $taskResult = new TaskResult();
        $taskResult->setElements(
            [
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
            ]
        );

        $config = [
            'flush' => true
        ];

        /** @var DataStreamInterface $streamObject */
        foreach ($taskResult as $streamObject) {
            $this->subject->persist($streamObject, $config);
            $this->assertNull($streamObject->getStreamBuffer());
        }

        $this->subject->persistAll($taskResult, $config);
        $this->expectOutputString('<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a><a>b</a><a>b</a><a>b</a></rows>');
    }

    public function createDataStreamWithSampleBuffer($buffer): DataStream
    {
        $ds = new DataStream();
        $ds->setStreamBuffer($buffer);
        return $ds;
    }

    /**
     * @outputBuffering enabled
     */
    public function testPersistDataStreamInTaskResultIteratorWithDirectOutputAndCustomConfig(): void
    {
        /**
         * @see DataTargetFileStreamTest::testPersistDataSteamInTaskResultIterator()
         */
        $this->markTestIncomplete('this test seems to be a duplicate of DataTargetFileStreamTest::testPersistDataSteamInTaskResultIterator()');
        $taskResult = new TaskResult();
        $taskResult->setElements(
            [
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
            ]
        );

        $absPath = GeneralUtility::getFileAbsFileName(DataTargetFileStream::TEMP_DIRECTORY . uniqid('', true));
        $tmpPath = $absPath . '/' . uniqid('', true);
        @mkdir($absPath, 0777, true);
        $this->fileUtility->expects($this->once())
            ->method('getUniqueName')
            ->willReturn($tmpPath);

        $config = [
            'rootNodeName' => 'test',
            'header' => '<xml myheader="123">',
            'flush' => true
        ];

        $mockFileInfo = new FileInfo($tmpPath);

        $this->objectManager->expects($this->at(0))
            ->method('get')
            ->with(...[BasicFileUtility::class])
            ->willReturn($this->fileUtility);
        $this->objectManager->expects($this->at(1))
            ->method('get')
            ->with(...[FileInfo::class])
            ->willReturn($mockFileInfo);

        /** @var DataStreamInterface $streamObject */
        foreach ($taskResult as $streamObject) {
            $this->subject->persist($streamObject, $config);
            $this->assertNull($streamObject->getStreamBuffer());
        }

        $this->subject->persistAll($taskResult, $config);
        $this->expectOutputString($config['header'] . '<test><a>b</a><a>b</a><a>b</a><a>b</a></test>');
    }

    public function testPersistDataSteamXMLInTaskResultIteratorWithFileOutput(): void
    {
        $this->markTestIncomplete('test fails after refactoring');

        $taskResult = new TaskResult();
        $taskResult->setElements(
            [
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
                $this->createDataStreamWithSampleBuffer('<a>b</a>'),
            ]
        );

        $config = [
            'rootNodeName' => 'test',
            'header' => '<xml myheader="123">',
            'flush' => true,
            'output' => 'file'
        ];

        $absPath = GeneralUtility::getFileAbsFileName('typo3temp/test_mock_' . uniqid('', true));
        $tmpPath = $absPath . '/' . uniqid('', true);
        @mkdir($absPath, 0777, true);
        $this->fileUtility->expects($this->once())
            ->method('getUniqueName')
            ->willReturn($tmpPath);

        /** @var FileInfo $mockFileInfo */
        $mockFileInfo = new FileInfo($tmpPath);

        $this->objectManager->expects($this->at(0))
            ->method('get')
            ->with(...[BasicFileUtility::class])
            ->willReturn($this->fileUtility);
        $this->objectManager->expects($this->at(1))
            ->method('get')
            ->with(...[FileInfo::class])
            ->willReturn($mockFileInfo);

        /** @var DataStreamInterface $streamObject */
        foreach ($taskResult as $streamObject) {
            $this->subject->persist($streamObject, $config);
            $this->assertNull($streamObject->getStreamBuffer());
        }

        $this->subject->persistAll($taskResult);
        $this->assertInstanceOf(
            FileInfo::class,
            $taskResult->getInfo()
        );

        $this->assertFileExists($tmpPath);

        $content = file_get_contents($tmpPath);
        $this->assertEquals($config['header'] . '<test><a>b</a><a>b</a><a>b</a><a>b</a></test>', $content);

        unlink($tmpPath);
        rmdir($absPath);
    }

    /**
     * Calls the protected `loadTemplate()` with a temporary allowed directory `allowed/`
     */
    protected function loadTemplate(string $template)
    {
        $method = new \ReflectionMethod($this->subject, 'loadTemplate');
        $method->setAccessible(true);

        return $method->invoke($this->subject, ['template' => $template]);
    }

    protected function createTemplateDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('t3import-export-template', true);
        mkdir($directory . '/allowed', 0777, true);
        mkdir($directory . '/outside', 0777, true);
        $this->templateDirectory = $directory;
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories'] = [$directory . '/allowed'];

        return $directory;
    }

    protected function tearDown(): void
    {
        if ($this->templateDirectory !== '') {
            GeneralUtility::rmdir($this->templateDirectory, true);
        }
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']);
        parent::tearDown();
    }

    /**
     * @test
     */
    public function loadTemplateReadsTemplateOfAllowedDirectory(): void
    {
        $directory = $this->createTemplateDirectory();
        file_put_contents($directory . '/allowed/template.xml', '<export>{{CONTENT}}</export>');

        self::assertSame('<export>{{CONTENT}}</export>', $this->loadTemplate($directory . '/allowed/template.xml'));
    }

    /**
     * @test
     */
    public function loadTemplateReturnsEmptyStringForMissingTemplateOfAllowedDirectory(): void
    {
        $directory = $this->createTemplateDirectory();

        self::assertSame('', $this->loadTemplate($directory . '/allowed/missing.xml'));
    }

    /**
     * @test
     */
    public function loadTemplateRefusesTemplateOutsideOfAllowedDirectories(): void
    {
        $directory = $this->createTemplateDirectory();
        file_put_contents($directory . '/outside/.env', 'secret-content');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->loadTemplate($directory . '/outside/.env');
    }

    /**
     * @test
     */
    public function loadTemplateRefusesRelativePathOutsideOfAllowedDirectories(): void
    {
        $this->createTemplateDirectory();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->loadTemplate('typo3conf/LocalConfiguration.php');
    }

    /**
     * @test
     */
    public function loadTemplateRefusesDotDotSegments(): void
    {
        $directory = $this->createTemplateDirectory();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_PATH_NOT_ALLOWED);

        $this->loadTemplate($directory . '/allowed/../outside/.env');
    }

    /**
     * @test
     */
    public function loadTemplateRefusesSymbolicLinkToFileOutsideOfAllowedDirectories(): void
    {
        $directory = $this->createTemplateDirectory();
        file_put_contents($directory . '/outside/.env', 'secret-content');
        symlink($directory . '/outside/.env', $directory . '/allowed/link.xml');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->loadTemplate($directory . '/allowed/link.xml');
    }

    /**
     * @return DataTargetXMLStream|\PHPUnit\Framework\MockObject\MockObject
     */
    protected function createSubjectForRequest(bool $isCli)
    {
        $subject = $this->getMockBuilder(DataTargetXMLStream::class)
            ->setConstructorArgs([self::TARGET_CLASS, null, $this->persistenceManager])
            ->onlyMethods(['isCli'])
            ->getMock();
        $subject->method('isCli')->willReturn($isCli);

        return $subject;
    }

    protected function createTaskResult(string ...$buffers): TaskResult
    {
        $elements = [];
        foreach ($buffers as $buffer) {
            $elements[] = $this->createDataStreamWithSampleBuffer($buffer);
        }
        $taskResult = new TaskResult();
        $taskResult->setElements($elements);

        return $taskResult;
    }

    /**
     * @param DataTargetXMLStream $subject
     */
    protected function persistTaskResult($subject, TaskResult $taskResult, array $configuration): void
    {
        foreach ($taskResult as $streamObject) {
            $subject->persist($streamObject, $configuration);
        }
        $subject->persistAll($taskResult, $configuration);
    }

    /**
     * Returns the content of the temporary file of the result and deletes the file
     */
    protected function readTemporaryFileOfResult(TaskResult $taskResult): string
    {
        $fileInfo = $taskResult->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        $path = $fileInfo->getPathname();
        try {
            self::assertNotNull((new TemporaryFileDirectory())->resolveFile($path));
            return (string)file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    public function webRequestConfigurationDataProvider(): array
    {
        return [
            'no output option' => [[]],
            'output direct' => [['output' => 'direct']],
            'output file' => [['output' => 'file']],
        ];
    }

    /**
     * @test
     * @dataProvider webRequestConfigurationDataProvider
     */
    public function persistAllWritesTemporaryFileInWebRequest(array $configuration): void
    {
        $subject = $this->createSubjectForRequest(false);
        $taskResult = $this->createTaskResult('<a>b</a>', '<a><![CDATA[foo]]]]><![CDATA[><b>x</b>]]></a>');
        $this->expectOutputString('');

        $this->persistTaskResult($subject, $taskResult, $configuration);

        self::assertSame(
            '<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a><a><![CDATA[foo]]]]><![CDATA[><b>x</b>]]></a></rows>',
            $this->readTemporaryFileOfResult($taskResult)
        );
    }

    /**
     * @test
     */
    public function persistAllWritesDocumentToOutputOnCommandLine(): void
    {
        $subject = $this->createSubjectForRequest(true);
        $taskResult = $this->createTaskResult('<a>b</a>', '<a>c</a>');
        $this->expectOutputString('<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a><a>c</a></rows>');

        $this->persistTaskResult($subject, $taskResult, []);

        self::assertNull($taskResult->getInfo());
    }

    /**
     * @test
     */
    public function persistAllWritesFileWithOutputFileOnCommandLine(): void
    {
        $subject = $this->createSubjectForRequest(true);
        $taskResult = $this->createTaskResult('<a>b</a>');
        $this->expectOutputString('');

        $this->persistTaskResult($subject, $taskResult, ['output' => 'file']);

        self::assertSame(
            '<?xml version="1.0" encoding="UTF-8"?><rows><a>b</a></rows>',
            $this->readTemporaryFileOfResult($taskResult)
        );
    }
}
