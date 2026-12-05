<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component\Initializer;

use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\ImportExportCore\Persistence\NullDataSource;
use CPSIT\ImportExportCore\Persistence\NullDataTarget;
use CPSIT\ImportExportCore\Service\DataTransferProcessor;
use CPSIT\T3importExport\Component\Initializer\InsertMultiple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * An insert that fails is reported as a message of the task result (#243)
 */
#[CoversClass(InsertMultiple::class)]
class InsertMultipleTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    #[Test]
    public function failedInsertIsReportedAsMessageOfTheTaskResult(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('task', [
            'source' => ['class' => NullDataSource::class],
            'target' => ['class' => NullDataTarget::class],
            'initializers' => [
                10 => [
                    'component' => 'initializer.insert-multiple@1',
                    'config' => [
                        'table' => 'pages',
                        'fields' => 'uid,pid,title',
                        // the duplicate uid makes the insert fail
                        'rows' => [
                            10 => '100,0,First',
                            20 => '100,0,Second',
                        ],
                    ],
                ],
            ],
        ]);

        $result = $this->get(DataTransferProcessor::class)->process($task);

        $errors = array_values(array_filter(
            $result->getMessages(),
            static fn ($message): bool => $message->getId() === InsertMultiple::ERROR_INSERT_FAILED
        ));
        self::assertCount(1, $errors);
        self::assertSame(Message::SEVERITY_ERROR, $errors[0]->getSeverity());
        self::assertSame('Insert failed', $errors[0]->getTitle());
        self::assertStringContainsString('pages', $errors[0]->getMessage());
    }
}
