<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Messaging;

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use CPSIT\ImportExportCore\Pipeline\Legacy\AbstractLegacyAdapter;
use CPSIT\T3importExport\Component\Finisher\MoveFile;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Components created by the container get the message container of the core
 * autowired. Messages that a component logs must not reach the components of
 * other tasks, e.g. when the scheduler runs several tasks in one process.
 */
class ComponentMessagesTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    #[Test]
    public function messagesOfATaskThatCannotBeCreatedDoNotReachTheNextTask(): void
    {
        $factory = $this->get(TransferTaskFactory::class);
        try {
            $factory->create('failing', $this->settings([
                10 => ['class' => MoveFile::class, 'config' => ['source' => ['name' => 'a.txt']]],
            ]));
            self::fail('The task was created with an invalid configuration.');
        } catch (InvalidConfigurationException) {
            // MoveFile logged an error
        }

        $task = $factory->create('next', $this->settings([
            10 => [
                'class' => MoveFile::class,
                'config' => ['source' => ['name' => 'a.txt'], 'target' => ['name' => 'b.txt']],
            ],
        ]) + [
            'preProcessors' => [
                10 => ['class' => ValidateXML::class, 'config' => ['fields' => 'title']],
            ],
        ]);

        $finisher = $task->getFinishers()[10];
        if ($finisher instanceof AbstractLegacyAdapter) {
            $finisher = $finisher->getComponent();
        }
        $preProcessor = $task->getPreProcessors()[10];
        if ($preProcessor instanceof AbstractLegacyAdapter) {
            $preProcessor = $preProcessor->getComponent();
        }
        self::assertInstanceOf(MoveFile::class, $finisher);
        self::assertInstanceOf(ValidateXML::class, $preProcessor);
        self::assertSame([], $preProcessor->getMessages(), 'ValidateXML has messages of another task');
        self::assertSame([], $finisher->getMessages(), 'MoveFile has messages of another task');
    }

    #[Test]
    public function messageContainerIsNotShared(): void
    {
        $container = $this->getContainer();
        $messageContainer = new \ReflectionProperty(MoveFile::class, 'messageContainer');
        $first = $messageContainer->getValue(clone $container->get(MoveFile::class));
        $second = $messageContainer->getValue(clone $container->get(MoveFile::class));

        self::assertInstanceOf(MessageContainer::class, $first);
        self::assertNotSame($first, $second);
    }

    /**
     * @param array<int, array<string, mixed>> $finishers
     * @return array<string, mixed>
     */
    private function settings(array $finishers): array
    {
        return [
            'source' => ['config' => ['table' => 'pages']],
            'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'pages']],
            'finishers' => $finishers,
        ];
    }
}
