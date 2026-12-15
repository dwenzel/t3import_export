<?php

namespace CPSIT\T3importExport\Domain\Factory;

use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Converter\ConverterInterface;
use CPSIT\T3importExport\Component\Finisher\FinisherInterface;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\InitializerInterface;
use CPSIT\T3importExport\Component\PostProcessor\PostProcessorInterface;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Component\PreProcessor\PreProcessorInterface;
use CPSIT\T3importExport\Domain\Model\TransferTask;
use CPSIT\T3importExport\Factory\AbstractFactory;
use CPSIT\T3importExport\Factory\FactoryFactory;
use CPSIT\T3importExport\Factory\FactoryInterface;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\MissingClassException;
use CPSIT\T3importExport\MissingInterfaceException;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Persistence\DataTargetInterface;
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
 *
 * @package CPSIT\T3importExport\Domain\Factory
 */
class TransferTaskFactory extends AbstractFactory implements FactoryInterface
{
    public const MISSING_SOURCE_EXCEPTION_CODE = 1451206701;
    public const MISSING_TARGET_EXCEPTION_CODE = 1451052262;
    protected FactoryFactory $factoryFactory;

    public function __construct(
        ?FactoryFactory $factoryFactory = null
    )
    {
        $this->factoryFactory = $factoryFactory ?? GeneralUtility::makeInstance(FactoryFactory::class);
    }

    /**
     * Builds a task
     *
     * @param array $settings
     * @param string $identifier
     * @return TransferTask
     * @throws InvalidConfigurationException
     * @throws MissingClassException
     * @throws MissingInterfaceException
     */
    public function get(array $settings = [], $identifier = null): TransferTask
    {
        $this->assertNoProtectedTable($settings, $identifier);
        $this->assertNoRefusedRawSql($settings, $identifier);
        $this->assertNoRefusedExtbaseClassOrGetData($settings, $identifier);
        /** @var TransferTask $task */
        $task = GeneralUtility::makeInstance(TransferTask::class);
        $this->assertValidSettings($settings, $identifier);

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

    /**
     * Refuses the whole task if its configuration uses a protected table
     * (any key or string value, also in SQL fragments; not the top-level
     * label and description), before any component is created.
     *
     * @see TableAccessCheck
     * @throws InvalidConfigurationException
     */
    private function assertNoProtectedTable(array $settings, $identifier): void
    {
        // label and description of the task are display text only
        unset($settings['label'], $settings['description']);
        $deniedTable = GeneralUtility::makeInstance(TableAccessCheck::class)->findDeniedTable($settings);
        if ($deniedTable === null) {
            return;
        }

        throw new InvalidConfigurationException(
            sprintf(
                'The task "%s" was refused: its configuration uses the protected table "%s".',
                (string)$identifier,
                $deniedTable
            ),
            TableAccessCheck::ERROR_CONFIGURATION_DENIED
        );
    }

    /**
     * Refuses the whole task if a component gets SQL text from its
     * configuration (e.g. `where`) and raw SQL is not allowed, or if the SQL
     * is refused by the checks of TableAccessCheck::assertRawSqlAllowed().
     *
     * @see TableAccessCheck::assertRawSqlAllowed()
     * @throws InvalidConfigurationException
     */
    private function assertNoRefusedRawSql(array $settings, $identifier): void
    {
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        foreach ($this->getRawSqlOptions($settings) as $option => $fragment) {
            try {
                $tableAccessCheck->assertRawSqlAllowed($fragment, $option);
            } catch (InvalidConfigurationException $exception) {
                throw new InvalidConfigurationException(
                    sprintf('The task "%s" was refused. %s', (string)$identifier, $exception->getMessage()),
                    TableAccessCheck::ERROR_CONFIGURATION_RAW_SQL,
                    $exception
                );
            }
        }
    }

    /**
     * Refuses the whole task if a domain object class of the configuration
     * (converter targetClass, target object class, class of
     * DataSourceDynamicRepository and its repository) is mapped to a
     * protected table or cannot be resolved, or if TypoScript of the task
     * reads the database with getData `DB:` or insertData.
     *
     * @throws InvalidConfigurationException
     */
    private function assertNoRefusedExtbaseClassOrGetData(array $settings, $identifier): void
    {
        $scannedSettings = $settings;
        unset($scannedSettings['label'], $scannedSettings['description']);
        try {
            GeneralUtility::makeInstance(TableAccessCheck::class)->assertNoDatabaseGetData($scannedSettings, 'task');
            $domainObjectTableCheck = GeneralUtility::makeInstance(DomainObjectTableCheck::class);
            $source = $settings['source'] ?? null;
            if (is_array($source) && is_string($source['class'] ?? null)
                && is_a($source['class'], DataSourceDynamicRepository::class, true)
            ) {
                $class = $source['config']['class'] ?? null;
                $domainObjectTableCheck->assertEntityRepositoryAllowed(is_string($class) ? $class : '');
            }
            $objectClass = $settings['target']['object']['class'] ?? null;
            if (is_string($objectClass) && $objectClass !== '') {
                $domainObjectTableCheck->assertClassAllowed($objectClass, true);
            }
            foreach (['preProcessors', 'postProcessors', 'converters', 'finishers', 'initializers'] as $type) {
                foreach (is_array($settings[$type] ?? null) ? $settings[$type] : [] as $component) {
                    $targetClass = $component['config']['targetClass'] ?? null;
                    if (is_array($component) && is_string($component['class'] ?? null)
                        && is_a($component['class'], ArrayToDomainObject::class, true)
                        && is_string($targetClass)
                    ) {
                        $domainObjectTableCheck->assertClassAllowed($targetClass);
                    }
                }
            }
        } catch (InvalidConfigurationException $exception) {
            throw new InvalidConfigurationException(
                sprintf('The task "%s" was refused. %s', (string)$identifier, $exception->getMessage()),
                TableAccessCheck::ERROR_CONFIGURATION_DENIED,
                $exception
            );
        }
    }

    /**
     * The options of the components of a task whose values reach the
     * database as SQL text (not as bound parameter or quoted identifier)
     *
     * @return array<string, mixed> values by option path
     */
    private function getRawSqlOptions(array $settings): array
    {
        $components = [];
        if (isset($settings['source']) && is_array($settings['source'])) {
            $source = $settings['source'];
            // DataSourceFactory uses DataSourceDB if no class is set
            $source['class'] = $source['class'] ?? DataSourceDB::class;
            $components['source'] = $source;
        }
        foreach (['preProcessors', 'postProcessors', 'converters', 'finishers', 'initializers'] as $type) {
            if (!isset($settings[$type]) || !is_array($settings[$type])) {
                continue;
            }
            foreach ($settings[$type] as $key => $componentSettings) {
                if (is_array($componentSettings)) {
                    $components[$type . '.' . $key] = $componentSettings;
                }
            }
        }

        $options = [];
        foreach ($components as $path => $component) {
            $class = $component['class'] ?? null;
            $config = $component['config'] ?? null;
            if (!is_string($class) || !is_array($config)) {
                continue;
            }
            if (is_a($class, DataSourceDB::class, true) || is_a($class, DeleteFromTable::class, true)) {
                $options[$path . '.config.where'] = $config['where'] ?? null;
            }
            if (is_a($class, LookUpDB::class, true) && isset($config['select']) && is_array($config['select'])) {
                $select = $config['select'];
                $options[$path . '.config.select.leftJoin.condition'] = $select['leftJoin']['condition'] ?? null;
                $where = $select['where'] ?? null;
                if (!is_array($where)) {
                    $options[$path . '.config.select.where'] = $where;
                    continue;
                }
                foreach ($where as $operator => $operatorConfig) {
                    if (!is_array($operatorConfig)) {
                        $options[$path . '.config.select.where.' . $operator] = $operatorConfig;
                        continue;
                    }
                    foreach (['condition', 'prefix', 'field'] as $key) {
                        $options[$path . '.config.select.where.' . $operator . '.' . $key] = $operatorConfig[$key] ?? null;
                    }
                }
            }
        }

        return $options;
    }

    protected function assertValidSettings(array $settings, $identifier): void
    {
        if (!isset($settings['target'])
            || !is_array(($settings['target']))
        ) {
            throw new InvalidConfigurationException(
                'Invalid configuration for import task ' . $identifier .
                '. Target is missing or is not an array.',
                1451052262
            );
        }

        if (!isset($settings['source'])
            || !is_array(($settings['source']))
        ) {
            throw new InvalidConfigurationException(
                'Invalid configuration for import task ' . $identifier .
                ' Source is missing or is not an array.',
                1451206701
            );
        }
    }

    /**
     * Sets the target for the import task
     *
     * @param TransferTask $task
     * @param array $settings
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
     * @param array $settings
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
     * @param array $settings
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
     * @param array $settings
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
     * @param array $settings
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
     * @param array $settings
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
     * @param array $settings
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

    /**
     * @param string $componentClass
     * @param array $settings
     * @param string $identifier
     * @return array
     */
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
