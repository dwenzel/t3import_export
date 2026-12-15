<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

/*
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

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentFactoryInterface;
use CPSIT\ImportExportCore\Factory\TransferSetFactory;
use CPSIT\ImportExportCore\Persistence\NullDataSource;
use CPSIT\ImportExportCore\Persistence\NullDataTarget;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Security\TableCheckingTransferTaskFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TableCheckingTransferTaskFactory::class)]
final class TableCheckingTransferTaskFactoryTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function taskWithProtectedTableDataProvider(): array
    {
        return [
            'table of the source' => [[
                'source' => ['component' => 'source.database@1', 'config' => ['table' => 'be_users']],
                'target' => ['component' => 'target.null@1'],
            ]],
            'table of the target' => [[
                'source' => ['component' => 'source.null@1'],
                'target' => ['component' => 'DataTargetDB', 'config' => ['table' => 'be_groups']],
            ]],
            'subquery in where' => [[
                'source' => ['component' => 'source.database@1', 'config' => ['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']],
                'target' => ['component' => 'target.null@1'],
            ]],
            'filter exists of the core' => [[
                'source' => ['component' => 'source.database@1', 'config' => ['table' => 'pages', 'filter' => ['exists' => ['table' => 'fe_sessions', 'match' => ['ses_userid' => 'uid']]]]],
                'target' => ['component' => 'target.null@1'],
            ]],
            'lookup of the core' => [[
                'source' => ['component' => 'source.null@1'],
                'target' => ['component' => 'target.null@1'],
                'preProcessors' => [10 => ['component' => 'processor.lookup@1', 'config' => ['table' => 'sys_registry']]],
            ]],
            'relation list of the core' => [[
                'source' => ['component' => 'source.null@1'],
                'target' => ['component' => 'target.null@1'],
                'preProcessors' => [10 => ['component' => 'processor.relation-list@1', 'config' => ['table' => '`cache_pages`']]],
            ]],
            'initializer' => [[
                'source' => ['component' => 'source.null@1'],
                'target' => ['component' => 'target.null@1'],
                'initializers' => [10 => ['component' => 'initializer.truncate-tables@1', 'config' => ['tables' => 'tx_scheduler_task']]],
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[Test]
    #[DataProvider('taskWithProtectedTableDataProvider')]
    public function taskWithProtectedTableIsRefusedBeforeComponentsAreCreated(array $settings): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');
        $subject = new TableCheckingTransferTaskFactory($componentFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);
        $this->expectExceptionMessage('The configuration of task "news" refers to the table');

        $subject->create('news', $settings);
    }

    #[Test]
    public function taskWithConfiguredProtectedTableIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['deniedTables'] = ['tx_myext_secret_*'];
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');
        $subject = new TableCheckingTransferTaskFactory($componentFactory);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $subject->create('news', [
            'source' => ['component' => 'source.database@1', 'config' => ['table' => 'tx_myext_secret_token']],
            'target' => ['component' => 'target.null@1'],
        ]);
    }

    #[Test]
    public function otherTasksAreCreated(): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::exactly(2))->method('create')
            ->willReturnOnConsecutiveCalls(new NullDataSource(), new NullDataTarget());
        $subject = new TableCheckingTransferTaskFactory($componentFactory);

        $task = $subject->create('news', [
            'label' => 'News (not be_users)',
            'description' => 'Does not read <code>fe_sessions</code>',
            'source' => ['component' => 'source.database@1', 'config' => ['table' => 'tx_news_domain_model_news', 'where' => 'deleted = 0']],
            'target' => ['component' => 'DataTargetDB', 'config' => ['table' => 'be_users_extra']],
        ]);

        self::assertSame('news', $task->getIdentifier());
        self::assertSame('News (not be_users)', $task->getLabel());
    }

    #[Test]
    public function setWithTaskWithProtectedTableIsRefused(): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');
        $setFactory = new TransferSetFactory(new TableCheckingTransferTaskFactory($componentFactory));

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $setFactory->create('set', ['tasks' => 'news'], [
            'news' => [
                'source' => ['component' => 'source.database@1', 'config' => ['table' => 'be_sessions']],
                'target' => ['component' => 'target.null@1'],
            ],
        ]);
    }
}
