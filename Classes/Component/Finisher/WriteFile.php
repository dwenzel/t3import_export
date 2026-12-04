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
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\ResourceStorageTrait;
use CPSIT\T3importExport\Resource\ResourceTrait;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFileNameException;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFolderException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderWritePermissionsException;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Class WriteFileFromStream
 */
#[AsComponent('finisher.write-file@1')]
class WriteFile extends AbstractFinisher implements FinisherInterface
{
    use ResourceStorageTrait;
    use ResourceTrait;

    /**
     * cancel file operation
     */
    final public const string CONFLICT_MODE_CANCEL = 'cancel';
    /**
     * Change name of a new file according to TYPO3 conventions
     */
    final public const string CONFLICT_MODE_CHANGENAME = 'changeName';
    /**
     * replace existing file
     */
    final public const string CONFLICT_MODE_REPLACE = 'replace';
    /**
     * Valid values for conflict modes (for file operations)
     */
    final public const array CONFLICT_MODES = [
        self::CONFLICT_MODE_CANCEL,
        self::CONFLICT_MODE_CHANGENAME,
        self::CONFLICT_MODE_REPLACE,
    ];

    /**
     * Conflict modes of this finisher mapped to the duplication behavior of the core
     */
    final public const array DUPLICATION_BEHAVIORS = [
        self::CONFLICT_MODE_CANCEL => DuplicationBehavior::CANCEL,
        self::CONFLICT_MODE_CHANGENAME => DuplicationBehavior::RENAME,
        self::CONFLICT_MODE_REPLACE => DuplicationBehavior::REPLACE,
    ];
    protected StorageRepository $storageRepository;

    /**
     * WriteFile constructor.
     */
    public function __construct(?StorageRepository $storageRepository = null)
    {
        $this->storageRepository = $storageRepository ?? GeneralUtility::makeInstance(StorageRepository::class);
    }

    /**
     * Tells whether the given configuration is valid
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (
            empty($configuration)
            || (isset($configuration['target'])
                && is_array($configuration['target'])
                && (empty($configuration['target']['name']) || !is_string($configuration['target']['name'])))
        ) {
            return false;
        }
        if (!empty($configuration['target']['storage']) && !MathUtility::canBeInterpretedAsInteger($configuration['target']['storage'])) {
            return false;
        }
        if (!empty($configuration['target']['directory']) && !is_string($configuration['target']['directory'])) {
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
     * Write the file from the fileInfo field of
     * TaskResult object to a configured storage/folder/file name
     * If no storage or folder is configured, the file is written
     * to the default folder in the default storage.
     * If a file with this target file name already exists, the conflictMode
     * determines the result: cancel, rename, replace are allowed.
     * Default is 'rename' (according to TYPO3 conventions)
     *
     * @param array $configuration
     * @param array $records
     * @param object|array $result
     * @return bool always true: without a TaskResult with a FileInfo object
     *   there is nothing to write, which does not fail the task, as before core 0.8
     * @throws ExistingTargetFileNameException
     * @throws ExistingTargetFolderException
     * @throws InsufficientFolderAccessPermissionsException
     * @throws InsufficientFolderWritePermissionsException
     * @throws InvalidArgumentException if the target file name is not allowed (see Typo3PathResolver::assertTargetFileName())
     * @noinspection PhpParameterByRefIsNotUsedAsReferenceInspection
     * @noinspection ReferencingObjectsInspection
     */
    public function process(array $configuration, array &$records, array|object &$result): bool
    {
        if (
            !($result instanceof TaskResult && $result->getInfo() instanceof FileInfo)
        ) {
            return true;
        }

        /** @var FileInfo $fileInfo */
        $fileInfo = $result->getInfo();
        if (!empty($configuration['target']['name'])) {
            $this->getResourceAccess()->assertTargetFileAllowed((string)$configuration['target']['name']);
        }

        if (!empty($configuration['target']['storage'])) {
            $storage = $this->storageRepository->getStorageObject((int)$configuration['target']['storage']);
        } else {
            $storage = $this->storageRepository->getDefaultStorage();
        }
        if (!$storage->isOnline()) {
            throw new \RuntimeException(
                sprintf(
                    'Storage %d "%s" is offline, cannot write file "%s". Check the base path of the storage.',
                    $storage->getUid(),
                    $storage->getName(),
                    $configuration['target']['name']
                ),
                1762171200
            );
        }
        // The default folder is only accessed if no directory is configured:
        // a storage does not need to have one (e.g. no user_upload folder).
        if (!empty($configuration['target']['directory'])) {
            $targetDirectory = $configuration['target']['directory'];
            if (!$storage->hasFolder($targetDirectory)) {
                $folder = $storage->createFolder($targetDirectory);
            } else {
                $folder = $storage->getFolder($targetDirectory);
            }
        } else {
            $folder = $storage->getDefaultFolder();
        }

        $conflictMode = self::CONFLICT_MODE_CHANGENAME;
        if (!empty($configuration['target']['conflictMode'])) {
            $conflictMode = $configuration['target']['conflictMode'];
        }

        $realPath = $fileInfo->getRealPath();
        if ($realPath === false) {
            throw new \RuntimeException(
                sprintf('File "%s" to write does not exist.', $fileInfo->getPathname()),
                1763130000
            );
        }

        $storage->addFile(
            $realPath,
            $folder,
            $configuration['target']['name'],
            self::DUPLICATION_BEHAVIORS[$conflictMode] ?? DuplicationBehavior::RENAME
        );

        return true;
    }
}
