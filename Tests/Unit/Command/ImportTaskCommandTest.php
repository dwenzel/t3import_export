<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Command;

use CPSIT\ImportExportCore\Configuration\ConfigurationHandlerInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\T3importExport\Command\Argument\TaskArgument;
use CPSIT\T3importExport\Command\ImportTaskCommand;
use CPSIT\T3importExport\Domain\Factory\TransferTaskFactory;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\Service\DataTransferProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class ImportTaskCommandTest extends TestCase
{
    private TransferTaskFactory $transferTaskFactory;
    private DataTransferProcessor $dataTransferProcessor;
    private ImportTaskCommand $subject;

    protected function setUp(): void
    {
        $configurationHandler = $this->createStub(ConfigurationHandlerInterface::class);
        $configurationHandler->method('getFullConfiguration')->willReturn([
            ImportTaskCommand::SETTINGS_KEY => ['tasks' => ['foo' => ['source' => [], 'target' => []]]],
        ]);
        $this->transferTaskFactory = $this->createMock(TransferTaskFactory::class);
        $this->dataTransferProcessor = $this->createMock(DataTransferProcessor::class);
        $this->subject = new ImportTaskCommand(
            $this->transferTaskFactory,
            $this->dataTransferProcessor,
            $configurationHandler
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        parent::tearDown();
    }

    #[Test]
    public function executeReturnsFailureIfTheTaskIsRefused(): void
    {
        $this->transferTaskFactory->expects(self::once())->method('get')->willThrowException(
            new InvalidConfigurationException('The configuration of the task "foo" uses the protected table "be_users". The task is refused.', 1795400352)
        );
        $this->dataTransferProcessor->expects(self::never())->method('process');
        $tester = new CommandTester($this->subject);

        $status = $tester->execute([TaskArgument::NAME => 'foo']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('protected table "be_users"', $tester->getDisplay());
        self::assertStringContainsString('1795400352', $tester->getDisplay());
    }

    #[Test]
    public function executeReturnsSuccessIfTheTaskIsProcessed(): void
    {
        $this->transferTaskFactory->expects(self::once())->method('get')
            ->willReturn($this->createStub(TransferTask::class));
        $this->dataTransferProcessor->expects(self::once())->method('process')->willReturn([]);
        $tester = new CommandTester($this->subject);

        $status = $tester->execute([TaskArgument::NAME => 'foo']);

        self::assertSame(Command::SUCCESS, $status);
    }
}
