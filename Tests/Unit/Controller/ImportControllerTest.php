<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Controller;

use CPSIT\T3importExport\Controller\ImportController;
use CPSIT\T3importExport\Domain\Factory\TransferSetFactory;
use CPSIT\T3importExport\Domain\Model\TransferSet;
use CPSIT\ImportExportCore\Configuration\ConfigurationHandlerInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use PHPUnit\Framework\TestCase;

class ImportControllerTest extends TestCase
{
    #[Test]
    public function setsAreBuiltWithTypoScriptSettings(): void
    {
        $settings = [
            'import' => [
                'tasks' => ['foo' => ['label' => 'Foo']],
                'sets' => ['bar' => ['tasks' => 'foo']],
            ],
        ];
        $transferSet = $this->createMock(TransferSet::class);
        $transferSetFactory = $this->createMock(TransferSetFactory::class);
        $transferSetFactory->expects(self::once())
            ->method('withSettings')
            ->with($settings)
            ->willReturnSelf();
        $transferSetFactory->expects(self::once())
            ->method('get')
            ->with(['tasks' => 'foo'], 'bar')
            ->willReturn($transferSet);

        $reflection = new \ReflectionClass(ImportController::class);
        /** @var ImportController $subject */
        $subject = $reflection->newInstanceWithoutConstructor();
        $subject->injectTransferSetFactory($transferSetFactory);
        $reflection->getProperty('settings')->setValue($subject, $settings);

        $sets = $reflection->getMethod('buildSetsFromSettings')
            ->invoke($subject, $settings['import']['sets']);

        self::assertSame(['bar' => $transferSet], $sets);
    }

    #[Test]
    public function mergeYamlConfigurationAddsTasksAndSetsFromYaml(): void
    {
        $settings = [
            'import' => [
                'tasks' => ['both' => ['label' => 'from TypoScript'], 'ts' => ['label' => 'TypoScript only']],
            ],
            'export' => ['tasks' => ['other' => []]],
        ];
        $yaml = [
            'import' => [
                'tasks' => ['both' => ['label' => 'from YAML'], 'yaml' => ['label' => 'YAML only']],
                'sets' => ['yamlSet' => ['tasks' => 'yaml']],
            ],
            'export' => ['tasks' => ['ignored' => []]],
        ];
        $configurationHandler = $this->createMock(ConfigurationHandlerInterface::class);
        $configurationHandler->method('getFullConfiguration')->willReturn($yaml);

        $reflection = new \ReflectionClass(ImportController::class);
        /** @var ImportController $subject */
        $subject = $reflection->newInstanceWithoutConstructor();
        $subject->injectConfigurationHandler($configurationHandler);

        $merged = $reflection->getMethod('mergeYamlConfiguration')->invoke($subject, $settings);

        self::assertSame(
            [
                'both' => ['label' => 'from TypoScript'],
                'yaml' => ['label' => 'YAML only'],
                'ts' => ['label' => 'TypoScript only'],
            ],
            $merged['import']['tasks']
        );
        self::assertSame(['yamlSet' => ['tasks' => 'yaml']], $merged['import']['sets']);
        self::assertSame($settings['export'], $merged['export']);
    }

    #[Test]
    public function mergeYamlConfigurationReturnsSettingsWithoutConfigurationHandler(): void
    {
        $settings = ['import' => ['tasks' => ['ts' => []]]];
        $reflection = new \ReflectionClass(ImportController::class);
        $subject = $reflection->newInstanceWithoutConstructor();

        self::assertSame($settings, $reflection->getMethod('mergeYamlConfiguration')->invoke($subject, $settings));
    }

    #[Test]
    public function getTypoScriptIdentifiersReturnsTasksAndSetsOfModule(): void
    {
        $settings = [
            'import' => ['tasks' => ['a' => [], 'b' => []], 'sets' => ['s' => []]],
            'export' => ['tasks' => ['other' => []]],
        ];
        $reflection = new \ReflectionClass(ImportController::class);
        $subject = $reflection->newInstanceWithoutConstructor();

        self::assertSame(
            ['a', 'b', 's'],
            $reflection->getMethod('getTypoScriptIdentifiers')->invoke($subject, $settings)
        );
    }

    public static function refusalDataProvider(): array
    {
        return [
            'protected table' => ['The configuration of the task "refused" uses the protected table "be_users". The task is refused.', 1795400352],
            'raw SQL' => ['The configuration of the task "refused" contains SQL in the option "where" of source, which is only accepted with allowRawSql. The task is refused.', 1795400353],
        ];
    }

    #[Test]
    #[DataProvider('refusalDataProvider')]
    public function tasksWithProtectedTableAreNotListed(string $message, int $code): void
    {
        $task = $this->createStub(TransferTask::class);
        $transferTaskFactory = $this->createMock(TransferTaskFactory::class);
        $transferTaskFactory->expects(self::exactly(2))
            ->method('get')
            ->willReturnCallback(static function (array $settings, string $identifier) use ($task, $message, $code): TransferTask {
                if ($identifier === 'refused') {
                    throw new InvalidConfigurationException($message, $code);
                }
                return $task;
            });
        $flashMessageQueue = new FlashMessageQueue('module.t3import_export');
        $subject = $this->getMockBuilder(ImportController::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getFlashMessageQueue'])
            ->getMock();
        $subject->expects(self::once())->method('getFlashMessageQueue')->willReturn($flashMessageQueue);
        $subject->injectTransferTaskFactory($transferTaskFactory);

        $tasks = (new \ReflectionMethod($subject, 'buildTasksFromSettings'))
            ->invoke($subject, ['refused' => ['source' => []], 'allowed' => ['source' => []]]);

        self::assertSame(['allowed' => $task], $tasks);
        $messages = $flashMessageQueue->getAllMessages();
        self::assertCount(1, $messages);
        self::assertSame(ContextualFeedbackSeverity::ERROR, $messages[0]->getSeverity());
        self::assertStringContainsString('"refused"', $messages[0]->getMessage());
    }

    #[Test]
    public function otherConfigurationErrorsAreThrownWhenTasksAreListed(): void
    {
        $transferTaskFactory = $this->createStub(TransferTaskFactory::class);
        $transferTaskFactory->method('get')->willThrowException(new InvalidConfigurationException('invalid', 1451052262));
        $reflection = new \ReflectionClass(ImportController::class);
        /** @var ImportController $subject */
        $subject = $reflection->newInstanceWithoutConstructor();
        $subject->injectTransferTaskFactory($transferTaskFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(1451052262);

        $reflection->getMethod('buildTasksFromSettings')->invoke($subject, ['foo' => []]);
    }
}
