<?php

namespace CPSIT\T3importExport\Persistence;

use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use XMLWriter;

/**
 * Writes the records into one XML document.
 *
 * With `output = file`, the document is written into a temporary file (see
 * `DataTargetFileStream`). Otherwise it is written to the output on the
 * command line. In a web request (e.g. the backend module or a task started
 * in the scheduler module), it is written into a temporary file as with
 * `output = file`, so that it is not part of the HTML response.
 */
class DataTargetXMLStream extends DataTargetFileStream
{
    const DEFAULT_HEADER = '<?xml version="1.0" encoding="UTF-8"?>';
    const DEFAULT_ROOT_NODE = 'rows';

    const TEMPLATE_CONTENT_PLACEHOLDER = '{{CONTENT}}';

    protected XMLWriter $writer;

    /**
     * @param array|DomainObjectInterface $object
     * @param array|null $configuration
     * @return void
     * @throws FileOperationErrorException
     */
    public function persist($object, array $configuration = null)
    {
        // init XML
        $this->initFileIfNotExist($configuration);
        // write object data into array
        parent::persist($object, $configuration);
    }

    /**
     * @param array|null $result
     * @param array|\Iterator|null $configuration
     * @return void
     */
    public function persistAll($result = null, array $configuration = null)
    {
        if (isset($this->writer)) {
            // close file

            if ($this->existTemplate($configuration)) {
                $this->writeXMLEndTemplateBased($configuration);
            } else {
                $this->writer->endElement();
            }


            // remove writer from memory and remove possible access locks from files
            $this->writer->flush();
            unset($this->writer);
        }

        parent::persistAll($result, $configuration);
    }

    /**
     * Tells whether the request is a command line request (hook for tests)
     *
     * @return bool
     */
    protected function isCli()
    {
        return Environment::isCli();
    }

    /**
     * @param $buffer
     * @throws FileOperationErrorException
     */
    protected function writeBuffer($buffer)
    {
        if (isset($this->writer)) {
            $this->writer->writeRaw($buffer);
            // write stuff into output
            $this->writer->flush();
        }
    }

    /**
     * @param $configuration
     * @throws FileOperationErrorException
     */
    protected function initFileIfNotExist($configuration)
    {
        if (!isset($this->writer)) {
            // In a web request, the document is never written to the output
            // (it would be part of the HTML response): a temporary file is used
            // as with output = file.
            if ((isset($configuration['output']) && $configuration['output'] === 'file') || !$this->isCli()) {
                $this->tempFile = $this->createAnonymTempFile();
            } else {
                $this->tempFile = 'php://output';
            }

            $this->writer = new XMLWriter();
            $this->writer->openUri($this->tempFile);

            if ($this->existTemplate($configuration)) {
                $this->writeXMLTemplateBased($configuration);
            } else {
                $this->writeXMLDynamically($configuration);
            }

            $this->writer->flush();
        }
    }

    /**
     * @param array $configuration
     * @return void
     */
    protected function writeXMLTemplateBased($configuration)
    {
        $content = $this->getAboveContentTemplate($configuration);
        $this->writer->writeRaw($content);
    }

    /**
     * @param array $configuration
     * @return void
     */
    protected function writeXMLEndTemplateBased($configuration)
    {
        $content = $this->getBelowContentTemplate($configuration);
        $this->writer->writeRaw($content);
    }

    /**
     * @param array $configuration
     * @return void
     */
    protected function writeXMLDynamically($configuration)
    {
        $this->writer->writeRaw($this->getFileHeader($configuration));
        $this->writer->startElement($this->getRootNodeName($configuration));

        if (isset($configuration['rootAttributes']) && is_array($configuration['rootAttributes'])) {
            foreach ($configuration['rootAttributes'] as $name => $value) {
                $this->writer->writeAttribute($name, $value);
            }
        }
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function getAboveContentTemplate($configuration)
    {
        $entireTemplate = $this->loadTemplate($configuration);
        $subString = substr($entireTemplate, 0, strpos($entireTemplate, static::TEMPLATE_CONTENT_PLACEHOLDER));
        return $this->computePlaceholder($subString, $configuration);
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function getBelowContentTemplate($configuration)
    {
        $entireTemplate = $this->loadTemplate($configuration);
        $belowOffset = strpos($entireTemplate, static::TEMPLATE_CONTENT_PLACEHOLDER) + strlen(static::TEMPLATE_CONTENT_PLACEHOLDER);
        $subString = substr($entireTemplate, $belowOffset);
        return $this->computePlaceholder($subString, $configuration);
    }

    /**
     * @param string $content
     * @param array $configuration
     * @return string
     */
    protected function computePlaceholder($content, $configuration)
    {
        if (!empty($configuration['templateReplace'])) {
            foreach ($configuration['templateReplace'] as $placeholder => $replacement) {
                $content = $this->replacePlaceholder($content, $placeholder, $replacement);
            }
        }

        return $content;
    }

    /**
     * @param string $haystack
     * @param string $needle
     * @param string $replacement
     * @return string
     */
    protected function replacePlaceholder($haystack, $needle, $replacement)
    {
        $replacement = $this->replaceKeyReplacement($replacement);

        return preg_replace('/{{(' . $needle . ')}}/', $replacement, $haystack);
    }

    /**
     * @param string $content
     * @return string
     */
    protected function removeLeftoverPlaceholder($content)
    {
        return preg_replace('/{{(.+?)}}/', '', $content);
    }

    /**
     * @param $replacement
     * @return string
     */
    protected function replaceKeyReplacement($replacement)
    {
        if ($replacement === 'NOW') {
            $dt = new \DateTime();

            return $dt->format(DATE_W3C);
        }

        return $replacement;
    }

    /**
     * Real path of the template. Templates are read only from the directories in
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']`
     * (see `FileSourceGuard`), also for `EXT:` paths.
     *
     * @param array $configuration
     * @return string
     * @throws InvalidArgumentException if the template path is not allowed
     */
    protected function getAbsTemplatePath($configuration)
    {
        $path = '';
        if (!empty($configuration['template'])) {
            $path = (new FileSourceGuard())->resolveConfiguredFile((string)$configuration['template']);
        }

        return $path;
    }

    /**
     * @param array $configuration
     * @return bool
     */
    protected function existTemplate($configuration)
    {
        $path = $this->getAbsTemplatePath($configuration);
        if (!empty($path) && is_file($path)) {
            return true;
        }

        return false;
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function loadTemplate($configuration)
    {
        if ($this->existTemplate($configuration)) {
            $path = $this->getAbsTemplatePath($configuration);

            return file_get_contents($path);
        }

        return '';
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function getFileHeader($configuration = null)
    {
        $header = self::DEFAULT_HEADER;
        if (isset($configuration) && isset($configuration['header'])) {
            $header = $configuration['header'];
        }

        return $header;
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function getRootNodeName($configuration = null)
    {
        $nodeName = self::DEFAULT_ROOT_NODE;
        if (isset($configuration) && isset($configuration['rootNodeName'])) {
            $nodeName = $configuration['rootNodeName'];
        }

        return $nodeName;
    }
}
