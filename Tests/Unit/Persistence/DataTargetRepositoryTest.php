<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\DomainObject\AbstractDomainObject;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Core\Cache\Frontend\NullFrontend;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\Generic\QuerySettingsInterface;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\CMS\Extbase\Persistence\RepositoryInterface;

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
class MockRepositoryObjectRepository extends Repository
{
    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function add($object)
    {
    }

    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function remove($object)
    {
    }

    /**
     * @param object $modifiedObject
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function update($modifiedObject)
    {
    }

    #[\Override]
    public function findAll()
    {
        return [];
    }

    /**
     * @return int|void
     */
    #[\Override]
    public function countAll()
    {
    }

    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function removeAll()
    {
    }

    /**
     * @param int $uid
     * @return object|void|null
     */
    #[\Override]
    public function findByUid($uid)
    {
    }

    /**
     * @param mixed $identifier
     * @return object|void|null
     */
    #[\Override]
    public function findByIdentifier($identifier)
    {
    }

    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function setDefaultOrderings(array $defaultOrderings)
    {
    }

    /**
     * @noinspection ReturnTypeCanBeDeclaredInspection
     */
    #[\Override]
    public function setDefaultQuerySettings(QuerySettingsInterface $defaultQuerySettings)
    {
    }

    /**
     * @return QueryInterface|void
     */
    #[\Override]
    public function createQuery()
    {
    }
}

/**
 * Class DataTargetRepositoryTest
 *
 * @coversDefaultClass \CPSIT\T3importExport\Persistence\DataTargetRepository
 */
class DataTargetRepositoryTest extends TestCase
{
    protected const TARGET_CLASS = 'oof';

    protected DataTargetRepository $subject;

    /**
     * @var RepositoryInterface|MockObject
     */
    protected RepositoryInterface|MockObject $objectRepository;

    /**
     * @var PersistenceManagerInterface|MockObject
     */
    protected PersistenceManagerInterface|MockObject $persistenceManager;

    /**
     * Creates a mock persistence manager
     */
    protected function mockPersistenceManager(): void
    {
        $this->persistenceManager = $this->getMockBuilder(PersistenceManagerInterface::class)
            ->getMock();
    }

    /**
     * Set up
     */
    protected function setUp(): void
    {
        $this->objectRepository = $this->getMockBuilder(MockRepositoryObjectRepository::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->mockPersistenceManager();
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap($className, 'tx_foo_domain_model_bar'));
        GeneralUtility::setSingletonInstance(DataMapFactory::class, $dataMapFactory);
        GeneralUtility::setSingletonInstance(ReflectionService::class, new ReflectionService(new NullFrontend('extbase'), 'test'));
        $this->subject = new DataTargetRepository(
            $this->objectRepository,
            $this->persistenceManager
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function testGetRepositoryThrowsExceptionForUnknownClass(): void
    {
        $this->expectException(MissingClassException::class);
        $this->expectExceptionCode(DataTargetRepository::MISSING_CLASS_EXCEPTION_CODE);
        $this->subject = new DataTargetRepository(null, $this->persistenceManager);
        $this->subject->getRepository();
    }

    #[Test]
    public function testGetRepositoryReturnsRepositoryIfSet(): void
    {
        $this->assertSame(
            $this->objectRepository,
            $this->subject->getRepository()
        );
    }

    #[Test]
    public function testPersistAddsObject(): void
    {
        $mockObject = $this->createMock(DomainObjectInterface::class);
        $this->persistenceManager->expects($this->once())
            ->method('isNewObject')
            ->with(...[$mockObject])
            ->willReturn(true);
        $this->objectRepository->expects($this->once())
            ->method('add')
            ->with(...[$mockObject]);

        $this->subject->persist($mockObject, []);
    }

    #[Test]
    public function testPersistUpdatesObject(): void
    {
        $mockObject = $this->createMock(AbstractDomainObject::class);

        $this->objectRepository->expects($this->once())
            ->method('update')
            ->with(...[$mockObject]);

        $this->subject->persist($mockObject);
    }

    #[Test]
    public function isConfigurationValidReturnsFalseForMissingTargetClass(): void
    {
        $invalidConfiguration = [];

        $this->assertFalse(
            $this->subject->isConfigurationValid($invalidConfiguration)
        );
    }

    #[Test]
    public function testPersistAllPersistsThroughPersistenceManager(): void
    {
        $this->persistenceManager->expects($this->once())
            ->method('persistAll');

        $this->subject->persistAll();
    }
}
