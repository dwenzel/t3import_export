<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\Article;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Dto\ImportBundle;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Dto\ImportEntry;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\Order;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedRecord;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\Team;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Repository\ProtectedRecordRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference as CoreFileReference;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

class DomainObjectTableCheckTest extends TestCase
{
    private DomainObjectTableCheck $subject;
    private bool $relationToProtectedTable = false;

    protected function setUp(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(
            function (string $className): DataMap {
                if ($className === ProtectedRecord::class) {
                    return new DataMap($className, 'be_users');
                }
                $dataMap = new DataMap($className, 'tx_test_article');
                if ($this->relationToProtectedTable) {
                    // lazy relation (ObjectStorage) to a model mapped to be_users
                    $editors = new ColumnMap('editors');
                    $editors->setChildTableName('be_users');
                    $dataMap->addColumnMap('editors', $editors);
                }
                $parent = new ColumnMap('parent');
                $parent->setChildTableName('tx_test_article');
                $dataMap->addColumnMap('parent', $parent);

                return $dataMap;
            }
        );
        $this->subject = new DomainObjectTableCheck(
            $dataMapFactory,
            new ReflectionService(new NullFrontend('extbase'), 'test'),
            new TableAccessCheck()
        );
    }

    private function expectProtectedTable(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);
        $this->expectExceptionMessage('"be_users" is protected');
    }

    #[Test]
    public function assertClassAllowedRefusesClassOfProtectedTable(): void
    {
        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(ProtectedRecord::class);
    }

    #[Test]
    public function assertClassAllowedAcceptsOtherClasses(): void
    {
        $this->subject->assertClassAllowed(Article::class);
        // the name as declared is used
        $this->subject->assertClassAllowed(strtolower(Article::class));

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertClassAllowedRefusesProtectedClassWithOtherCase(): void
    {
        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(strtoupper(ProtectedRecord::class));
    }

    #[Test]
    public function assertClassAllowedRefusesUnknownClass(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(DomainObjectTableCheck::ERROR_CLASS_NOT_RESOLVED);

        $this->subject->assertClassAllowed('Vendor\\Unknown\\Model');
    }

    #[Test]
    public function assertRepositoryAllowedRefusesRepositoryOfProtectedModel(): void
    {
        $this->expectProtectedTable();

        $this->subject->assertRepositoryAllowed(ProtectedRecordRepository::class);
    }

    #[Test]
    public function assertDynamicRepositorySourceAllowedRefusesClassNameWhichOnlyLeadsToARepository(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(DomainObjectTableCheck::ERROR_CLASS_NOT_RESOLVED);

        // with the suffix Repository, this is the name of an existing repository
        $this->subject->assertDynamicRepositorySourceAllowed('CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Repository\\ProtectedRecord');
    }

    #[Test]
    public function assertDynamicRepositorySourceAllowedAcceptsAllowedModel(): void
    {
        $this->subject->assertDynamicRepositorySourceAllowed(Article::class);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertObjectAllowedAcceptsGraphWithoutProtectedTable(): void
    {
        $article = new Article();
        $parent = new Article();
        // cycle
        $parent->setParent($article);
        $article->setParent($parent);
        $article->setItems([new Article(), 'foo', 42, null]);

        $this->subject->assertObjectAllowed($article);
        $this->subject->assertObjectAllowed(null);
        $this->subject->assertObjectAllowed(new \stdClass());

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertObjectAllowedRefusesObjectOfProtectedTable(): void
    {
        $this->expectProtectedTable();

        $this->subject->assertObjectAllowed(new ProtectedRecord());
    }

    #[Test]
    public function assertObjectAllowedRefusesRelatedObjectOfProtectedTable(): void
    {
        $article = new Article();
        $article->setOwner(new ProtectedRecord());

        $this->expectProtectedTable();

        $this->subject->assertObjectAllowed($article);
    }

    #[Test]
    public function assertObjectAllowedRefusesObjectOfProtectedTableInObjectStorage(): void
    {
        $editors = new ObjectStorage();
        $editors->attach(new ProtectedRecord());
        $article = new Article();
        $article->setEditors($editors);

        $this->expectProtectedTable();

        $this->subject->assertObjectAllowed($article);
    }

    #[Test]
    public function assertObjectAllowedRefusesObjectOfProtectedTableInNestedArrayOfRelatedObject(): void
    {
        $parent = new Article();
        $parent->setItems(['foo' => ['bar' => new ProtectedRecord()]]);
        $article = new Article();
        $article->setParent($parent);

        $this->expectProtectedTable();

        $this->subject->assertObjectAllowed([$article]);
    }

    #[Test]
    public function assertObjectAllowedSkipsObjectsWhichAreNotLoaded(): void
    {
        $lazyObjectStorage = $this->createMock(LazyObjectStorage::class);
        $lazyObjectStorage->method('isInitialized')->willReturn(false);
        $lazyObjectStorage->expects(self::never())->method('toArray');
        $article = new Article();
        $article->setEditors($lazyObjectStorage);
        $article->setOwner($this->createStub(LazyLoadingProxy::class));

        $this->subject->assertObjectAllowed($article);
    }

    #[Test]
    public function assertPropertyPathAllowedRefusesRelationToProtectedTable(): void
    {
        $this->relationToProtectedTable = true;
        $this->expectProtectedTable();

        $this->subject->assertPropertyPathAllowed(Article::class, 'editors.title');
    }

    #[Test]
    public function assertPropertyPathAllowedRefusesRelationToProtectedTableOnLongerPath(): void
    {
        $this->relationToProtectedTable = true;
        $this->expectProtectedTable();

        $this->subject->assertPropertyPathAllowed(Article::class, 'parent.parent.editors');
    }

    #[Test]
    public function assertPropertyPathAllowedAcceptsOtherPaths(): void
    {
        $this->subject->assertPropertyPathAllowed(Article::class, 'parent.parent.items');
        $this->subject->assertPropertyPathAllowed(Article::class, 'unknown.foo');

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertClassAllowedRefusesClassWithRelationToProtectedTable(): void
    {
        $this->relationToProtectedTable = true;

        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(Article::class);
    }

    #[Test]
    public function assertClassAllowedRefusesClassWithMmRelationToProtectedTable(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(static function (string $className): DataMap {
            $dataMap = new DataMap($className, 'tx_test_article');
            $parent = new ColumnMap('parent');
            $parent->setChildTableName('tx_test_article');
            $parent->setRelationTableName('sys_registry');
            $dataMap->addColumnMap('parent', $parent);

            return $dataMap;
        });
        $subject = new DomainObjectTableCheck($dataMapFactory, new ReflectionService(new NullFrontend('extbase'), 'test'));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"sys_registry" is protected');

        $subject->assertClassAllowed(Article::class);
    }

    #[Test]
    public function assertObjectAllowedRefusesObjectWithLazyRelationToProtectedTable(): void
    {
        $this->relationToProtectedTable = true;
        $lazyObjectStorage = $this->createMock(LazyObjectStorage::class);
        $lazyObjectStorage->method('isInitialized')->willReturn(false);
        $lazyObjectStorage->expects(self::never())->method('toArray');
        $article = new Article();
        $article->setEditors($lazyObjectStorage);

        $this->expectProtectedTable();

        $this->subject->assertObjectAllowed($article);
    }

    #[Test]
    public function assertClassAllowedRefusesClassWithRelationToProtectedTableAgain(): void
    {
        $this->relationToProtectedTable = true;
        try {
            $this->subject->assertClassAllowed(Article::class);
            self::fail('The class is not refused.');
        } catch (InvalidConfigurationException) {
        }

        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(Article::class);
    }

    #[Test]
    public function assertClassAllowedRefusesGroupRelationWithoutChildTable(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')->willReturnCallback(static function (string $className): DataMap {
            if ($className === ProtectedRecord::class) {
                return new DataMap($className, 'be_users');
            }
            $dataMap = new DataMap($className, 'tx_test_article');
            // group relation: no foreign_table, so no child table name
            $dataMap->addColumnMap('members', new ColumnMap('members'));

            return $dataMap;
        });
        $subject = new DomainObjectTableCheck($dataMapFactory, new ReflectionService(new NullFrontend('extbase'), 'test'));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"be_users" is protected');

        $subject->assertClassAllowed(Team::class);
    }

    #[Test]
    public function assertClassAllowedRefusesPlainClassWithNestedPropertyOfProtectedModel(): void
    {
        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(ImportBundle::class);
    }

    #[Test]
    public function assertObjectAllowedDoesNotWalkPlainObjects(): void
    {
        $bundle = new ImportBundle();
        $bundle->entry = new ImportEntry([new ProtectedRecord()]);

        $this->subject->assertObjectAllowed(new \ArrayObject([$bundle]));

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertObjectAllowedDoesNotEnterResourceObjectsOfFileReference(): void
    {
        $originalResource = $this->createStub(CoreFileReference::class);
        $originalResource->method('getOriginalFile')->willReturn($this->createStub(File::class));
        $fileReference = new FileReference();
        $fileReference->setOriginalResource($originalResource);
        $article = new Article();
        $article->setItems([$fileReference]);

        $start = microtime(true);
        $this->subject->assertObjectAllowed($article);

        self::assertLessThan(5.0, microtime(true) - $start);
    }

    #[Test]
    public function assertObjectAllowedRefusesArrayWhichRefersToItself(): void
    {
        $items = ['a'];
        $items[] = &$items;

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_DENIED);

        $this->subject->assertObjectAllowed($items);
    }

    #[Test]
    public function assertObjectAllowedAcceptsPlainObjectsWithCycle(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();
        $first->next = $second;
        $second->next = $first;
        $second->article = new Article();

        $this->subject->assertObjectAllowed($first);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function assertClassAllowedRefusesTransientPropertyOfPlainClassWithProtectedModel(): void
    {
        // Order has no column map for bundle; bundle.entry.record is a ProtectedRecord
        $this->expectProtectedTable();

        $this->subject->assertClassAllowed(Order::class);
    }
}
