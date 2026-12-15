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
            ->onlyMethods(['logError', 'logNotice', 'logMessage'])->getMock();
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

    /**
     * Provides invalid values of allowedStorages
     */
    public static function invalidAllowedStoragesDataProvider(): array
    {
        return [
            'empty list' => [[]],
            'empty string' => [''],
            'not a number' => [['foo']],
            'negative number' => [[-1]],
            'zero' => [[0]],
            'string with not a number' => ['1,foo'],
            'null' => [null],
            'boolean' => [true],
        ];
    }

    #[DataProvider('invalidAllowedStoragesDataProvider')]
    public function testIsConfigurationValidReturnsFalseForInvalidAllowedStorages(mixed $allowedStorages): void
    {
        $this->subject->expects($this->once())->method('logError')->with(1_797_200_501);

        $this->assertFalse(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages])
        );
    }

    public function testIsConfigurationValidReturnsTrueForAllowedStorages(): void
    {
        foreach ([[1], ['1', 2], '1, 2', 3] as $allowedStorages) {
            $this->assertTrue(
                $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages])
            );
        }
    }

    public function testIsConfigurationValidReturnsFalseIfIgnoreIdentityIsNotScalar(): void
    {
        $this->subject->expects($this->once())->method('logError')->with(1_797_200_503);

        $this->assertFalse(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'ignoreIdentity' => ['1']])
        );
        $this->assertTrue(
            $this->subject->isConfigurationValid(['sourceField' => 'foo', 'targetField' => 'bar', 'ignoreIdentity' => true])
        );
    }

    public function testProcessDoesNotTakeTheUidFromTheRecordWithIgnoreIdentity(): void
    {
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 3, 'storage' => 1]);
        $fileReference = $this->getMockBuilder(FileReference::class)->disableOriginalConstructor()->getMock();
        $object = (object)['bar' => null, '__identity' => 12];
        $record = ['foo' => 3];
        $configuration = ['targetField' => 'bar', 'sourceField' => 'foo', 'ignoreIdentity' => true];
        $this->fileReferenceFactory->expects($this->once())->method('createFileReferenceObject')
            ->with(3, $configuration, null)
            ->willReturn($fileReference);

        $this->assertTrue($this->subject->process($configuration, $object, $record));
    }

    public function testProcessReturnsFalseForFileOfAStorageThatIsNotAllowed(): void
    {
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 3, 'storage' => 2]);
        $object = (object)['bar' => null];
        $record = ['foo' => 3];
        $configuration = ['targetField' => 'bar', 'sourceField' => 'foo', 'allowedStorages' => [1]];
        $this->fileReferenceFactory->expects($this->never())->method('createFileReferenceObject');
        $this->subject->expects($this->once())->method('logMessage')
            ->with('File in storage not allowed', self::stringContains('file 3: its storage 2'), self::anything(), 1_797_200_502);

        $this->assertFalse($this->subject->process($configuration, $object, $record));
        $this->assertNull($object->bar);
    }

    public function testProcessCreatesFileReferenceForFileOfAnAllowedStorage(): void
    {
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => 3, 'storage' => 2]);
        $fileReference = $this->getMockBuilder(FileReference::class)->disableOriginalConstructor()->getMock();
        $object = (object)['bar' => null];
        $record = ['foo' => 3];
        $configuration = ['targetField' => 'bar', 'sourceField' => 'foo', 'allowedStorages' => '1,2'];
        $this->fileReferenceFactory->expects($this->once())->method('createFileReferenceObject')->willReturn($fileReference);
        $this->subject->expects($this->never())->method('logMessage');

        $this->assertTrue($this->subject->process($configuration, $object, $record));
        $this->assertSame($fileReference, $object->bar);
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
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => $fileId]);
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
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => $fileId]);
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
        $this->fileIndexRepository->method('findOneByUid')->willReturn(['uid' => $fileId]);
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
}
