<?php

namespace CPSIT\T3importExport\Persistence;

use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use CPSIT\T3importExport\ConfigurableInterface;
use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\Domain\Model\DataStreamInterface;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Core\Utility\File\BasicFileUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use CPSIT\T3importExport\Domain\Model\TaskResult;

class DataTargetFileStream extends DataTargetRepository implements ConfigurableInterface
{
    use ConfigurableTrait;

    /**
     * @deprecated since 2.0.7, not used any longer. Temporary files are written
     * into the directory of `TemporaryFileDirectory` below the var directory.
     */
    final public const TEMP_DIRECTORY = 'typo3temp/tx_importexport_';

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
     * @param array|null $configuration
     * @return void
     * @throws FileOperationErrorException
     */
    public function persist($object, array $configuration = null)
    {
        if ($object instanceof DataStreamInterface) {
            $this->writeBuffer($object->getStreamBuffer());
            if (isset($configuration['flush'])) {
                $object->setStreamBuffer(null);
            }
        }
    }

    /**
     * @param array|null $result
     * @param array|\Iterator|null $configuration
     * @return void
     */
    public function persistAll($result = null, array $configuration = null)
    {
        if (
            !is_null($result)
            && $result instanceof TaskResult
        ) {
            $result->rewind();
            if ($result->valid() && is_string($this->tempFile) && is_file($this->tempFile)) {
                $fileInfo = GeneralUtility::makeInstance(FileInfo::class, $this->tempFile);

                $result->setInfo($fileInfo);
            }
        }
    }

    /**
     * @param $buffer
     * @return void
     * @throws FileOperationErrorException
     */
    protected function writeBuffer($buffer)
    {
        if (empty($this->tempFile) || !file_exists($this->tempFile)) {
            $this->tempFile = $this->createAnonymTempFile();
        }

        // file put content
        if (file_put_contents($this->tempFile, $buffer, FILE_APPEND|LOCK_EX) === false) {
            throw new FileOperationErrorException(
                'can\'t write in temp file: \''. $this->tempFile .'\''
            );
        }
    }

    /**
     * @return string
     * @throws FileOperationErrorException
     */
    protected function createAnonymTempFile()
    {
        return $this->createTempFile(
            GeneralUtility::makeInstance(TemporaryFileDirectory::class)->createFileName()
        );
    }

    /**
     * return absolute path of the temp file
     *
     * @param $fileName
     * @return string
     * @throws FileOperationErrorException
     */
    protected function createTempFile($fileName)
    {
        /** @var BasicFileUtility $basicFileUtility */
        $basicFileUtility = GeneralUtility::makeInstance(BasicFileUtility::class);
        $temporaryFileDirectory = GeneralUtility::makeInstance(TemporaryFileDirectory::class);
        try {
            $absPath = $temporaryFileDirectory->create();
        } catch (\RuntimeException $exception) {
            throw new FileOperationErrorException(
                'can\'t create temp folder: \'' . $temporaryFileDirectory->getPath() . '\'',
                1795400401,
                $exception
            );
        }

        $absFileName = $basicFileUtility->getUniqueName($fileName, $absPath);
        if (!touch($absFileName)) {
            throw new FileOperationErrorException(
                'can\'t create new temp file: \''.$absFileName .'\''
            );
        }
        return $absFileName;
    }

    public function isConfigurationValid(array $configuration): bool
    {
        return true;
    }
}
