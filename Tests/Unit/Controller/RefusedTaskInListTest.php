<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Controller;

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

use CPSIT\T3importExport\Controller\ImportController;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\TransferSet;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Messaging\AbstractMessage;
use TYPO3\CMS\Extbase\Mvc\View\ViewInterface;

/**
 * The list of the backend module shows the other tasks and sets if a task
 * is refused because its configuration uses a protected table.
 */
class RefusedTaskInListTest extends TestCase
{
    /**
     * @var ImportController|MockObject
     */
    private $subject;

    /**
     * @var ViewInterface|MockObject
     */
    private $view;

    protected function setUp(): void
    {
        $this->subject = $this->getMockBuilder(ImportController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['addFlashMessage'])
            ->getMock();
        $this->view = $this->getMockBuilder(ViewInterface::class)->getMock();
        $this->setProperty('view', $this->view);
        $this->setProperty('settings', [
            'import' => [
                'tasks' => ['refused' => ['a'], 'allowed' => ['b']],
                'sets' => ['refusedSet' => ['tasks' => 'refused'], 'allowedSet' => ['tasks' => 'allowed']],
            ],
        ]);
    }

    private function setProperty(string $name, $value): void
    {
        $property = new \ReflectionProperty($this->subject, $name);
        $property->setAccessible(true);
        $property->setValue($this->subject, $value);
    }

    /**
     * @test
     */
    public function indexActionSkipsRefusedTasksAndSetsWithErrorMessage(): void
    {
        $refused = new InvalidConfigurationException(
            'The task "refused" was refused: its configuration uses the protected table "be_users".',
            TableAccessCheck::ERROR_CONFIGURATION_DENIED
        );
        $task = new TransferTask();
        $set = new TransferSet();
        $taskFactory = $this->getMockBuilder(TransferTaskFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $taskFactory->method('get')->willReturnCallback(
            static function (array $settings, $identifier) use ($refused, $task) {
                if ($identifier === 'refused') {
                    throw $refused;
                }
                return $task;
            }
        );
        $setFactory = $this->getMockBuilder(TransferSetFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $setFactory->method('get')->willReturnCallback(
            static function (array $settings, $identifier) use ($refused, $set) {
                if ($identifier === 'refusedSet') {
                    throw $refused;
                }
                return $set;
            }
        );
        $this->subject->injectTransferTaskFactory($taskFactory);
        $this->subject->injectTransferSetFactory($setFactory);

        $this->subject->expects($this->exactly(2))
            ->method('addFlashMessage')
            ->withConsecutive(
                [$refused->getMessage() . ' (1795600402)', 'Task "refused" refused', AbstractMessage::ERROR],
                [$refused->getMessage() . ' (1795600402)', 'Set "refusedSet" refused', AbstractMessage::ERROR]
            );
        $this->view->expects($this->once())
            ->method('assignMultiple')
            ->with($this->callback(static function (array $variables) use ($task, $set): bool {
                return $variables['tasks'] === ['allowed' => $task]
                    && $variables['sets'] === ['allowedSet' => $set];
            }));

        $this->subject->indexAction();
    }

    /**
     * @test
     */
    public function indexActionThrowsOtherConfigurationErrors(): void
    {
        $taskFactory = $this->getMockBuilder(TransferTaskFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $taskFactory->method('get')->willThrowException(new InvalidConfigurationException('Invalid', 1451052262));
        $this->subject->injectTransferTaskFactory($taskFactory);
        $this->subject->expects($this->never())->method('addFlashMessage');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1451052262);

        $this->subject->indexAction();
    }

    public function refusalCodeDataProvider(): array
    {
        return [
            'raw SQL' => [TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL],
            'table' => [TableAccessCheck::ERROR_TABLE_DENIED],
            'raw SQL not allowed' => [TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED],
            'raw SQL denied' => [TableAccessCheck::ERROR_RAW_SQL_DENIED],
            'class not resolved' => [TableAccessCheck::ERROR_CLASS_NOT_RESOLVED],
            'getData DB' => [TableAccessCheck::ERROR_GETDATA_DB],
        ];
    }

    /**
     * @test
     * @dataProvider refusalCodeDataProvider
     */
    public function indexActionSkipsTasksRefusedByOtherChecks(int $code): void
    {
        $refused = new InvalidConfigurationException('The task "refused" was refused. Reason.', $code);
        $task = new TransferTask();
        $taskFactory = $this->getMockBuilder(TransferTaskFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $taskFactory->method('get')->willReturnCallback(
            static function (array $settings, $identifier) use ($refused, $task) {
                if ($identifier === 'refused') {
                    throw $refused;
                }
                return $task;
            }
        );
        $setFactory = $this->getMockBuilder(TransferSetFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $setFactory->method('get')->willReturn(new TransferSet());
        $this->subject->injectTransferTaskFactory($taskFactory);
        $this->subject->injectTransferSetFactory($setFactory);
        $this->subject->expects($this->once())
            ->method('addFlashMessage')
            ->with($refused->getMessage() . ' (' . $code . ')', 'Task "refused" refused', AbstractMessage::ERROR);
        $this->view->expects($this->once())
            ->method('assignMultiple')
            ->with($this->callback(static fn (array $variables): bool => $variables['tasks'] === ['allowed' => $task]));

        $this->subject->indexAction();
    }
}
