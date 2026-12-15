<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

/**
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\ChildOfRelatedDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\CycleDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\CyclePartnerDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\GroupDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\IndirectDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\MmDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\OwnedDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\PlainNested;
use CPSIT\T3importExport\Tests\Unit\Fixtures\PlainTarget;
use CPSIT\T3importExport\Tests\Unit\Fixtures\RelatedDomainObject;
use CPSIT\T3importExport\Tests\Unit\Fixtures\TransientDomainObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Domain\Model\BackendUser;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Domain\Model\FrontendUser;
use TYPO3\CMS\Extbase\Domain\Repository\BackendUserRepository;
use TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnexpectedTypeException;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class DomainObjectTableCheckTest extends TestCase
{
    private const TABLES = [
        RelatedDomainObject::class => 'tx_test_related',
        ChildOfRelatedDomainObject::class => 'tx_test_related',
        BackendUser::class => 'be_users',
        FrontendUser::class => 'fe_users',
    ];

    private DomainObjectTableCheck $subject;

    protected function setUp(): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap', 'getType'])
            ->getMock();
        $dataMapper->method('convertClassNameToTableName')->willReturnCallback(
            static fn (string $className): string => self::TABLES[$className] ?? 'tx_test_other'
        );
        // relations by class: property => [related class, child table, MM table]
        $relations = [
            RelatedDomainObject::class => [
                'items' => [RelatedDomainObject::class, 'tx_test_related', ''],
                'list' => [FrontendUser::class, 'fe_users', ''],
            ],
            OwnedDomainObject::class => [
                'owner' => [BackendUser::class, 'be_users', ''],
            ],
            IndirectDomainObject::class => [
                'owned' => [OwnedDomainObject::class, 'tx_test_owned', ''],
            ],
            MmDomainObject::class => [
                'groups' => [FrontendUser::class, 'fe_users', 'sys_registry'],
            ],
            GroupDomainObject::class => [
                'editor' => [BackendUser::class, '', ''],
            ],
            CycleDomainObject::class => [
                'partner' => [CyclePartnerDomainObject::class, 'tx_test_other', ''],
                'owner' => [BackendUser::class, 'be_users', ''],
            ],
            CyclePartnerDomainObject::class => [
                'partner' => [CycleDomainObject::class, 'tx_test_other', ''],
            ],
            // plain classes: no data map, only property types
            PlainTarget::class => [
                'nested' => [PlainNested::class, '', ''],
            ],
            PlainNested::class => [
                'user' => [BackendUser::class, '', ''],
            ],
        ];
        $dataMapper->method('getDataMap')->willReturnCallback(
            static function (string $className) use ($relations): DataMap {
                $dataMap = new DataMap($className, self::TABLES[$className] ?? 'tx_test_other');
                $dataMap->addColumnMap(new ColumnMap('title', 'title'));
                foreach ($relations[$className] ?? [] as $propertyName => [, $childTable, $mmTable]) {
                    $columnMap = new ColumnMap($propertyName, $propertyName);
                    $columnMap->setChildTableName($childTable);
                    $columnMap->setRelationTableName($mmTable);
                    $dataMap->addColumnMap($columnMap);
                }
                return $dataMap;
            }
        );
        // properties without column map: only the declared type
        $transientTypes = [
            TransientDomainObject::class => ['extra' => PlainNested::class],
        ];
        $dataMapper->method('getType')->willReturnCallback(
            static function (string $className, string $propertyName) use ($relations, $transientTypes): string {
                if (isset($relations[$className][$propertyName])) {
                    return $relations[$className][$propertyName][0];
                }
                if (isset($transientTypes[$className][$propertyName])) {
                    return $transientTypes[$className][$propertyName];
                }
                throw new UnexpectedTypeException('No type', 1);
            }
        );
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);
        $this->subject = new DomainObjectTableCheck();
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function expectTableDenied(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"be_users"');
    }

    /**
     * @test
     */
    public function assertClassAllowedRefusesClassInProtectedTable(): void
    {
        $this->expectTableDenied();
        $this->subject->assertClassAllowed(BackendUser::class);
    }

    /**
     * @test
     */
    public function assertClassAllowedAcceptsOtherAndUnknownClasses(): void
    {
        $this->subject->assertClassAllowed(FrontendUser::class);
        $this->subject->assertClassAllowed('');
        $this->subject->assertClassAllowed('Vendor\\Unknown\\Domain\\Model\\Foo');
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function objectGraphWithoutProtectedTableIsAccepted(): void
    {
        $object = new RelatedDomainObject();
        $other = new RelatedDomainObject();
        // cycle
        $object->setOwner($other);
        $other->setOwner($object);
        $object->getItems()->attach(new FrontendUser());
        $object->setList(['a' => [new FrontendUser(), 'text', 5]]);
        $object->setPrivateRelation(new \DateTime());

        $this->subject->assertObjectGraphAllowed($object);
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function mainObjectInProtectedTableIsRefused(): void
    {
        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed(new BackendUser());
    }

    /**
     * @test
     */
    public function relatedObjectInPropertyIsRefused(): void
    {
        $object = new RelatedDomainObject();
        $object->setOwner(new BackendUser());

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function relatedObjectOfRelatedObjectIsRefused(): void
    {
        $object = new RelatedDomainObject();
        $related = new RelatedDomainObject();
        $object->setOwner($related);
        $related->getItems()->attach(new BackendUser());

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function relatedObjectInObjectStorageIsRefused(): void
    {
        $object = new RelatedDomainObject();
        $object->getItems()->attach(new BackendUser());

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function relatedObjectInArrayIsRefused(): void
    {
        $object = new RelatedDomainObject();
        $object->setList(['foo' => ['bar' => new BackendUser()]]);

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function relatedObjectInPrivatePropertyOfParentClassIsRefused(): void
    {
        $object = new ChildOfRelatedDomainObject();
        $object->setPrivateRelation(new BackendUser());

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function lazyLoadingProxyAndLazyObjectStorageAreSkipped(): void
    {
        $object = new RelatedDomainObject();
        $proxy = (new \ReflectionClass(LazyLoadingProxy::class))->newInstanceWithoutConstructor();
        $object->setOwner($proxy);
        $lazyStorage = (new \ReflectionClass(LazyObjectStorage::class))->newInstanceWithoutConstructor();
        $object->setItems($lazyStorage);

        $this->subject->assertObjectGraphAllowed($object);
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function arraysAndObjectStoragesAsRootAreChecked(): void
    {
        $storage = new ObjectStorage();
        $storage->attach(new BackendUser());

        $this->expectTableDenied();
        $this->subject->assertObjectGraphAllowed([new FrontendUser(), $storage]);
    }

    public function protectedPropertyPathDataProvider(): array
    {
        return [
            'relation' => [OwnedDomainObject::class, 'owner'],
            'relation with property' => [OwnedDomainObject::class, 'owner.username'],
            'relation of relation' => [IndirectDomainObject::class, 'owned.owner.username'],
        ];
    }

    /**
     * @test
     * @dataProvider protectedPropertyPathDataProvider
     */
    public function propertyPathThroughProtectedTableIsRefused(string $className, string $propertyPath): void
    {
        $this->expectTableDenied();
        $this->subject->assertPropertyPathAllowed($className, $propertyPath);
    }

    public function allowedPropertyPathDataProvider(): array
    {
        return [
            'column' => ['title'],
            'unknown property' => ['foo.bar'],
            'relation to other table' => ['list.username'],
            'relation of relation to other table' => ['items.list.name'],
        ];
    }

    /**
     * @test
     * @dataProvider allowedPropertyPathDataProvider
     */
    public function otherPropertyPathsAreAccepted(string $propertyPath): void
    {
        $this->subject->assertPropertyPathAllowed(RelatedDomainObject::class, $propertyPath);
        $this->expectNotToPerformAssertions();
    }

    public function classWithRelationToProtectedTableDataProvider(): array
    {
        return [
            'lazy relation' => [OwnedDomainObject::class, 'be_users'],
            'relation of related class' => [IndirectDomainObject::class, 'be_users'],
            'MM table' => [MmDomainObject::class, 'sys_registry'],
        ];
    }

    /**
     * Relations which are not loaded yet (lazy) can be loaded later, e.g. by
     * TypoScript or expressions
     *
     * @test
     * @dataProvider classWithRelationToProtectedTableDataProvider
     */
    public function classWithRelationToProtectedTableIsRefused(string $className, string $table): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('relates to the protected table "' . $table . '"');

        $this->subject->assertClassAllowed($className);
    }

    /**
     * @test
     */
    public function objectWithUnloadedLazyRelationToProtectedTableIsRefused(): void
    {
        $object = new OwnedDomainObject();
        $proxy = (new \ReflectionClass(LazyLoadingProxy::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($object, 'owner'))->setValue($object, $proxy);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertObjectGraphAllowed($object);
    }

    /**
     * @test
     */
    public function classNamesAreResolvedBeforeTheTableIsChecked(): void
    {
        $this->expectTableDenied();
        $this->subject->assertClassAllowed(strtolower(BackendUser::class));
    }

    /**
     * @test
     */
    public function classWhichCannotBeResolvedIsRefusedIfItMustExist(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_RESOLVED);

        $this->subject->assertClassAllowed('TYPO3\\CMS\\Extbase\\Domain\\Repository\\BackendUser', true);
    }

    /**
     * @test
     */
    public function repositoryOfProtectedModelIsRefused(): void
    {
        $this->expectTableDenied();
        $this->subject->assertRepositoryAllowed(BackendUserRepository::class);
    }

    public function entityRepositoryDataProvider(): array
    {
        return [
            'model' => [BackendUser::class, TableAccessCheck::ERROR_TABLE_DENIED],
            'model lower case' => ['TYPO3\\CMS\\Extbase\\Domain\\Model\\backenduser', TableAccessCheck::ERROR_TABLE_DENIED],
            'repository name without suffix' => [
                'TYPO3\\CMS\\Extbase\\Domain\\Repository\\BackendUser',
                TableAccessCheck::ERROR_CLASS_NOT_RESOLVED,
            ],
            'empty' => ['', TableAccessCheck::ERROR_CLASS_NOT_RESOLVED],
        ];
    }

    /**
     * @test
     * @dataProvider entityRepositoryDataProvider
     */
    public function entityRepositoryOfProtectedOrUnknownClassIsRefused(string $className, int $code): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode($code);

        $this->subject->assertEntityRepositoryAllowed($className);
    }

    /**
     * @test
     */
    public function entityRepositoryOfOtherClassIsAccepted(): void
    {
        $this->subject->assertEntityRepositoryAllowed(FrontendUser::class);
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function propertyPathOfProtectedClassIsRefused(): void
    {
        $this->expectTableDenied();
        $this->subject->assertPropertyPathAllowed(BackendUser::class, 'username');
    }

    /**
     * @test
     */
    public function groupRelationWithoutChildTableIsRefusedByTheTableOfTheRelatedClass(): void
    {
        $this->expectTableDenied();
        $this->expectExceptionMessage('property "editor"');

        $this->subject->assertClassAllowed(GroupDomainObject::class);
    }

    /**
     * @test
     */
    public function classInCycleIsNotMarkedAsCheckedIfTheWalkFailed(): void
    {
        try {
            $this->subject->assertClassAllowed(CycleDomainObject::class);
            self::fail('The class with a relation to a protected table was accepted.');
        } catch (InvalidConfigurationException $exception) {
            self::assertSame(TableAccessCheck::ERROR_TABLE_DENIED, $exception->getCode());
        }

        $this->expectTableDenied();
        $this->subject->assertClassAllowed(CyclePartnerDomainObject::class);
    }

    /**
     * @test
     */
    public function plainClassWithNestedPropertyOfProtectedClassIsRefused(): void
    {
        $this->expectTableDenied();
        $this->expectExceptionMessage('property "user"');

        $this->subject->assertClassAllowed(PlainTarget::class);
    }

    /**
     * Plain objects are not walked at runtime (they can lead to services);
     * their classes are covered by the declared property types.
     *
     * @test
     */
    public function plainObjectsAreNotWalkedAtRuntime(): void
    {
        $nested = new PlainNested();
        $nested->user = new BackendUser();
        $target = new PlainTarget();
        $target->nested = $nested;

        $this->subject->assertObjectGraphAllowed([$target]);
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function fileReferenceWithOriginalResourceIsAcceptedWithoutEnteringCoreResourceObjects(): void
    {
        $storage = $this->getMockBuilder(ResourceStorage::class)
            ->disableOriginalConstructor()
            ->getMock();
        $storage->expects($this->never())->method(self::anything());
        $originalResource = $this->getMockBuilder(CoreFileReference::class)
            ->disableOriginalConstructor()
            ->getMock();
        $file = $this->getMockBuilder(File::class)->disableOriginalConstructor()->getMock();
        $file->method('getStorage')->willReturn($storage);
        $file->method('getUid')->willReturn(1);
        $originalResource->method('getOriginalFile')->willReturn($file);
        $fileReference = new FileReference();
        $fileReference->setOriginalResource($originalResource);
        $originalResource->expects($this->never())->method(self::logicalNot(self::equalTo('getOriginalFile')));
        $file->expects($this->never())->method(self::logicalNot(self::logicalOr(self::equalTo('getStorage'), self::equalTo('getUid'))));
        $owner = new RelatedDomainObject();
        $items = new ObjectStorage();
        $items->attach($fileReference);
        $owner->setItems($items);

        $start = microtime(true);
        $this->subject->assertObjectGraphAllowed($owner);
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    /**
     * @test
     */
    public function arraysNestedTooDeeplyAreRefused(): void
    {
        $value = [];
        for ($level = 0; $level < 70; $level++) {
            $value = [$value];
        }

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->subject->assertObjectGraphAllowed($value);
    }

    /**
     * @test
     */
    public function errorsOfTheTypeResolutionAreTreatedAsUnknownType(): void
    {
        $dataMapper = $this->getMockBuilder(DataMapper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertClassNameToTableName', 'getDataMap', 'getType'])
            ->getMock();
        $dataMapper->method('convertClassNameToTableName')->willReturn('tx_test_other');
        $dataMapper->method('getType')->willThrowException(new \RuntimeException('unusual annotation', 1));
        GeneralUtility::purgeInstances();
        GeneralUtility::addInstance(DataMapper::class, $dataMapper);

        (new DomainObjectTableCheck())->assertClassAllowed(PlainTarget::class);
        $this->expectNotToPerformAssertions();
    }

    /**
     * @test
     */
    public function propertyWithoutColumnMapIsFollowedByItsDeclaredType(): void
    {
        $this->expectTableDenied();
        $this->expectExceptionMessage('property "user"');

        $this->subject->assertClassAllowed(TransientDomainObject::class);
    }
}
