<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Component\PostProcessor;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2017 Dirk Wenzel <wenzel@cps-it.de>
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

use CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference;
use CPSIT\ImportExportCore\LoggingInterface;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use CPSIT\T3importExport\Persistence\Factory\FileReferenceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\Index\FileIndexRepository;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

/**
 * Class GenerateFileReferenceTest
 */
class GenerateFileReferenceTest extends TestCase
{
    /**
     * @var GenerateFileReference|MockObject
     */
    protected $subject;

    /**
     * @var PersistenceManagerInterface&MockObject
     */
    protected $persistenceManager;

    /**
     * @var MessageContainer&MockObject
     */
    protected $messageContainer;

    /**
     * @var FileReferenceFactory&MockObject
     */
    protected $fileReferenceFactory;

    /**
     * @var FileIndexRepository&MockObject
     */
    protected $fileIndexRepository;

    /**
     * setup subject
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    protected function setUp(): void
    {
        // Create persistence manager mock directly
        $this->persistenceManager = $this->createMock(PersistenceManagerInterface::class);

        // Create file reference factory mock directly
        $this->fileReferenceFactory = $this->getMockBuilder(FileReferenceFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createFileReferenceObject'])
            ->getMock();

        // Create file index repository mock directly
        $this->fileIndexRepository = $this->getMockBuilder(FileIndexRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findOneByUid'])
            ->getMock();

        // Create message container mock directly
        $this->messageContainer = $this->createMock(MessageContainer::class);

        $this->subject = $this->getMockBuilder(GenerateFileReference::class)
            ->setConstructorArgs(
                [
                    $this->persistenceManager,
                    $this->fileReferenceFactory,
                    $this->fileIndexRepository,
                    $this->messageContainer,
                ]
            )
            ->onlyMethods(['logError', 'logNotice'])->getMock();
    }

    /**
     * Provides invalid configurations
     */
    public static function invalidConfigurationDataProvider(): array
    {
        return [
            'sourceField missing' => [[]],
            'sourceField integer, not string' => [
                ['sourceField' => 4],
            ],
            'sourceField array instead of string' => [
                ['sourceField' => ['bar']],
            ],
            'targetField missing' => [
                ['sourceField' => 'foo'],
            ],
            'targetField integer, not string' => [
                ['targetField' => 4],
            ],
            'targetField array instead of string' => [
                ['targetField' => ['bar']],
            ],
            'targetPage is string, can not be interpreted as integer' => [
                [
                    'targetField' => 'foo',
                    'sourceField' => 'bar',
                    'targetPage' => 'baz',
                ],
            ],
            'targetPage is array, not integer' => [
                [
                    'targetField' => 'foo',
                    'sourceField' => 'bar',
                    'targetPage' => ['baz'],
                ],
            ],
        ];
    }

    #[DataProvider('invalidConfigurationDataProvider')]
    public function testIsConfigurationValidReturnsFalseForInvalidConfiguration(array $configuration): void
    {
        $this->assertFalse(
            $this->subject->isConfigurationValid($configuration)
        );
    }

    public function testIsConfigurationValidReturnsTrueForValidConfiguration(): void
    {
        $configuration = [
            'sourceField' => 'foo',
            'targetField' => 'bar',
        ];

        $this->assertTrue(
            $this->subject->isConfigurationValid($configuration)
        );
    }

    public function testProcessReturnsFalseIfTargetFieldIsNotSettable(): void
    {
        $sourceFieldName = 'foo';
        $targetFieldName = 'bar';
        $properties = [];
        $object = (object)$properties;
        $record = [];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];

        $this->assertFalse(
            $this->subject->process($configuration, $object, $record)
        );
    }

    public function testProcessReturnsFalseIfContentOfSourceFieldCanNotBeInterpretedAsInteger(): void
    {
        $sourceFieldName = 'foo';
        $sourceFieldValue = 'can not interpreted as integer';
        $targetFieldName = 'bar';
        $properties = [
            $sourceFieldName => $sourceFieldValue,
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue,
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];

        $this->assertFalse(
            $this->subject->process($configuration, $object, $record)
        );
    }

    public function testProcessReturnsFalseIfContentOfTargetFieldIsAReferenceToAFileWithSameIdAsSourceField(): void
    {
        $fileId = 3;
        $sourceFieldName = 'foo';
        $sourceFieldValue = $fileId;
        $targetFieldName = 'bar';
        $mockOriginalFile = $this->getMockBuilder(File::class)->disableOriginalConstructor()
            ->onlyMethods(['getUid'])
            ->getMock();
        $mockOriginalFile->expects($this->once())->method('getUid')
            ->willReturn($fileId);
        $mockOriginalResource = $this->getMockBuilder(CoreFileReference::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOriginalFile'])->getMock();
        $mockOriginalResource->expects($this->once())->method('getOriginalFile')
            ->willReturn($mockOriginalFile);
        $targetFieldValue = $this->getMockBuilder(FileReference::class)
            ->onlyMethods(['getOriginalResource'])->getMock();
        $targetFieldValue->expects($this->once())->method('getOriginalResource')
            ->willReturn($mockOriginalResource);

        $properties = [
            $targetFieldName => $targetFieldValue,
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue,
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];

        $this->assertFalse(
            $this->subject->process($configuration, $object, $record)
        );
    }

    public function testProcessRemovesExistingReferenceIfFileIdIsNotTheSameAsTargetField(): void
    {
        $fileId = 3;
        $existingFileId = 5;
        $sourceFieldName = 'foo';
        $sourceFieldValue = $fileId;
        $targetFieldName = 'bar';
        $mockOriginalFile = $this->getMockBuilder(File::class)->disableOriginalConstructor()
            ->onlyMethods(['getUid'])
            ->getMock();
        $mockOriginalFile->expects($this->once())->method('getUid')
            ->willReturn($existingFileId);
        $mockOriginalResource = $this->getMockBuilder(CoreFileReference::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOriginalFile'])->getMock();
        $mockOriginalResource->expects($this->once())->method('getOriginalFile')
            ->willReturn($mockOriginalFile);
        $targetFieldValue = $this->getMockBuilder(FileReference::class)
            ->onlyMethods(['getOriginalResource'])->getMock();
        $targetFieldValue->expects($this->once())->method('getOriginalResource')
            ->willReturn($mockOriginalResource);

        $properties = [
            $targetFieldName => $targetFieldValue,
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue,
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];

        $this->subject->process($configuration, $object, $record);
    }

    public function testProcessCreatesFileReferenceAndAddsItToTargetField(): void
    {
        $fileId = 3;
        $sourceFieldName = 'foo';
        $targetFieldName = 'bar';
        $mockFileReference = $this->getMockBuilder(FileReference::class)
            ->disableOriginalConstructor()->getMock();

        $properties = [
            $targetFieldName => null,
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $fileId,
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->with($fileId, $configuration, null)
            ->willReturn($mockFileReference);

        $this->subject->process($configuration, $object, $record);

        // Replace deprecated assertAttributeSame with direct property access
        $this->assertSame(
            $mockFileReference,
            $object->$targetFieldName
        );
    }

    public function testProcessReturnsFalseIfFileDoesNotExist(): void
    {
        $fileId = 3;
        $sourceFieldName = 'foo';
        $targetFieldName = 'bar';

        $properties = [
            $targetFieldName => null,
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $fileId,
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName,
        ];
        $this->fileIndexRepository->expects($this->once())
            ->method('findOneByUid')
            ->willReturn(false);

        $this->fileReferenceFactory->expects($this->never())
            ->method('createFileReferenceObject');

        $this->assertFalse(
            $this->subject->process($configuration, $object, $record)
        );
    }

    public function testInstanceImplementsLoggingInterface(): void
    {
        $this->assertInstanceOf(
            LoggingInterface::class,
            $this->subject
        );
    }

    public function testGetErrorCodesReturnsClassConstant(): void
    {
        $this->assertSame(
            GenerateFileReference::ERROR_CODES,
            $this->subject->getErrorCodes()
        );
    }

    public static function allowedStoragesDataProvider(): \Generator
    {
        yield 'list' => ['1, 3'];
        yield 'array' => [[1, '3']];
        yield 'array with blanks' => [[' 1 ', ' 3']];
        yield 'single integer' => [3];
    }

    #[Test]
    #[DataProvider('allowedStoragesDataProvider')]
    public function processCreatesFileReferenceForFileInAllowedStorage(mixed $allowedStorages): void
    {
        $object = (object)['bar' => null];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages];
        $this->fileIndexRepository->method('findOneByUid')->with(7)->willReturn(['uid' => 7, 'storage' => 3]);
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->willReturn($this->createMock(FileReference::class));

        self::assertTrue($this->subject->process($configuration, $object, $record));
    }

    #[Test]
    public function processRefusesFileInOtherStorage(): void
    {
        $object = (object)['bar' => null];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => '1'];
        $this->fileIndexRepository->method('findOneByUid')->with(7)->willReturn(['uid' => 7, 'storage' => 2]);
        $this->fileReferenceFactory->expects($this->never())->method('createFileReferenceObject');
        $this->subject->expects($this->once())
            ->method('logNotice')
            ->with(GenerateFileReference::NOTICE_STORAGE_NOT_ALLOWED, ['7', '2']);

        self::assertFalse($this->subject->process($configuration, $object, $record));
        self::assertNull($object->bar);
    }

    #[Test]
    public function processRefusesArrayRecordWithFileInOtherStorage(): void
    {
        $convertedRecord = ['__identity' => 4];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => [1]];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 0]);

        self::assertFalse($this->subject->process($configuration, $convertedRecord, $record));
        self::assertArrayNotHasKey('bar', $convertedRecord);
    }

    #[Test]
    public function processAcceptsAnyStorageByDefault(): void
    {
        $object = (object)['bar' => null];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar'];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 2]);
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->willReturn($this->createMock(FileReference::class));

        self::assertTrue($this->subject->process($configuration, $object, $record));
    }

    public static function invalidAllowedStoragesDataProvider(): \Generator
    {
        yield 'empty string' => [''];
        yield 'empty array' => [[]];
        yield 'not numeric' => ['fileadmin'];
        yield 'negative' => ['-1'];
        yield 'zero' => ['0'];
        yield 'null' => [null];
        yield 'boolean' => [true];
        yield 'boolean in array' => [[true]];
        yield 'nested array' => [[[1]]];
    }

    #[Test]
    #[DataProvider('invalidAllowedStoragesDataProvider')]
    public function isConfigurationValidReturnsFalseForInvalidAllowedStorages(mixed $allowedStorages): void
    {
        $this->subject->expects($this->once())
            ->method('logError')
            ->with(GenerateFileReference::ERROR_INVALID_ALLOWED_STORAGES);

        self::assertFalse(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages])
        );
    }

    #[Test]
    public function isConfigurationValidAcceptsAllowedStorages(): void
    {
        self::assertTrue(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => '1,2'])
        );
    }

    #[Test]
    public function processUsesIdentityOfObjectByDefault(): void
    {
        $object = (object)['bar' => null, '__identity' => 4];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar'];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 1]);
        $this->subject = $this->getMockBuilder(GenerateFileReference::class)
            ->setConstructorArgs([$this->persistenceManager, $this->fileReferenceFactory, $this->fileIndexRepository])
            ->onlyMethods(['logError', 'logNotice', 'fileReferenceExists'])->getMock();
        $this->subject->method('fileReferenceExists')->willReturn(false);
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->with(7, $configuration, 4)
            ->willReturn($this->createMock(FileReference::class));

        self::assertTrue($this->subject->process($configuration, $object, $record));
    }

    #[Test]
    public function processIgnoresIdentityOfObjectIfIdentityIsIgnored(): void
    {
        $object = (object)['bar' => null, '__identity' => 4];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'ignoreIdentity' => true];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 1]);
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->with(7, $configuration, null)
            ->willReturn($this->createMock(FileReference::class));

        self::assertTrue($this->subject->process($configuration, $object, $record));
    }

    #[Test]
    public function processDoesNotCreateReferenceRecordForArrayIfIdentityIsIgnored(): void
    {
        $convertedRecord = ['__identity' => 4];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'ignoreIdentity' => true];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 1]);

        self::assertFalse($this->subject->process($configuration, $convertedRecord, $record));
        self::assertArrayNotHasKey('bar', $convertedRecord);
    }

    #[Test]
    public function isConfigurationValidReturnsFalseForInvalidIgnoreIdentity(): void
    {
        $this->subject->expects($this->once())
            ->method('logError')
            ->with(GenerateFileReference::ERROR_INVALID_IGNORE_IDENTITY);

        self::assertFalse(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'ignoreIdentity' => [1]])
        );
    }

    #[Test]
    public function processKeepsExistingReferenceOfObjectForFileInOtherStorage(): void
    {
        $existing = $this->createMock(FileReference::class);
        $object = (object)['bar' => $existing];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => '1'];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 2]);
        $this->persistenceManager->expects($this->never())->method('remove');

        self::assertFalse($this->subject->process($configuration, $object, $record));
        self::assertSame($existing, $object->bar);
    }

    #[Test]
    public function processRefusesFileIfAllowedStoragesIsNull(): void
    {
        $object = (object)['bar' => null];
        $record = ['foo' => 7];
        $configuration = ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => null];
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 7, 'storage' => 1]);
        $this->fileReferenceFactory->expects($this->never())->method('createFileReferenceObject');

        self::assertFalse($this->subject->process($configuration, $object, $record));
    }
}
