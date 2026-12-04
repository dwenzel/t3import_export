<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Finisher;

/***************************************************************
 *  Copyright notice
 *  (c) 2016 Dirk Wenzel <dirk.wenzel@cps-it.de>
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

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\ImportExportCore\LoggingInterface;
use CPSIT\ImportExportCore\LoggingTrait;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use CPSIT\T3importExport\Resource\ResourceStorageTrait;
use CPSIT\T3importExport\Resource\ResourceTrait;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Class MoveFileFromStream
 */
#[AsComponent('finisher.move-file@1')]
class MoveFile extends AbstractFinisher implements FinisherInterface, LoggingInterface
{
    use LoggingTrait;
    use ResourceStorageTrait;
    use ResourceTrait;

    /**
     * cancel file operation
     */
    final public const string CONFLICT_MODE_CANCEL = 'cancel';

    /**
     * change name of new file according to TYPO3 conventions
     */
    final public const string CONFLICT_MODE_RENAME_NEW_FILE = 'renameNewFile';

    /**
     * replace existing file
     */
    final public const string CONFLICT_MODE_OVERRIDE_EXISTING_FILE = 'overrideExistingFile';

    /**
     * Valid values for conflict modes (for operations on new file)
     */
    final public const array CONFLICT_MODES = [
        self::CONFLICT_MODE_CANCEL,
        self::CONFLICT_MODE_RENAME_NEW_FILE,
        self::CONFLICT_MODE_OVERRIDE_EXISTING_FILE,
    ];

    /**
     * Conflict modes of this finisher mapped to the duplication behavior of the core
     */
    final public const array DUPLICATION_BEHAVIORS = [
        self::CONFLICT_MODE_CANCEL => DuplicationBehavior::CANCEL,
        self::CONFLICT_MODE_RENAME_NEW_FILE => DuplicationBehavior::RENAME,
        self::CONFLICT_MODE_OVERRIDE_EXISTING_FILE => DuplicationBehavior::REPLACE,
    ];

    /**
     * Error by id
     * <unique id> => ['title', ['message']
     */
    final public const array ERROR_CODES = [
        1_509_011_717 => ['Empty configuration', 'Configuration must not be empty'],
        1_509_011_925 => ['Missing target', 'config.target.name. must be a string'],
        1_509_022_342 => ['Missing source', 'config.source.name. must be a string'],
        1_509_023_738 => ['Missing source file', 'File %1s could not be found.'],
    ];

    /**
     * Notice by id
     * <unique id> => ['title', ['message']
     */
    final public const array NOTICE_CODES = [
        1_509_024_162 => ['File moved', 'File %1s has been moved succesfully to %2s.'],
    ];

    protected StorageRepository $storageRepository;

    public function __construct(
        ?StorageRepository $storageRepository = null,
        ?MessageContainer $messageContainer = null
    ) {
        $this->storageRepository = $storageRepository ?? GeneralUtility::makeInstance(StorageRepository::class);
        $this->messageContainer = $messageContainer ?? GeneralUtility::makeInstance(MessageContainer::class);
    }

    /**
     * Returns notice codes for current component.
     * Must be an array in the form
     * [
     *  <id> => ['title', 'description']
     * ]
     * 'description' may contain placeholder (%s) for arguments.
     * @return array
     */
    public function getNoticeCodes(): array
    {
        return static::NOTICE_CODES;
    }

    /**
     * Tells whether the given configuration is valid
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (empty($configuration)) {
            $this->logError(1_509_011_717);
            return false;
        }
        if (
            !isset($configuration['target']['name'])
            || empty($configuration['target']['name'])
            || !is_string($configuration['target']['name'])
        ) {
            $this->logError(1_509_011_925);
            return false;
        }
        if (
            !isset($configuration['source']['name'])
               || empty($configuration['source']['name'])
            || !is_string($configuration['source']['name'])
        ) {
            $this->logError(1_509_022_342);
            return false;
        }
        if (!empty($configuration['target']['storage']) && !MathUtility::canBeInterpretedAsInteger($configuration['target']['storage'])) {
            return false;
        }
        if (!empty($configuration['source']['storage']) && !MathUtility::canBeInterpretedAsInteger($configuration['source']['storage'])) {
            return false;
        }
        if (!empty($configuration['target']['directory']) && !is_string($configuration['target']['directory'])) {
            return false;
        }
        if (!empty($configuration['source']['directory']) && !is_string($configuration['source']['directory'])) {
            return false;
        }
        if (isset($configuration['target']['conflictMode'])) {
            $conflictMode = $configuration['target']['conflictMode'];
            if (
                empty($conflictMode)
                || !is_string($conflictMode)
                || !in_array($conflictMode, self::CONFLICT_MODES)
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Process the result:
     * move file from source to
     * If no storage or folder is configured, the file is written
     * to the default folder in the default storage.
     * If a file with target file name already exists the conflictMode
     * determines the result: cancel, renameNewFile, overrideExistingFile are allowed.
     * Default is renameNewFile (according to TYPO3 conventions)
     * @param object|array $result
     * @return bool always true: a missing source file is logged as error
     *   1509023738 and does not fail the task, as before core 0.8
     * @throws InvalidArgumentException if the target file name is not allowed (see Typo3PathResolver::assertTargetFileName())
     * @noinspection ReferencingObjectsInspection
     */
    public function process(
        array $configuration,
        array &$records,
        object|array &$result
    ): bool {
        // the name that is written: the target name or else the name of the source
        $writtenName = (string)(($configuration['target']['name'] ?? '') ?: ($configuration['source']['name'] ?? ''));
        if ($writtenName !== '') {
            $this->getResourceAccess()->assertTargetFileAllowed($writtenName);
        }
        $defaultStorage = $this->storageRepository->getDefaultStorage();
        $targetStorage = $defaultStorage;
        $sourceStorage = $defaultStorage;
        $sourceFileName = $configuration['source']['name'];

        if (!empty($configuration['source']['storage'])) {
            $sourceStorage = $this->storageRepository->getStorageObject((int)$configuration['source']['storage']);
        }

        $sourceFolder = $sourceStorage->getDefaultFolder();

        if (isset($configuration['source']['directory'])) {
            $sourceDirectory = $configuration['source']['directory'];
            if ($sourceStorage->hasFolder($sourceDirectory)) {
                $sourceFolder = $sourceStorage->getFolder($sourceDirectory);
            }
        }

        if (($sourceFolder === null)
            || !$sourceStorage->hasFileInFolder($sourceFileName, $sourceFolder)) {
            $this->logError(1_509_023_738, [$sourceFileName], $configuration);
            return true;
        }

        $filesInSourceFolder = $sourceFolder->getFiles();
        $sourceFile = $filesInSourceFolder[$sourceFileName];

        if (!empty($configuration['target']['storage'])) {
            $targetStorage = $this->storageRepository->getStorageObject((int)$configuration['target']['storage']);
        }

        $targetFolder = $targetStorage->getDefaultFolder();
        if (isset($configuration['target']['directory'])) {
            $targetDirectory = $configuration['target']['directory'];
            if (!$targetStorage->hasFolder($targetDirectory)) {
                $targetFolder = $targetStorage->createFolder($targetDirectory);
            } else {
                $targetFolder = $targetStorage->getFolder($targetDirectory);
            }
        }

        $conflictMode = self::CONFLICT_MODE_RENAME_NEW_FILE;
        if (!empty($configuration['target']['conflictMode'])) {
            $conflictMode = $configuration['target']['conflictMode'];
        }

        $targetFileName = $configuration['target']['name'];
        $sourceStorage->moveFile(
            $sourceFile,
            $targetFolder,
            $targetFileName,
            self::DUPLICATION_BEHAVIORS[$conflictMode] ?? DuplicationBehavior::RENAME
        );
        $this->logNotice(1_509_024_162, [$sourceFileName, $targetFileName], $configuration);

        return true;
    }
}
