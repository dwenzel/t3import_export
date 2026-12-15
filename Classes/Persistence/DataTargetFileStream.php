<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Domain\Model\TaskResult;
use CPSIT\T3importExport\Domain\Model\DataStreamInterface;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Utility\File\BasicFileUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;

class DataTargetFileStream extends DataTargetRepository implements ConfigurableInterface
{
    use ConfigurableTrait;
    /**
     * @deprecated not used anymore: the temporary files are written into the
     * var directory, see TemporaryFileDirectory
     */
    final public const string TEMP_DIRECTORY = 'typo3temp/tx_importexport_';

    /**
     * subConfig for Data-Traget
     *
     * @var array
     */
    protected $config;

    /**
     * absolute path to temp file
     *
     * @var string
     */
    protected $tempFile;

    /**
     * @param array|DomainObjectInterface $object
     * @throws FileOperationErrorException
     */
    #[\Override]
    public function persist($object, ?array $configuration = null): mixed
    {
        if ($object instanceof DataStreamInterface) {
            $this->writeBuffer($object->getStreamBuffer());
            if (isset($configuration['flush'])) {
                $object->setStreamBuffer(null);
            }
        }

        return null;
    }

    /**
     * @param array|null $result
     * @param array|\Iterator|null $configuration
     */
    #[\Override]
    public function persistAll($result = null, ?array $configuration = null)
    {
        if (
            !is_null($result)
            && $result instanceof TaskResult
        ) {
            $result->rewind();
            // only a temporary file (not the standard output) is set as info
            if ($result->valid() && !empty($this->tempFile) && is_file($this->tempFile)) {
                $fileInfo = GeneralUtility::makeInstance(FileInfo::class, $this->tempFile);

                $result->setInfo($fileInfo);
            }
        }
    }

    /**
     * @throws FileOperationErrorException
     */
    protected function writeBuffer($buffer)
    {
        if (empty($this->tempFile) || !file_exists($this->tempFile)) {
            $this->tempFile = $this->createAnonymTempFile();
        }

        // file put content
        if (file_put_contents($this->tempFile, $buffer, FILE_APPEND | LOCK_EX) === false) {
            throw new FileOperationErrorException(
                'can\'t write in temp file: \'' . $this->tempFile . '\''
            );
        }
    }

    /**
     * @return string
     * @throws FileOperationErrorException
     */
    protected function createAnonymTempFile()
    {
        return $this->createTempFile(GeneralUtility::makeInstance(TemporaryFileDirectory::class)->createFileName());
    }

    /**
     * Creates an empty file in the directory of the temporary files (see
     * `TemporaryFileDirectory`) and returns its absolute path
     *
     * @return string
     * @throws FileOperationErrorException
     */
    protected function createTempFile($fileName)
    {
        try {
            $absPath = GeneralUtility::makeInstance(TemporaryFileDirectory::class)->create();
        } catch (\RuntimeException) {
            throw new FileOperationErrorException(
                'can\'t create temp folder: \'' . TemporaryFileDirectory::RELATIVE_PATH . '\''
            );
        }

        // a unique name if a file with this name exists already (as before)
        $absFileName = GeneralUtility::makeInstance(BasicFileUtility::class)
            ->getUniqueName(basename((string)$fileName), rtrim($absPath, '/'));
        // 'x': the file must not exist yet
        $handle = @fopen($absFileName, 'x');
        if ($handle === false) {
            throw new FileOperationErrorException(
                'can\'t create new temp file: \'' . $absFileName . '\''
            );
        }
        fclose($handle);
        GeneralUtility::fixPermissions($absFileName);

        return $absFileName;
    }

    public function isConfigurationValid(array $configuration): bool
    {
        return true;
    }
}
