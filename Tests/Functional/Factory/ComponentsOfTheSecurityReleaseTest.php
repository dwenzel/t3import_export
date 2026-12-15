<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Factory;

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

use CPSIT\ImportExportCore\Factory\TransferTaskFactory;
use CPSIT\ImportExportCore\Pipeline\Legacy\LegacyAdapterInterface;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Finisher\DownloadFileStream;
use CPSIT\T3importExport\Component\PostProcessor\GenerateFileReference;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\ExampleNews;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tasks with the components whose options or dependencies changed in this
 * release can be created by the task factory of the container, as in real
 * configurations
 */
final class ComponentsOfTheSecurityReleaseTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * The component itself, without the adapter of the core for legacy
     * components
     */
    private static function unwrap(object $component): object
    {
        return $component instanceof LegacyAdapterInterface ? $component->getComponent() : $component;
    }

    #[Test]
    public function taskWithDataTargetDBAndExtbaseComponentsCanBeCreated(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('databaseAndExtbase', [
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'converters' => [
                10 => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => ExampleNews::class, 'ignoreIdentity' => true]],
            ],
            'postProcessors' => [
                10 => ['class' => GenerateFileReference::class, 'config' => ['sourceField' => 'image', 'targetField' => 'image', 'allowedStorages' => '1', 'ignoreIdentity' => true]],
            ],
            'target' => ['class' => 'DataTargetDB', 'config' => ['table' => 'pages', 'allowedFields' => ['title'], 'ignoreIdentity' => true]],
        ]);

        self::assertInstanceOf(DataSourceDB::class, $task->getSource());
        self::assertInstanceOf(DataTargetDB::class, $task->getTarget());
        self::assertInstanceOf(ArrayToDomainObject::class, self::unwrap($task->getConverters()[10]));
        self::assertInstanceOf(GenerateFileReference::class, self::unwrap($task->getPostProcessors()[10]));
    }

    #[Test]
    public function taskWithXmlStreamAndDownloadCanBeCreated(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('xmlDownload', [
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'target' => ['class' => DataTargetXMLStream::class, 'config' => []],
            'finishers' => [10 => ['class' => DownloadFileStream::class, 'config' => []]],
        ]);

        self::assertInstanceOf(DataTargetXMLStream::class, $task->getTarget());
        self::assertInstanceOf(DownloadFileStream::class, self::unwrap($task->getFinishers()[10]));
    }

    #[Test]
    public function taskWithDataTargetRepositoryCanBeCreated(): void
    {
        $task = $this->get(TransferTaskFactory::class)->create('extbaseTarget', [
            'source' => ['class' => 'DataSourceDB', 'config' => ['table' => 'pages']],
            'target' => ['class' => DataTargetRepository::class, 'config' => ['targetClass' => ExampleNews::class]],
        ]);

        self::assertInstanceOf(DataTargetRepository::class, $task->getTarget());
    }
}
