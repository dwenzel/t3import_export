<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\DynamicEntity;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Repository\DynamicEntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\AndInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\ComparisonInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\NotInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\OrInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\Typo3QuerySettings;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

class DataSourceDynamicRepositoryTest extends TestCase
{
    private Typo3QuerySettings $querySettings;
    private QueryInterface&Stub $query;

    protected function setUp(): void
    {
        $context = new Context();
        $context->setAspect('language', new LanguageAspect(0, 0, LanguageAspect::OVERLAYS_MIXED, ['0']));
        $this->querySettings = new Typo3QuerySettings($context, $this->createStub(ConfigurationManagerInterface::class));
        $this->query = $this->createStub(QueryInterface::class);
        $this->query->method('getQuerySettings')->willReturn($this->querySettings);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    private function configLanguageIds(array $config): void
    {
        $subject = new DataSourceDynamicRepository();
        (new \ReflectionMethod($subject, 'configLanguageIds'))->invoke($subject, $this->query, $config);
    }

    #[Test]
    public function configLanguageIdsSetsConfiguredLanguageAndKeepsOverlaySettings(): void
    {
        $this->configLanguageIds(['languageId' => '2']);

        $languageAspect = $this->querySettings->getLanguageAspect();
        self::assertFalse($this->querySettings->getRespectSysLanguage());
        self::assertSame(2, $languageAspect->getId());
        self::assertSame(2, $languageAspect->getContentId());
        self::assertSame(LanguageAspect::OVERLAYS_MIXED, $languageAspect->getOverlayType());
        self::assertSame(['0'], $languageAspect->getFallbackChain());
    }

    #[Test]
    public function configLanguageIdsWithoutLanguageIdRespectsSysLanguage(): void
    {
        $this->configLanguageIds([]);

        self::assertTrue($this->querySettings->getRespectSysLanguage());
        self::assertSame(0, $this->querySettings->getLanguageAspect()->getId());
    }

    /**
     * Runs the query of the subject with the given configuration on a query mock
     */
    private function fetchResult(QueryInterface $query, array $config): void
    {
        $query->method('getQuerySettings')->willReturn($this->querySettings);
        $query->method('execute')->willReturn($this->createStub(QueryResultInterface::class));
        $repository = $this->createStub(Repository::class);
        $repository->method('createQuery')->willReturn($query);

        $subject = new DataSourceDynamicRepository();
        (new \ReflectionMethod($subject, 'fetchResultWithRepository'))->invoke($subject, $repository, $config);
    }

    #[Test]
    public function constraintsAreJoinedWithAndByDefault(): void
    {
        $title = $this->createStub(ComparisonInterface::class);
        $pid = $this->createStub(ComparisonInterface::class);
        $conjunction = $this->createStub(AndInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->method('equals')->willReturnMap([
            ['title', 'foo', true, $title],
            ['pid', '1', true, $pid],
        ]);
        $query->expects($this->once())->method('logicalAnd')
            ->with($title, $pid)
            ->willReturn($conjunction);
        $query->expects($this->once())->method('matching')->with($conjunction);

        $this->fetchResult($query, ['constraints' => ['equals' => ['title' => 'foo', 'pid' => '1']]]);
    }

    #[Test]
    public function constraintsAreJoinedWithOr(): void
    {
        $title = $this->createStub(ComparisonInterface::class);
        $pid = $this->createStub(ComparisonInterface::class);
        $disjunction = $this->createStub(OrInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->method('equals')->willReturnMap([
            ['title', 'foo', true, $title],
            ['pid', '1', true, $pid],
        ]);
        $query->expects($this->never())->method('logicalAnd');
        $query->expects($this->once())->method('logicalOr')
            ->with($title, $pid)
            ->willReturn($disjunction);
        $query->expects($this->once())->method('matching')->with($disjunction);

        $this->fetchResult($query, ['constraints' => ['or' => ['equals' => ['title' => 'foo', 'pid' => '1']]]]);
    }

    #[Test]
    public function singleConstraintIsUsedWithoutConjunction(): void
    {
        $title = $this->createStub(ComparisonInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->method('equals')->willReturn($title);
        $query->expects($this->never())->method('logicalAnd');
        $query->expects($this->once())->method('matching')->with($title);

        $this->fetchResult($query, ['constraints' => ['equals' => ['title' => 'foo']]]);
    }

    #[Test]
    public function queryWithoutConstraintsHasNoMatching(): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->never())->method('logicalAnd');
        $query->expects($this->never())->method('matching');

        $this->fetchResult($query, []);
    }

    #[Test]
    public function isConfigurationValidReturnsTrueForConfiguredClass(): void
    {
        self::assertTrue((new DataSourceDynamicRepository())->isConfigurationValid(['class' => DynamicEntity::class]));
    }

    #[Test]
    public function isConfigurationValidReturnsFalseWithoutClass(): void
    {
        $subject = new DataSourceDynamicRepository();

        self::assertFalse($subject->isConfigurationValid([]));
        self::assertFalse($subject->isConfigurationValid(['class' => '']));
    }

    #[Test]
    public function getRecordsQueriesRepositoryOfEntityClassAndReturnsRecordsAsArrays(): void
    {
        $entity = new class {
            /**
             * @return array<string, mixed>
             */
            public function _getCleanProperties(): array
            {
                return ['uid' => 7, 'title' => 'foo'];
            }
        };
        $query = $this->createStub(QueryInterface::class);
        $query->method('getQuerySettings')->willReturn($this->querySettings);
        $query->method('execute')->willReturn(['first' => $entity, 'second' => ['uid' => 8]]);
        $repository = $this->createMock(DynamicEntityRepository::class);
        $repository->expects($this->once())->method('createQuery')->willReturn($query);
        GeneralUtility::setSingletonInstance(DynamicEntityRepository::class, $repository);

        $records = (new DataSourceDynamicRepository())->getRecords(['class' => DynamicEntity::class]);

        self::assertSame(
            ['first' => ['uid' => 7, 'title' => 'foo'], 'second' => ['uid' => 8]],
            $records
        );
    }

    #[Test]
    public function configStoragePidsRespectsConfiguredStoragePages(): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('setQuerySettings')->with($this->querySettings);

        $this->fetchResult($query, ['storagePids' => '3, 5,,8']);

        self::assertTrue($this->querySettings->getRespectStoragePage());
        self::assertSame([3, 5, 8], $this->querySettings->getStoragePageIds());
    }

    #[Test]
    public function configStoragePidsWithoutStoragePidsIgnoresStoragePage(): void
    {
        $this->querySettings->setRespectStoragePage(true);
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->never())->method('setQuerySettings');

        $this->fetchResult($query, []);

        self::assertFalse($this->querySettings->getRespectStoragePage());
    }

    #[Test]
    public function limitAndOffsetAreSetOnQuery(): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('setLimit')->with(10);
        $query->expects($this->once())->method('setOffset')->with(20);

        $this->fetchResult($query, ['limit' => '10', 'offset' => '20']);
    }

    #[Test]
    public function limitAndOffsetAreNotSetWithoutConfiguration(): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->never())->method('setLimit');
        $query->expects($this->never())->method('setOffset');

        $this->fetchResult($query, []);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function comparisonOperatorsDataProvider(): array
    {
        return [
            'equals' => ['equals', 'equals'],
            'like' => ['like', 'like'],
            'contains' => ['contains', 'contains'],
            'greater than' => ['greaterThan', 'greaterThan'],
            'less than' => ['lessThan', 'lessThan'],
            'greater than or equals' => ['greaterThanOrEquals', 'greaterThanOrEqual'],
            'less than or equals' => ['lessThanOrEquals', 'lessThanOrEqual'],
        ];
    }

    #[Test]
    #[DataProvider('comparisonOperatorsDataProvider')]
    public function comparisonOperatorCreatesConstraint(string $operator, string $queryMethod): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method($queryMethod)
            ->with('title', 'foo')
            ->willReturn($comparison);
        $query->expects($this->never())->method('logicalNot');
        $query->expects($this->once())->method('matching')->with($comparison);

        $this->fetchResult($query, ['constraints' => [$operator => ['title' => 'foo']]]);
    }

    #[Test]
    #[DataProvider('comparisonOperatorsDataProvider')]
    public function comparisonOperatorWithinNotIsNegated(string $operator, string $queryMethod): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);
        $negation = $this->createStub(NotInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method($queryMethod)
            ->with('title', 'foo')
            ->willReturn($comparison);
        $query->expects($this->once())->method('logicalNot')
            ->with($comparison)
            ->willReturn($negation);
        $query->expects($this->once())->method('matching')->with($negation);

        $this->fetchResult($query, ['constraints' => ['not' => [$operator => ['title' => 'foo']]]]);
    }

    #[Test]
    public function operatorsAreCaseInsensitive(): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);
        $negation = $this->createStub(NotInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('greaterThanOrEqual')
            ->with('starttime', '5')
            ->willReturn($comparison);
        $query->expects($this->once())->method('logicalNot')
            ->with($comparison)
            ->willReturn($negation);
        $query->expects($this->once())->method('matching')->with($negation);

        $this->fetchResult($query, ['constraints' => ['NOT' => ['GreaterThanOrEquals' => ['starttime' => '5']]]]);
    }

    #[Test]
    public function nestedConjunctionsAreCombined(): void
    {
        $title = $this->createStub(ComparisonInterface::class);
        $pid = $this->createStub(ComparisonInterface::class);
        $hidden = $this->createStub(ComparisonInterface::class);
        $disjunction = $this->createStub(OrInterface::class);
        $conjunction = $this->createStub(AndInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->method('equals')->willReturnMap([
            ['title', 'foo', true, $title],
            ['pid', '1', true, $pid],
            ['hidden', '0', true, $hidden],
        ]);
        $query->expects($this->once())->method('logicalOr')
            ->with($title, $pid)
            ->willReturn($disjunction);
        $query->expects($this->once())->method('logicalAnd')
            ->with($disjunction, $hidden)
            ->willReturn($conjunction);
        $query->expects($this->once())->method('matching')->with($conjunction);

        $this->fetchResult(
            $query,
            [
                'constraints' => [
                    'and' => [
                        'or' => ['equals' => ['title' => 'foo', 'pid' => '1']],
                        'equals' => ['hidden' => '0'],
                    ],
                ],
            ]
        );
    }

    #[Test]
    public function emptyConjunctionsAddNoConstraint(): void
    {
        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->never())->method('logicalAnd');
        $query->expects($this->never())->method('logicalOr');
        $query->expects($this->never())->method('matching');

        $this->fetchResult($query, ['constraints' => ['and' => ['or' => [], 'not' => []]]]);
    }

    #[Test]
    public function temporalOperandIsReplacedByTimestamp(): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);
        $expected = (new \DateTime('today', new \DateTimeZone(date_default_timezone_get())))->getTimestamp();

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('lessThan')
            ->with(
                'endtime',
                // tolerance of one day, in case the test runs across midnight
                self::callback(static fn(mixed $operand): bool => is_int($operand) && abs($operand - $expected) <= 86400)
            )
            ->willReturn($comparison);
        $query->expects($this->once())->method('matching')->with($comparison);

        $this->fetchResult($query, ['constraints' => ['lessThan' => ['endtime' => 'Today']]]);
    }

    #[Test]
    public function inConstraintPassesIntegerList(): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('in')
            ->with('uid', [1, 2])
            ->willReturn($comparison);
        $query->expects($this->never())->method('logicalNot');
        $query->expects($this->once())->method('matching')->with($comparison);

        $this->fetchResult($query, ['constraints' => ['in' => ['uid' => '1,2']]]);
    }

    /**
     * @return array<string, array{mixed, list<int>}>
     */
    public static function inOperandDataProvider(): array
    {
        return [
            'comma-separated string' => ['1, 2', [1, 2]],
            'single integer' => [5, [5]],
            'list of integers' => [[1, 2], [1, 2]],
            'list of strings' => [['1', '2'], [1, 2]],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('inOperandDataProvider')]
    public function inConstraintAcceptsOperandTypes(mixed $operand, array $expected): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('in')
            ->with('uid', $expected)
            ->willReturn($comparison);
        $query->expects($this->once())->method('matching')->with($comparison);

        $this->fetchResult($query, ['constraints' => ['in' => ['uid' => $operand]]]);
    }

    #[Test]
    public function inConstraintWithinNotIsNegated(): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);
        $negation = $this->createStub(NotInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('in')
            ->with('uid', [1, 2])
            ->willReturn($comparison);
        $query->expects($this->once())->method('logicalNot')
            ->with($comparison)
            ->willReturn($negation);
        $query->expects($this->once())->method('matching')->with($negation);

        $this->fetchResult($query, ['constraints' => ['not' => ['in' => ['uid' => '1,2']]]]);
    }

    #[Test]
    public function integerOperandIsPassedUnchanged(): void
    {
        $comparison = $this->createStub(ComparisonInterface::class);

        $query = $this->createMock(QueryInterface::class);
        $query->expects($this->once())->method('equals')
            ->with('pid', 5)
            ->willReturn($comparison);
        $query->expects($this->once())->method('matching')->with($comparison);

        $this->fetchResult($query, ['constraints' => ['equals' => ['pid' => 5]]]);
    }
}
