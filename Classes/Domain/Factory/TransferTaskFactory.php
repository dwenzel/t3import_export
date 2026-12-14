<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Domain\Factory;

use CPSIT\ImportExportCore\Component\Converter\ConverterInterface;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Component\Initializer\InitializerInterface;
use CPSIT\ImportExportCore\Component\PostProcessor\PostProcessorInterface;
use CPSIT\ImportExportCore\Component\PreProcessor\PreProcessorInterface;
use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\ImportExportCore\Exception\MissingInterfaceException;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\DataTargetInterface;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\Factory\AbstractFactory;
use CPSIT\T3importExport\Factory\FactoryFactory;
use CPSIT\T3importExport\Factory\FactoryInterface;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Persistence\Factory\DataSourceFactory;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/***************************************************************
 *  Copyright notice
 *  (c) 2015 Dirk Wenzel <dirk.wenzel@cps-it.de>
 *  All rights reserved
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

/**
 * Class TransferTaskFactory
 * builds import tasks from settings
 */
class TransferTaskFactory extends AbstractFactory implements FactoryInterface
{
    final public const int MISSING_SOURCE_EXCEPTION_CODE = 1_451_206_701;
    final public const int MISSING_TARGET_EXCEPTION_CODE = 1_451_052_262;

    public function __construct(
        protected FactoryFactory $factoryFactory
    ) {}

    /**
     * Builds a task
     *
     * @param string $identifier
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     * @throws MissingInterfaceException
     */
    public function get(array $settings = [], $identifier = null): TransferTask
    {
        // note: we want an independent instance for each component
        /** @var TransferTask $task */
        $task = clone GeneralUtility::makeInstance(TransferTask::class);
        $this->assertValidSettings($settings, $identifier);
        $this->assertNoProtectedTable($settings, $identifier);

        $task->setIdentifier($identifier);
        $this->setTarget($task, $settings);
        $this->setSource($task, $settings);

        if (isset($settings['class'])
            && is_string($settings['class'])
        ) {
            $task->setTargetClass($settings['class']);
        }

        if (isset($settings['description'])
            && is_string($settings['description'])
        ) {
            $task->setDescription($settings['description']);
        }
        if (isset($settings['label'])) {
            $task->setLabel($settings['label']);
        }

        if (isset($settings['preProcessors'])
            && is_array($settings['preProcessors'])
        ) {
            $this->setPreProcessors($task, $settings['preProcessors'], $identifier);
        }
        if (isset($settings['postProcessors'])
            && is_array($settings['postProcessors'])
        ) {
            $this->setPostProcessors($task, $settings['postProcessors'], $identifier);
        }
        if (isset($settings['converters'])
            && is_array($settings['converters'])
        ) {
            $this->setConverters($task, $settings['converters'], $identifier);
        }
        if (isset($settings['finishers'])
            && is_array($settings['finishers'])
        ) {
            $this->setFinishers($task, $settings['finishers'], $identifier);
        }
        if (isset($settings['initializers'])
            && is_array($settings['initializers'])
        ) {
            $this->setInitializers($task, $settings['initializers'], $identifier);
        }

        return $task;
    }

    protected function assertValidSettings(array $settings, $identifier): void
    {
        if (!isset($settings['target'])
            || !is_array(($settings['target']))
        ) {
            throw new InvalidConfigurationException(
                'Invalid configuration for import task ' . $identifier .
                '. Target is missing or is not an array.',
                1_451_052_262
            );
        }

        if (!isset($settings['source'])
            || !is_array(($settings['source']))
        ) {
            throw new InvalidConfigurationException(
                'Invalid configuration for import task ' . $identifier .
                ' Source is missing or is not an array.',
                1_451_206_701
            );
        }
    }

    /**
     * Refuses the task if its configuration names a protected table (see
     * TableAccessCheck). All keys and string values are searched, except
     * label and description of the task.
     *
     * @throws InvalidConfigurationException
     */
    private function assertNoProtectedTable(array $settings, $identifier): void
    {
        unset($settings['label'], $settings['description']);
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        if (!$tableAccessCheck->isRawSqlAllowed()) {
            $this->assertNoRawSql($tableAccessCheck, $settings, $identifier);
        }
        try {
            $tableAccessCheck->assertNoDatabaseGetData($settings);
        } catch (InvalidConfigurationException $exception) {
            throw new InvalidConfigurationException(
                sprintf('The configuration of the task "%s" is refused: %s', (string)$identifier, $exception->getMessage()),
                TableAccessCheck::ERROR_GETDATA_DB,
                $exception
            );
        }
        $table = $tableAccessCheck->findDeniedTable($settings);
        if ($table !== null) {
            throw new InvalidConfigurationException(
                sprintf(
                    'The configuration of the task "%s" uses the protected table "%s". The task is refused.',
                    (string)$identifier,
                    $table
                ),
                TableAccessCheck::ERROR_TASK_PROTECTED_TABLE
            );
        }
        $reason = $this->findProtectedEntityClass($settings);
        if ($reason !== null) {
            throw new InvalidConfigurationException(
                sprintf('The configuration of the task "%s" is refused: %s', (string)$identifier, $reason),
                TableAccessCheck::ERROR_TASK_PROTECTED_TABLE
            );
        }
    }

    /**
     * Checks the Extbase classes of the task (entity class of
     * DataSourceDynamicRepository and its repository, targetClass of
     * DataTargetRepository and ArrayToDomainObject, object class of the
     * target) with the table they are mapped to
     *
     * @return string|null the reason why a class is refused
     */
    private function findProtectedEntityClass(array $settings): ?string
    {
        $source = is_array($settings['source'] ?? null) ? $settings['source'] : [];
        $target = is_array($settings['target'] ?? null) ? $settings['target'] : [];
        $checks = [];
        if (is_string($source['class'] ?? null) && is_a($source['class'], DataSourceDynamicRepository::class, true)) {
            $checks[] = ['source', $source['config']['class'] ?? ''];
        }
        if (is_string($target['class'] ?? null) && is_a($target['class'], DataTargetRepository::class, true)) {
            $checks[] = ['class', $target['config']['targetClass'] ?? ''];
        }
        if (isset($target['object']['class'])) {
            $checks[] = ['class', $target['object']['class']];
        }
        foreach (is_array($settings['converters'] ?? null) ? $settings['converters'] : [] as $converter) {
            if (is_array($converter) && is_string($converter['class'] ?? null)
                && is_a($converter['class'], ArrayToDomainObject::class, true)
            ) {
                $checks[] = ['class', $converter['config']['targetClass'] ?? ''];
            }
        }
        $domainObjectTableCheck = null;
        foreach ($checks as [$type, $className]) {
            if (!is_string($className) || $className === '') {
                continue;
            }
            $domainObjectTableCheck ??= GeneralUtility::makeInstance(DomainObjectTableCheck::class);
            try {
                if ($type === 'source') {
                    $domainObjectTableCheck->assertDynamicRepositorySourceAllowed($className);
                } else {
                    $domainObjectTableCheck->assertClassAllowed($className);
                }
            } catch (InvalidConfigurationException $exception) {
                return $exception->getMessage();
            }
        }

        return null;
    }

    /**
     * Refuses the task if a component has an option with raw SQL (see
     * TableAccessCheck::RAW_SQL_OPTIONS) and allowRawSql is not set
     *
     * @throws InvalidConfigurationException
     */
    private function assertNoRawSql(TableAccessCheck $tableAccessCheck, array $settings, $identifier): void
    {
        $components = [
            'source' => [
                'class' => $settings['source']['class'] ?? DataSourceFactory::DEFAULT_DATA_SOURCE_CLASS,
                'config' => $settings['source']['config'] ?? [],
            ],
            'target' => $settings['target'] ?? [],
        ];
        foreach (['preProcessors', 'postProcessors', 'converters', 'finishers', 'initializers'] as $type) {
            foreach (is_array($settings[$type] ?? null) ? $settings[$type] : [] as $key => $component) {
                $components[$type . '.' . $key] = $component;
            }
        }
        foreach ($components as $path => $component) {
            if (!is_array($component) || !is_string($component['class'] ?? null)) {
                continue;
            }
            $option = $tableAccessCheck->findRawSqlOption($component['class'], $component['config'] ?? []);
            if ($option !== null) {
                throw new InvalidConfigurationException(
                    sprintf(
                        'The configuration of the task "%s" contains SQL in the option "%s" of %s, which is only accepted with allowRawSql. The task is refused.',
                        (string)$identifier,
                        $option,
                        $path
                    ),
                    TableAccessCheck::ERROR_TASK_RAW_SQL
                );
            }
        }
    }

    /**
     * Sets the target for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     * @throws InvalidConfigurationException
     */
    protected function setTarget($task, array $settings): void
    {
        $targetIdentifier = null;
        if (isset($settings['target']['identifier'])
            && is_string($settings['target']['identifier'])
        ) {
            $targetIdentifier = $settings['target']['identifier'];
        }
        $dataTargetFactory = $this->factoryFactory->get(DataTargetInterface::class);
        $task->setTarget(
            $dataTargetFactory->get($settings['target'], $targetIdentifier)
        );
    }

    /**
     * Sets the source for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     * @throws MissingInterfaceException
     */
    protected function setSource($task, array $settings): void
    {
        $sourceIdentifier = null;
        if (isset($settings['source']['identifier'])
            && is_string($settings['source']['identifier'])
        ) {
            $sourceIdentifier = $settings['source']['identifier'];
        }
        /** @var DataSourceFactory $dataSourceFactory */
        $dataSourceFactory = $this->factoryFactory->get(DataSourceInterface::class);
        $task->setSource(
            $dataSourceFactory->get($settings['source'], $sourceIdentifier)
        );
    }

    /**
     * Sets the pre processors for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     * @throws InvalidConfigurationException
     */
    protected function setPreProcessors($task, array $settings, $identifier): void
    {
        $componentClass = PreProcessorInterface::class;
        $components = $this->createComponents($componentClass, $settings, $identifier);
        $task->setPreProcessors($components);
    }

    /**
     * Sets the post processors for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     */
    protected function setPostProcessors($task, array $settings, $identifier): void
    {
        $components = $this->createComponents(
            PostProcessorInterface::class,
            $settings,
            $identifier
        );

        $task->setPostProcessors($components);
    }

    /**
     * Sets the converters for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     */
    protected function setConverters($task, array $settings, $identifier): void
    {
        $components = $this->createComponents(
            ConverterInterface::class,
            $settings,
            $identifier
        );
        $task->setConverters($components);
    }

    /**
     * Sets the finishers for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     * @throws InvalidConfigurationException
     */
    protected function setFinishers($task, array $settings, $identifier): void
    {
        $componentClass = FinisherInterface::class;
        $components = $this->createComponents(
            FinisherInterface::class,
            $settings,
            $identifier
        );
        $task->setFinishers($components);
    }

    /**
     * Sets the initializers for the import task
     *
     * @param TransferTask $task
     * @param string $identifier
     * @throws InvalidConfigurationException
     */
    protected function setInitializers($task, array $settings, $identifier): void
    {
        $components = $this->createComponents(
            InitializerInterface::class,
            $settings,
            $identifier
        );
        $task->setInitializers($components);
    }

    protected function createComponents(string $componentClass, array $settings, string $identifier): array
    {
        $factory = $this->factoryFactory->get($componentClass);
        $components = [];
        foreach ($settings as $key => $singleSettings) {
            $instance = $factory->get($singleSettings, $identifier);
            if (isset($singleSettings['config'])) {
                $instance->setConfiguration($singleSettings['config']);
            }
            $components[$key] = $instance;
        }
        return $components;
    }
}
