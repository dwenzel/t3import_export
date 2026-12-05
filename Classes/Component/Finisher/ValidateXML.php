<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\Finisher;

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
use CPSIT\ImportExportCore\Component\Finisher\FinisherInterface;
use CPSIT\ImportExportCore\File\ValidateXMLFinisher;
use CPSIT\ImportExportCore\LoggingInterface;
use CPSIT\ImportExportCore\LoggingTrait;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use CPSIT\T3importExport\Resource\ResourceTrait;
use CPSIT\T3importExport\Resource\XmlSchema;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use XMLReader;

/**
 * Validates an XML file against a schema
 *
 * @deprecated since 4.0, will be removed in 5.0. Use
 * `CPSIT\ImportExportCore\File\ValidateXMLFinisher`, see
 * Documentation/DEPRECATIONS.rst for the differences.
 */
class ValidateXML extends AbstractFinisher
    implements FinisherInterface, LoggingInterface
{
    use ResourceTrait, LoggingTrait;

    protected ResourcePathConfigurationValidator $pathValidator;

    /**
     * Notice by id
     * <unique id> => ['Title', ['Message']
     */
    final public const array NOTICE_CODES = [
        1_508_776_068 => ['Validation failed', 'XML is invalid. There %1s %d %2s.'],
        1_508_914_030 => ['Validation succeed', 'XML is valid.'],
    ];

    /**
     * Error by id
     * <unique id> => ['Title', ['Message']
     */
    final public const array ERROR_CODES = [
        1_508_774_170 => ['Invalid type for target schema', 'config[\'target\'][\'schema\'] must be a string, %s given.'],
        1_508_914_547 => ['Empty resource', 'Could not load resource or resource empty'],
    ];

    /**
     * ValidateXML constructor.
     * @param XMLReader|null $xmlReader
     * @param ResourcePathConfigurationValidator|null $validator
     * @param MessageContainer|null $messageContainer
     */
    public function __construct(
        ?XMLReader $xmlReader = null,
        ?ResourcePathConfigurationValidator $validator = null,
        ?MessageContainer $messageContainer = null
    ) {
        $this->xmlReader = $xmlReader ?? GeneralUtility::makeInstance(XMLReader::class);
        $this->pathValidator = $validator ?? GeneralUtility::makeInstance(ResourcePathConfigurationValidator::class);
        $this->messageContainer = $messageContainer ?? GeneralUtility::makeInstance(MessageContainer::class);
    }

    /**
     * @var XMLReader
     */
    protected $xmlReader;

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
     * Tells whether a given configuration is valid
     * Override this method to perform validation of
     * configuration
     *
     * @param array $configuration
     * @return bool
     */
    #[\Override]
    public function isConfigurationValid(array $configuration): bool
    {
        if (!$this->pathValidator->isValid($configuration)) {
            return false;
        }
        if (isset($configuration['target']['schema'])
            && !is_string($configuration['target']['schema'])) {
            $this->logError(1_508_774_170, [gettype($configuration['target']['schema'])]);
            return false;
        }

        return true;
    }

    /**
     * @param array $configuration
     * @param array $records Array with prepared records
     * @param object|array $result Array with result records
     * @return bool
     * @noinspection ReferencingObjectsInspection
     */
    public function process(array $configuration, array &$records, array|object &$result): bool
    {
        DeprecationUtility::trigger(
            self::class . ' is deprecated since 4.0. Use ' . ValidateXMLFinisher::class . '.',
            DeprecationUtility::XML_COMPONENTS_ISSUE_URL
        );

        $resource = $this->loadResource($configuration);
        if (empty($resource)) {
            $this->logError(1_508_914_547, null, [$configuration]);

            // logged as error; does not fail the task, as before core 0.8
            return true;
        }
        // included schemas are loaded with the file rules, libxml loads no files or URLs itself
        $schemaLoader = new XmlSchema($this->getResourceAccess());
        $schemaUri = null;
        if (!empty($configuration['schema']['file'])) {
            $schemaUri = $schemaLoader->load((string)$configuration['schema']['file'], 1_508_914_547);
        }
        libxml_use_internal_errors(true);

        $xmlReader = $this->xmlReader;
        $isValid = $schemaLoader->run(static function () use ($xmlReader, $resource, $schemaUri): bool {
            $xmlReader->XML($resource, null, LIBXML_DTDVALID | LIBXML_NONET);
            $xmlReader->setParserProperty(XMLReader::VALIDATE, true);
            if ($schemaUri !== null) {
                $xmlReader->setSchema($schemaUri);
            }
            while ($xmlReader->read()) {
                // read the whole document to validate it
            }
            $isValid = $xmlReader->isValid();
            $xmlReader->close();

            return $isValid;
        });

        if (!$isValid) {
            $validationErrors = libxml_get_errors();
            $errorCount = count($validationErrors);
            $string1 = ($errorCount > 1)? 'were' : 'was';
            $string2 = ($errorCount > 1)? 'errors' : 'error';
            $this->logNotice(1_508_776_068, [$string1, $errorCount, $string2], $validationErrors);
        } else {
            // notification about validation success
            $this->logNotice(1_508_914_030);
        }
        //disable user error handling - will also clear any existing libxml errors
        libxml_use_internal_errors(false);


        return true;
    }
}
