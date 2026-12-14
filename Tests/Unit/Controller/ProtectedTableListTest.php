<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Controller;

use CPSIT\T3importExport\Controller\ImportController;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\TransferSet;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * A task or set which is refused because of a protected table does not
 * break the list of the backend module
 */
class ProtectedTableListTest extends TestCase
{
    private ImportController&MockObject $subject;

    private FlashMessageQueue&MockObject $flashMessageQueue;

    protected function setUp(): void
    {
        $this->flashMessageQueue = $this->createMock(FlashMessageQueue::class);
        $this->subject = $this->getMockBuilder(ImportController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getFlashMessageQueue'])
            ->getMock();
        $this->subject->method('getFlashMessageQueue')
            ->with('module.t3import_export')
            ->willReturn($this->flashMessageQueue);
    }

    private function callProtected(string $method, array $settings): array
    {
        $reflectionMethod = new \ReflectionMethod($this->subject, $method);
        $reflectionMethod->setAccessible(true);

        return $reflectionMethod->invoke($this->subject, $settings);
    }

    private function expectFlashMessage(string $title): void
    {
        $this->flashMessageQueue->expects($this->once())
            ->method('enqueue')
            ->with(self::callback(
                static fn (FlashMessage $message): bool => $message->getTitle() === $title
                    && $message->getSeverity() === ContextualFeedbackSeverity::ERROR
                    && str_contains($message->getMessage(), 'be_users')
            ));
    }

    public function testRefusedTaskIsSkippedWithErrorMessage(): void
    {
        $task = new TransferTask();
        $factory = $this->createMock(TransferTaskFactory::class);
        $factory->method('get')->willReturnCallback(
            static function (array $settings, $identifier) use ($task): TransferTask {
                if ($identifier === 'refused') {
                    throw new InvalidConfigurationException(
                        'uses the table "be_users"',
                        TableAccessCheck::ERROR_CONFIGURATION_DENIED
                    );
                }
                return $task;
            }
        );
        $this->subject->injectTransferTaskFactory($factory);
        $this->expectFlashMessage('Task refused not available');

        $tasks = $this->callProtected('buildTasksFromSettings', ['refused' => [], 'allowed' => []]);

        self::assertSame(['allowed' => $task], $tasks);
    }

    public function testTaskWithSqlWithoutAllowRawSqlIsSkippedWithErrorMessage(): void
    {
        $factory = $this->createMock(TransferTaskFactory::class);
        $factory->method('get')->willThrowException(new InvalidConfigurationException(
            'The option source.config.where contains SQL (be_users)',
            TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL
        ));
        $this->subject->injectTransferTaskFactory($factory);
        $this->expectFlashMessage('Task sql not available');

        self::assertSame([], $this->callProtected('buildTasksFromSettings', ['sql' => []]));
    }

    public function testOtherConfigurationErrorsAreNotCaught(): void
    {
        $factory = $this->createMock(TransferTaskFactory::class);
        $factory->method('get')->willThrowException(new InvalidConfigurationException('foo', 1_451_052_262));
        $this->subject->injectTransferTaskFactory($factory);
        $this->flashMessageQueue->expects($this->never())->method('enqueue');

        $this->expectExceptionCode(1_451_052_262);

        $this->callProtected('buildTasksFromSettings', ['foo' => []]);
    }

    public function testSetWithRefusedTaskIsSkippedWithErrorMessage(): void
    {
        $set = new TransferSet();
        $factory = $this->createMock(TransferSetFactory::class);
        $factory->method('get')->willReturnCallback(
            static function (array $settings, $identifier) use ($set): TransferSet {
                if ($identifier === 'refused') {
                    throw new InvalidConfigurationException(
                        'uses the table "be_users"',
                        TableAccessCheck::ERROR_CONFIGURATION_DENIED
                    );
                }
                return $set;
            }
        );
        $this->subject->injectTransferSetFactory($factory);
        $this->expectFlashMessage('Set refused not available');

        $sets = $this->callProtected('buildSetsFromSettings', ['refused' => [], 'allowed' => []]);

        self::assertSame(['allowed' => $set], $sets);
    }
}
