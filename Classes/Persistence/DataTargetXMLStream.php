<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\T3importExport\Resource\ResourceTrait;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Exception\FileOperationErrorException;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;

#[AsComponent('target.xml-stream@1')]
class DataTargetXMLStream extends DataTargetFileStream
{
    use ResourceTrait;

    final public const string DEFAULT_HEADER = '<?xml version="1.0" encoding="UTF-8"?>';
    final public const string DEFAULT_ROOT_NODE = 'rows';

    final public const string TEMPLATE_CONTENT_PLACEHOLDER = '{{CONTENT}}';

    protected \XMLWriter $writer;

    /**
     * @param array|DomainObjectInterface $object
     * @throws FileOperationErrorException
     */
    #[\Override]
    public function persist($object, ?array $configuration = null): mixed
    {
        // init XML
        $this->initFileIfNotExist($configuration);
        // write object data into array
        parent::persist($object, $configuration);
        return null;
    }

    /**
     * @param array|null $result
     * @param array|\Iterator|null $configuration
     */
    #[\Override]
    public function persistAll($result = null, ?array $configuration = null)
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
            // @phpstan-ignore unset.possiblyHookedProperty
            unset($this->writer);
        }

        parent::persistAll($result, $configuration);
    }

    /**
     * @throws FileOperationErrorException
     */
    #[\Override]
    protected function writeBuffer($buffer)
    {
        if (isset($this->writer)) {
            $this->writer->writeRaw($buffer);
            // write stuff into output
            $this->writer->flush();
        }
    }

    /**
     * @throws FileOperationErrorException
     */
    protected function initFileIfNotExist($configuration)
    {
        if (!isset($this->writer)) {
            $this->writer = new \XMLWriter();

            // Outside of the command line, e.g. in the backend modules or in
            // the scheduler module, the output would be part of the response:
            // the XML is written into a temporary file as with `output: file`
            if ((isset($configuration['output']) && $configuration['output'] === 'file') || !$this->isCommandLine()) {
                $this->tempFile = $this->createAnonymTempFile();
            } else {
                $this->tempFile = 'php://output';
            }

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
     * Whether the target runs on the command line, where the XML is written
     * to the output (without `output: file`)
     */
    protected function isCommandLine(): bool
    {
        return Environment::isCli();
    }

    /**
     * @param array $configuration
     */
    protected function writeXMLTemplateBased($configuration)
    {
        $content = $this->getAboveContentTemplate($configuration);
        $this->writer->writeRaw($content);
    }

    /**
     * @param array $configuration
     */
    protected function writeXMLEndTemplateBased($configuration)
    {
        $content = $this->getBelowContentTemplate($configuration);
        $this->writer->writeRaw($content);
    }

    /**
     * @param array $configuration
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
        $subString = substr($entireTemplate, 0, strpos($entireTemplate, (string)static::TEMPLATE_CONTENT_PLACEHOLDER));
        return $this->computePlaceholder($subString, $configuration);
    }

    /**
     * @param array $configuration
     * @return string
     */
    protected function getBelowContentTemplate($configuration)
    {
        $entireTemplate = $this->loadTemplate($configuration);
        $belowOffset = strpos($entireTemplate, (string)static::TEMPLATE_CONTENT_PLACEHOLDER) + strlen((string)static::TEMPLATE_CONTENT_PLACEHOLDER);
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
     * @param array $configuration
     * @return string
     */
    protected function getAbsTemplatePath($configuration)
    {
        $path = '';
        if (!empty($configuration['template'])) {
            $path = $this->getResourceAccess()->resolveFile((string)$configuration['template']);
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
        if (!empty($path) && file_exists($path)) {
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
