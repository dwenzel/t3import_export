<?php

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
use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\Persistence\Factory\FileReferenceFactory;
use CPSIT\T3importExport\Tests\Unit\Traits\MockFileIndexRepositoryTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockFileReferenceFactoryTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockMessageContainerTrait;
use CPSIT\T3importExport\Tests\Unit\Traits\MockPersistenceManagerTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\Index\FileIndexRepository;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;

/**
 * Class GenerateFileReferenceTest
 */
class GenerateFileReferenceTest extends TestCase
{
    use \CPSIT\T3importExport\Tests\Unit\Traits\AssertPropertyTrait;
    use MockPersistenceManagerTrait,
        MockMessageContainerTrait,
        MockFileReferenceFactoryTrait,
        MockFileIndexRepositoryTrait;

    /**
     * @var GenerateFileReference|MockObject
     */
    protected $subject;


    /**
     * setup subject
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    protected function setUp(): void
    {
        $this->mockPersistenceManager()
            ->mockFileReferenceFactory()
            ->mockFileIndexRepository()
            ->mockMessageContainer();

        $this->subject = $this->getMockBuilder(GenerateFileReference::class)
            ->setConstructorArgs(
                [
                    $this->persistenceManager,
                    $this->fileReferenceFactory,
                    $this->fileIndexRepository,
                    $this->messageContainer
                ]
            )
            ->setMethods(['logError', 'logNotice'])->getMock();

    }

    /**
     * provides invalid configurations
     * @return array
     */
    public function invalidConfigurationDataProvider(): array
    {
        return [
            'sourceField missing' => [[]],
            'sourceField integer, not string' => [
                ['sourceField' => 4]
            ],
            'sourceField array instead of string' => [
                ['sourceField' => ['bar']]
            ],
            'targetField missing' => [
                ['sourceField' => 'foo']
            ],
            'targetField integer, not string' => [
                ['targetField' => 4]
            ],
            'targetField array instead of string' => [
                ['targetField' => ['bar']]
            ],
            'targetPage is string, can not be interpreted as integer' => [
                [
                    'targetField' => 'foo',
                    'sourceField' => 'bar',
                    'targetPage' => 'baz'
                ]
            ],
            'targetPage is array, not integer' => [
                [
                    'targetField' => 'foo',
                    'sourceField' => 'bar',
                    'targetPage' => ['baz']
                ]
            ]
        ];
    }

    /**
     * @param array $configuration
     * @dataProvider invalidConfigurationDataProvider
     */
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
            'targetField' => 'bar'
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
            'sourceField' => $sourceFieldName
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
            $sourceFieldName => $sourceFieldValue
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName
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
            ->setMethods(['getUid'])
            ->getMock();
        $mockOriginalFile->expects($this->once())->method('getUid')
            ->willReturn($fileId);
        $mockOriginalResource = $this->getMockBuilder(CoreFileReference::class)
            ->disableOriginalConstructor()
            ->setMethods(['getOriginalFile'])->getMock();
        $mockOriginalResource->expects($this->once())->method('getOriginalFile')
            ->willReturn($mockOriginalFile);
        $targetFieldValue = $this->getMockBuilder(FileReference::class)
            ->setMethods(['getOriginalResource'])->getMock();
        $targetFieldValue->expects($this->once())->method('getOriginalResource')
            ->willReturn($mockOriginalResource);

        $properties = [
            $targetFieldName => $targetFieldValue
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName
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
            ->setMethods(['getUid'])
            ->getMock();
        $mockOriginalFile->expects($this->once())->method('getUid')
            ->willReturn($existingFileId);
        $mockOriginalResource = $this->getMockBuilder(CoreFileReference::class)
            ->disableOriginalConstructor()
            ->setMethods(['getOriginalFile'])->getMock();
        $mockOriginalResource->expects($this->once())->method('getOriginalFile')
            ->willReturn($mockOriginalFile);
        $targetFieldValue = $this->getMockBuilder(FileReference::class)
            ->setMethods(['getOriginalResource'])->getMock();
        $targetFieldValue->expects($this->once())->method('getOriginalResource')
            ->willReturn($mockOriginalResource);

        $properties = [
            $targetFieldName => $targetFieldValue
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $sourceFieldValue
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName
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
            $targetFieldName => null
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $fileId
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName
        ];
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->with($fileId, $configuration, null)
            ->willReturn($mockFileReference);

        $this->subject->process($configuration, $object, $record);

        $this->assertPropertySame(
            $mockFileReference,
            $targetFieldName,
            $object
        );
    }

    public function testProcessReturnsFalseIfFileDoesNotExist(): void
    {
        $fileId = 3;
        $sourceFieldName = 'foo';
        $targetFieldName = 'bar';

        $properties = [
            $targetFieldName => null
        ];
        $object = (object)$properties;
        $record = [
            $sourceFieldName => $fileId
        ];
        $configuration = [
            'targetField' => $targetFieldName,
            'sourceField' => $sourceFieldName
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

    /**
     * @return array<string, array{mixed}>
     */
    public function invalidAllowedStoragesDataProvider(): array
    {
        return [
            'empty' => [''],
            'separators only' => [' , '],
            'not an integer' => ['1,foo'],
            'zero' => ['0'],
            'negative integer' => [-1],
            'float' => [1.5],
            'boolean' => [true],
            'empty array' => [[]],
            'array with zero' => [[1, 0]],
            'array with string' => [['foo']],
            'nested array' => [[[1]]],
        ];
    }

    /**
     * @test
     * @dataProvider invalidAllowedStoragesDataProvider
     */
    public function isConfigurationValidReturnsFalseForInvalidAllowedStorages(mixed $allowedStorages): void
    {
        $this->subject->expects($this->once())
            ->method('logError')
            ->with(1795400601);

        $this->assertFalse(
            $this->subject->isConfigurationValid(
                ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages]
            )
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public function validAllowedStoragesDataProvider(): array
    {
        return [
            'comma separated string' => ['1, 3'],
            'integer' => [2],
            'array' => [[1, '3']],
        ];
    }

    /**
     * @test
     * @dataProvider validAllowedStoragesDataProvider
     */
    public function isConfigurationValidReturnsTrueForValidAllowedStorages(mixed $allowedStorages): void
    {
        $this->assertTrue(
            $this->subject->isConfigurationValid(
                ['sourceField' => 'foo', 'targetField' => 'bar', 'allowedStorages' => $allowedStorages]
            )
        );
    }

    /**
     * @return array<string, array{array, int, bool}>
     */
    public function allowedStoragesDataProvider(): array
    {
        return [
            'no option, any storage' => [[], 7, true],
            'storage in list' => [['allowedStorages' => '1,7'], 7, true],
            'storage not in list' => [['allowedStorages' => '1,3'], 7, false],
            'single storage' => [['allowedStorages' => 1], 1, true],
            'array, storage in list' => [['allowedStorages' => [1, '7']], 7, true],
            'array, storage not in list' => [['allowedStorages' => ['1', 3]], 7, false],
        ];
    }

    /**
     * @test
     * @dataProvider allowedStoragesDataProvider
     */
    public function processReferencesOnlyFilesOfAllowedStorages(array $options, int $storage, bool $expected): void
    {
        $fileId = 3;
        $object = (object)['bar' => null];
        $record = ['foo' => $fileId];
        $configuration = array_merge(['targetField' => 'bar', 'sourceField' => 'foo'], $options);
        $this->fileIndexRepository->expects($this->once())
            ->method('findOneByUid')
            ->with($fileId)
            ->willReturn(['uid' => $fileId, 'storage' => $storage]);
        $mockFileReference = $this->getMockBuilder(FileReference::class)
            ->disableOriginalConstructor()->getMock();
        $this->fileReferenceFactory->expects($expected ? $this->once() : $this->never())
            ->method('createFileReferenceObject')
            ->willReturn($mockFileReference);
        $this->subject->expects($expected ? $this->never() : $this->once())
            ->method('logNotice')
            ->with(1795400602);

        $this->assertSame($expected, $this->subject->process($configuration, $object, $record));
        $this->assertSame($expected ? $mockFileReference : null, $object->bar);
    }

    /**
     * @test
     */
    public function processDoesNotCreateReferenceRecordForFileOfOtherStorage(): void
    {
        $record = ['foo' => 3];
        $convertedRecord = ['foo' => 3, '__identity' => 5];
        $configuration = ['targetField' => 'bar', 'sourceField' => 'foo', 'allowedStorages' => '1'];
        $this->fileIndexRepository->method('findOneByUid')
            ->willReturn(['uid' => 3, 'storage' => 2]);

        $this->assertFalse($this->subject->process($configuration, $convertedRecord, $record));
        $this->assertArrayNotHasKey('bar', $convertedRecord);
    }

    public function testGetNoticeCodesReturnsClassConstant(): void
    {
        $this->assertSame(
            GenerateFileReference::NOTICE_CODES,
            $this->subject->getNoticeCodes()
        );
    }

    /**
     * @return array<string, array{array, int|null}>
     */
    public function identityOfObjectDataProvider(): array
    {
        return [
            'default: uid from identity field' => [[], 12],
            'ignoreIdentity disabled' => [['ignoreIdentity' => '0'], 12],
            'ignoreIdentity enabled' => [['ignoreIdentity' => '1'], null],
        ];
    }

    /**
     * @test
     * @dataProvider identityOfObjectDataProvider
     */
    public function processTakesForeignUidOfObjectFromIdentityOnlyIfNotIgnored(array $options, ?int $expectedUid): void
    {
        $object = new class () {
            public $bar;
            public $__identity = 12;
        };
        $record = ['foo' => 3];
        $configuration = array_merge(['targetField' => 'bar', 'sourceField' => 'foo'], $options);
        $this->fileIndexRepository->method('findOneByUid')
            ->willReturn(['uid' => 3, 'storage' => 1]);
        $mockFileReference = $this->getMockBuilder(FileReference::class)
            ->disableOriginalConstructor()->getMock();
        $subject = $this->getMockBuilder(GenerateFileReference::class)
            ->setConstructorArgs(
                [
                    $this->persistenceManager,
                    $this->fileReferenceFactory,
                    $this->fileIndexRepository,
                    $this->messageContainer
                ]
            )
            ->setMethods(['logError', 'logNotice', 'fileReferenceExists'])->getMock();
        $subject->method('fileReferenceExists')->willReturn(false);
        $this->fileReferenceFactory->expects($this->once())
            ->method('createFileReferenceObject')
            ->with(3, $configuration, $expectedUid)
            ->willReturn($mockFileReference);

        $this->assertTrue($subject->process($configuration, $object, $record));
    }

    /**
     * @return array<string, array{array, array}>
     */
    public function arrayRecordWithoutForeignUidDataProvider(): array
    {
        return [
            'identity ignored' => [['ignoreIdentity' => 1], ['foo' => 3, '__identity' => 5]],
            'no identity' => [[], ['foo' => 3]],
        ];
    }

    /**
     * @test
     * @dataProvider arrayRecordWithoutForeignUidDataProvider
     */
    public function processCreatesNoReferenceRecordForArrayWithoutForeignUid(array $options, array $convertedRecord): void
    {
        $record = ['foo' => 3];
        $configuration = array_merge(['targetField' => 'bar', 'sourceField' => 'foo'], $options);
        $this->fileIndexRepository->method('findOneByUid')
            ->willReturn(['uid' => 3, 'storage' => 1]);

        $this->assertFalse($this->subject->process($configuration, $convertedRecord, $record));
        $this->assertArrayNotHasKey('bar', $convertedRecord);
    }
}
