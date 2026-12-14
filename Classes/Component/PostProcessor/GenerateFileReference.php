<?php

namespace CPSIT\T3importExport\Component\PostProcessor;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2017 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\LoggingInterface;
use CPSIT\T3importExport\LoggingTrait;
use CPSIT\T3importExport\Messaging\MessageContainer;
use CPSIT\T3importExport\Persistence\Factory\FileReferenceFactory;
use CPSIT\T3importExport\Resource\FileIndexRepositoryTrait;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\Index\FileIndexRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Extbase\Object\ObjectManager;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Extbase\Reflection\Exception\PropertyNotAccessibleException;
use TYPO3\CMS\Extbase\Reflection\ObjectAccess;
use TYPO3\CMS\Core\Database\Connection;

/**
 * Class GenerateFileReference
 */
class GenerateFileReference extends AbstractPostProcessor
    implements PostProcessorInterface, LoggingInterface
{
    use LoggingTrait;

    public const TABLE_SYS_FILE_REFERENCE = 'sys_file_reference';

    /**
     * Error by id
     * <unique id> => ['title', ['message']
     */
    final public const ERROR_CODES = [
        1_510_524_677 => ['Missing source field', 'config[\'sourceField\'] must be set'],
        1_510_524_678 => ['Missing target field', 'config[\'targetField\'] must be set'],
        1_510_524_679 => ['Invalid target page', 'Given value %s for config[\'targetPage\'] could not be interpreted as integer'],
        1_795_400_601 => ['Invalid allowed storages', 'config[\'allowedStorages\'] must be a comma separated list of storage uids, %s given'],
    ];

    public const NOTICE_CODES = [
        1_795_400_602 => ['File not referenced', 'File %1$s is not in one of the storages %2$s of config[\'allowedStorages\'], no reference was created'],
    ];

    /**
     * Option: comma separated list of uids of storages. Only files in these
     * storages are referenced.
     */
    public const ALLOWED_STORAGES = 'allowedStorages';

    /**
     * Option: do not take the uid of the record which gets the reference
     * (`uid_foreign`) from the identity field of the record
     */
    public const IGNORE_IDENTITY = 'ignoreIdentity';


    public function __construct(
        protected PersistenceManagerInterface $persistenceManager,
        protected FileReferenceFactory        $fileReferenceFactory,
        protected FileIndexRepository         $fileIndexRepository,
        protected MessageContainer            $messageContainer)
    {
    }

    /**
     * processes the converted record
     *
     * @param array $configuration
     * @param mixed $convertedRecord
     * @param array $record
     * @return bool
     * @throws PropertyNotAccessibleException
     */
    public function process(array $configuration, &$convertedRecord, array &$record): bool
    {
        $sourceField = $configuration['sourceField'];
        $targetField = $configuration['targetField'];
        $identityField = $configuration['identityField'] ?? '__identity';
        $tableName = $configuration['tableName']?? '';
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed((string)$tableName);
        $isObject = is_object($convertedRecord);

        $fileId = $isObject ? ($record[$sourceField] ?? null) : ($convertedRecord[$sourceField] ?? null);
        if ($fileId instanceof File) {
            $fileId = $fileId->getUid();
        }

        if ($isObject
            && (!ObjectAccess::isPropertySettable($convertedRecord, $targetField)
            || !MathUtility::canBeInterpretedAsInteger($fileId))
        ) {
            return false;
        }
        $fileId = (int)$fileId;

        $fileRecord = $this->fileIndexRepository->findOneByUid($fileId);
        if ($fileRecord === false) {
            return false;
        }

        if (!$this->isStorageAllowed($fileRecord, $configuration)) {
            $this->logNotice(
                1_795_400_602,
                [(string)$fileId, implode(',', $this->getAllowedStorages($configuration))]
            );
            return false;
        }

        $foreignUid = null;
        if (!empty($configuration[self::IGNORE_IDENTITY])) {
            // no foreign uid from the record
        } elseif (!$isObject && isset($convertedRecord[$identityField])) {
            $foreignUid = (int)$convertedRecord[$identityField];
        } elseif ($isObject && isset($convertedRecord->$identityField)) {
            $foreignUid = (int)$convertedRecord->$identityField;
        }

        // Only check if a file reference exists if there is a foreign uid (as on main)

        if ($foreignUid !== null && $this->fileReferenceExists($tableName, $fileId, $foreignUid, $targetField)) {
            return false;
        }


        if (
            is_object($convertedRecord)
            && ObjectAccess::isPropertyGettable($convertedRecord, $targetField)) {
            $targetFieldValue = ObjectAccess::getProperty($convertedRecord, $targetField);

            if ($targetFieldValue instanceof FileReference) {
                $existingFileId = $targetFieldValue->getOriginalResource()
                    ->getOriginalFile()->getUid();

                if ($existingFileId === $fileId) {
                    // field references same file - nothing to do
                    return false;
                }

                // remove existing reference if not equal file
                $this->persistenceManager->remove($targetFieldValue);
            }

            $fileReference = $this->fileReferenceFactory->createFileReferenceObject($fileId, $configuration, $foreignUid);
            ObjectAccess::setProperty($convertedRecord, $targetField, $fileReference);
        }

        if (!is_object($convertedRecord)
        ) {
            if ($foreignUid === null) {
                // the reference record needs the uid of the record (uid_foreign)
                return false;
            }
            $this->createFileReferenceRecord($configuration, $fileId, $foreignUid);
            $convertedRecord[$targetField] = 1;
        }

        return true;
    }

    /**
     * Tells whether the configuration is valid
     *
     * @param array $configuration
     * @return bool
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (
            empty($configuration['sourceField'])
            || !is_string($configuration['sourceField'])
        ) {
            $this->logError(1_510_524_677);
            return false;
        }
        if (
            empty($configuration['targetField'])
            || !is_string($configuration['targetField'])
        ) {
            $this->logError(1_510_524_678);
            return false;
        }
        if (!empty($configuration['targetPage'])
            && !MathUtility::canBeInterpretedAsInteger($configuration['targetPage'])
        ) {
            $this->logError(1_510_524_679, (string)$configuration['targetPage']);
            return false;
        }

        if (isset($configuration[self::ALLOWED_STORAGES])
            && $this->parseAllowedStorages($configuration[self::ALLOWED_STORAGES]) === null
        ) {
            $allowedStorages = $configuration[self::ALLOWED_STORAGES];
            $this->logError(
                1_795_400_601,
                [is_scalar($allowedStorages) ? (string)$allowedStorages : gettype($allowedStorages)]
            );
            return false;
        }

        return true;
    }

    public function getNoticeCodes(): array
    {
        return static::NOTICE_CODES;
    }

    /**
     * Tells whether the file is in one of the storages of `allowedStorages`.
     * Without this option, files of all storages are allowed.
     *
     * @param array|mixed $fileRecord record of the file (sys_file)
     */
    private function isStorageAllowed($fileRecord, array $configuration): bool
    {
        if (!isset($configuration[self::ALLOWED_STORAGES])) {
            return true;
        }
        if (!is_array($fileRecord) || !isset($fileRecord['storage'])) {
            return false;
        }

        return in_array((int)$fileRecord['storage'], $this->getAllowedStorages($configuration), true);
    }

    /**
     * @return list<int>
     */
    private function getAllowedStorages(array $configuration): array
    {
        return $this->parseAllowedStorages($configuration[self::ALLOWED_STORAGES] ?? null) ?? [];
    }

    /**
     * Storage uids of `allowedStorages`: a comma separated string, an integer
     * or an array of them. All uids must be positive integers.
     *
     * @param mixed $allowedStorages
     * @return list<int>|null null if the value is empty or invalid
     */
    private function parseAllowedStorages($allowedStorages): ?array
    {
        if (is_int($allowedStorages)) {
            $values = [$allowedStorages];
        } elseif (is_string($allowedStorages)) {
            $values = GeneralUtility::trimExplode(',', $allowedStorages, true);
        } elseif (is_array($allowedStorages)) {
            $values = $allowedStorages;
        } else {
            return null;
        }
        $storages = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $value = trim($value);
            }
            if (!(is_int($value) || is_string($value))
                || !MathUtility::canBeInterpretedAsInteger($value)
                || (int)$value < 1
            ) {
                return null;
            }
            $storages[] = (int)$value;
        }

        return $storages === [] ? null : $storages;
    }

    protected function createFileReferenceRecord(array $configuration, int $fileId, int $foreignUid)
    {
        $row = [
            'uid_local' => $fileId,
            'uid_foreign' => $foreignUid,
            'tablenames' => $configuration['tableName'] ?? '',
            'fieldname' => $configuration['fieldName'] ?? '',
            'crop' => $configuration['crop'] ?? '',
            'pid' => $configuration['targetPage'] ?? 0,
        ];
        $connection = (GeneralUtility::makeInstance(ConnectionPool::class))
            ->getConnectionForTable(self::TABLE_SYS_FILE_REFERENCE);
        $result = $connection->insert(self::TABLE_SYS_FILE_REFERENCE, $row);

    }
    protected function fileReferenceExists(
        string $tableName,
        int    $localUid,
        int    $foreignUid,
        string $fieldName = ''
    ): bool
    {
        $connection = (GeneralUtility::makeInstance(ConnectionPool::class))->getConnectionForTable(
            self::TABLE_SYS_FILE_REFERENCE,
        );
        $queryBuilder = $connection->createQueryBuilder();
        $result = $queryBuilder->count('*')
            ->from(self::TABLE_SYS_FILE_REFERENCE)
            ->where(
                $queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq(
                        'uid_foreign',
                        $queryBuilder->createNamedParameter($foreignUid, Connection::PARAM_INT)
                    ),
                    $queryBuilder->expr()->eq(
                        'uid_local',
                        $queryBuilder->createNamedParameter($localUid, Connection::PARAM_INT)
                    ),
                    $queryBuilder->expr()->eq(
                        'tablenames',
                        $queryBuilder->createNamedParameter($tableName, Connection::PARAM_STR)
                    ),
                    $queryBuilder->expr()->eq(
                        'fieldname',
                        $queryBuilder->createNamedParameter($fieldName, Connection::PARAM_STR)
                    )
                )
            )
            ->executeQuery()->fetchOne();
        return ($result === 1);
    }
}
