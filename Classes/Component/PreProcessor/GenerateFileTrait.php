<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Component\PreProcessor;

/**
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */
use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\ImportExportCore\Exception\MissingResourceException;
use CPSIT\ImportExportCore\LoggingTrait;
use CPSIT\ImportExportCore\Messaging\Message;
use CPSIT\ImportExportCore\Resource\HttpResourceLoader;
use CPSIT\T3importExport\Factory\FilePathFactory;
use CPSIT\T3importExport\Resource\ResourceAccess;
use CPSIT\T3importExport\Resource\ResourceStorageTrait;
use CPSIT\T3importExport\Resource\ResourceTrait;
use CPSIT\T3importExport\Resource\Typo3PathResolver;
use Psr\Http\Message\StreamInterface;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\Security\SvgSanitizer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Trait GenerateFileTrait
 */
trait GenerateFileTrait
{
    use ResourceStorageTrait;
    use ResourceTrait;
    use LoggingTrait;

    /**
     * Message ID of the warning that a URL cannot be loaded
     */
    public const int WARNING_URL_NOT_LOADED = 1_795_300_501;

    /**
     * Message ID of the warning that the SVG sanitizer emptied a file
     */
    public const int WARNING_SVG_EMPTY = 1_795_300_502;

    /**
     * Message ID of the warning that an XML file contains XHTML or SVG
     * elements or an `xml-stylesheet` processing instruction
     */
    public const int WARNING_ACTIVE_XML = 1_795_300_503;

    /**
     * File extensions of active content, which is not written unless
     * `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowActiveContentTargets']`
     * is `true`. They are refused in any position of the name, like the
     * fileDenyPattern of TYPO3 (`page.html.bak`), since web servers may use
     * each extension of a name.
     */
    public const array ACTIVE_CONTENT_EXTENSIONS = ['html', 'htm', 'xhtml', 'xht', 'js', 'mjs', 'shtml', 'shtm'];

    /**
     * SVG and compressed SVG files, by a file extension in any position
     */
    private const string SVG_PATTERN = '/\.svg(?:\..*)?$/i';

    private const string SVGZ_PATTERN = '/\.svgz(?:\..*)?$/i';

    /**
     * Maximum number of items before the root element (processing
     * instructions, comments, document type) that the root element scan
     * reads; with more, the root element is unknown
     */
    private const int MAX_PROLOG_ITEMS = 1000;

    /**
     * Size of the checked window at the start of a file
     */
    private const int CHECKED_WINDOW = 1048576;

    /**
     * Bytes after the window that XMLReader reads, so that it can report the
     * nodes which end within the window
     */
    private const int XML_READER_LOOKAHEAD = 8192;

    private const string ACTIVE_CONTENT_PATTERN = '/\.(?:html?|xht(?:ml)?|m?js|shtml?)(?:\..*)?$/i';

    protected FilePathFactory $filePathFactory;

    /**
     * injects the file path factory
     * @deprecated
     */
    public function injectFilePathFactory(FilePathFactory $factory)
    {
        $this->filePathFactory = $factory;
    }

    /**
     * Get File object
     * Method must fetch the file and return the correct value for the target field (either a file object or string or null).
     *
     * @param array $configuration
     * @param string $sourceFilePath
     * @return File|string|null
     */
    abstract public function getFile($configuration, $sourceFilePath);

    /**
     * Copies a source file or URL to a target path in the storage.
     *
     * The source must be an allowed file (see `Typo3PathResolver`) or a URL
     * of an allowed host. Local files and `EXT:` paths are only allowed below
     * the `sourcePath` of the configuration. URLs are loaded with the resource
     * loader of the core (see `copyUrl()`). The target file name must be
     * allowed (see `getAbsoluteTargetPath()`). The content is written to a
     * temporary file in the target directory, which then replaces the target
     * file (see `writeTargetFile()`).
     *
     * @param string|null $sourcePath the `sourcePath` of the configuration
     * @throws InvalidArgumentException if the source file or the target file type is not allowed
     * @throws MissingResourceException if the source URL is not allowed
     */
    protected function copyFile(string $sourceFilePath, string $targetPath, ?string $sourcePath = null): bool
    {
        $absoluteTargetPath = $this->getAbsoluteTargetPath($targetPath);
        if ($absoluteTargetPath === '') {
            return false;
        }
        if (ResourceAccess::isUrl($sourceFilePath)) {
            return $this->copyUrl($sourceFilePath, $absoluteTargetPath);
        }

        $absoluteSourcePath = $this->resolveSourceFile($sourceFilePath, $sourcePath);
        if (!is_file($absoluteSourcePath)) {
            return false;
        }
        $source = @fopen($absoluteSourcePath, 'rb');
        if ($source === false) {
            return false;
        }

        return $this->writeTargetFile(new Stream($source), $absoluteTargetPath);
    }

    /**
     * Applies the rules of `copyFile()` without copying: the target file name
     * and the source file or URL (scheme, allowed host and port) must be
     * allowed.
     *
     * @param string|null $sourcePath the `sourcePath` of the configuration
     * @throws InvalidArgumentException if the source file or the target file name is not allowed
     * @throws MissingResourceException if the source URL is not allowed
     */
    protected function assertCopyAllowed(string $sourceFilePath, string $targetPath, ?string $sourcePath = null): void
    {
        $this->getAbsoluteTargetPath($targetPath);
        if (ResourceAccess::isUrl($sourceFilePath)) {
            $this->getResourceAccess()->assertUrlAllowed($sourceFilePath);

            return;
        }
        $this->resolveSourceFile($sourceFilePath, $sourcePath);
    }

    /**
     * Writes the contents of a URL to a file.
     *
     * The URL is loaded with the HTTP resource loader of the core and the HTTP
     * client of TYPO3: redirects are followed by the loader and checked like
     * the URL (scheme, allowed host and port). The content is written to a
     * temporary file in the target directory, which then replaces the target
     * file.
     * Returns false if the URL cannot be loaded (logged as warning) or the
     * file cannot be written; the target file is not changed then.
     *
     * @throws MissingResourceException if the URL is not an http(s) URL or the host or port of the URL or of a redirect is not allowed
     */
    protected function copyUrl(string $url, string $absoluteTargetPath): bool
    {
        $this->getResourceAccess()->assertUrlAllowed($url);
        try {
            $stream = $this->getResourceAccess()->openUrl($url);
        } catch (MissingResourceException $exception) {
            if ($exception->getCode() === HttpResourceLoader::ERROR_HOST_NOT_ALLOWED) {
                throw $exception;
            }
            $this->logMessage(
                'URL not loaded',
                $exception->getMessage(),
                Message::SEVERITY_WARNING,
                self::WARNING_URL_NOT_LOADED
            );

            return false;
        }

        return $this->writeTargetFile($stream, $absoluteTargetPath);
    }

    /**
     * Writes a stream to a temporary file in the target directory
     * (`.<name>.<random>.part`), which then replaces the target file. SVG
     * files (by file extension or MIME type of the content) are sanitized
     * with the SVG sanitizer of TYPO3 before. Returns false if the stream
     * cannot be read or the file cannot be written; the target file is not
     * changed then. The stream is closed.
     */
    protected function writeTargetFile(StreamInterface $stream, string $absoluteTargetPath): bool
    {
        $temporaryPath = \dirname($absoluteTargetPath) . '/.' . basename($absoluteTargetPath) . '.' . bin2hex(random_bytes(8)) . '.part';
        $created = false;
        $renamed = false;
        try {
            $handle = @fopen($temporaryPath, 'xb');
            if ($handle === false) {
                return false;
            }
            $created = true;
            $written = $this->writeStream($stream, $handle);
            if (!fclose($handle) || !$written) {
                return false;
            }
            if ($this->isSvgFile($absoluteTargetPath, $temporaryPath)) {
                $this->sanitizeSvgFile($temporaryPath, $absoluteTargetPath);
            } else {
                $this->checkXmlContent($temporaryPath, $absoluteTargetPath);
            }
            $renamed = @rename($temporaryPath, $absoluteTargetPath);

            return $renamed;
        } finally {
            if ($created && !$renamed) {
                @unlink($temporaryPath);
            }
            $stream->close();
        }
    }

    /**
     * Sanitizes an SVG file with the SVG sanitizer of TYPO3; logs a warning
     * if the sanitizer leaves an empty file, e.g. for content that is no
     * valid SVG.
     */
    protected function sanitizeSvgFile(string $path, string $targetPath): void
    {
        clearstatcache(true, $path);
        $sizeBefore = (int)@filesize($path);
        GeneralUtility::makeInstance(SvgSanitizer::class)->sanitizeFile($path);
        clearstatcache(true, $path);
        if ($sizeBefore > 0 && (int)@filesize($path) === 0) {
            $this->logMessage(
                'SVG file empty',
                \sprintf('The SVG sanitizer removed the whole content of "%s".', basename($targetPath)),
                Message::SEVERITY_WARNING,
                self::WARNING_SVG_EMPTY
            );
        }
    }

    /**
     * Whether a file is sanitized as SVG: the name has the file extension svg
     * in any position (e.g. `image.svg.1`), or the
     * root element of the content is an `svg` element (also with a namespace
     * prefix): the first element after a byte order mark, whitespace, the XML
     * declaration, processing instructions, comments and the document type,
     * within the first megabyte. The root element is read with XMLReader;
     * for content XMLReader cannot read, a simple scan is used, which treats
     * a document type with an internal subset as unknown. If the root element
     * is unknown (e.g. an unclosed comment), the MIME type image/svg+xml
     * decides. Markup with
     * another root element, e.g. HTML or RSS with an inline `svg` element, is
     * not sanitized. The detection is a best effort.
     */
    protected function isSvgFile(string $targetPath, string $contentPath): bool
    {
        if (preg_match(self::SVG_PATTERN, PathUtility::basename($targetPath)) === 1) {
            return true;
        }
        $content = @file_get_contents($contentPath, false, null, 0, self::CHECKED_WINDOW + self::XML_READER_LOOKAHEAD);
        if (!\is_string($content)) {
            return false;
        }
        $window = substr($content, 0, self::CHECKED_WINDOW);

        return self::readRootElementIsSvg($content)
            ?? self::hasSvgRootElement($window)
            ?? (new \finfo(FILEINFO_MIME_TYPE))->buffer($window) === 'image/svg+xml';
    }

    /**
     * Logs a warning if XML content (within the first megabyte) contains
     * elements of the XHTML or SVG namespace or an xml-stylesheet processing
     * instruction. Such content is written unchanged; browsers can run
     * scripts in it.
     */
    protected function checkXmlContent(string $contentPath, string $targetPath): void
    {
        $content = @file_get_contents($contentPath, false, null, 0, self::CHECKED_WINDOW + self::XML_READER_LOOKAHEAD);
        if (!\is_string($content)) {
            return;
        }
        $window = substr($content, 0, self::CHECKED_WINDOW);
        if (\strlen($window) >= self::CHECKED_WINDOW && self::isRootElementBeyondWindow($window)) {
            $this->logMessage(
                'XML file not checked',
                \sprintf(
                    'The first megabyte of "%s" contains no root element (e.g. a long comment or document type); its content is not checked and not sanitized.',
                    basename($targetPath)
                ),
                Message::SEVERITY_WARNING,
                self::WARNING_ACTIVE_XML
            );

            return;
        }
        if (!self::hasXmlActiveContent($content)) {
            return;
        }
        $this->logMessage(
            'XML file with active content',
            \sprintf(
                'The file "%s" contains XHTML or SVG elements or an xml-stylesheet processing instruction; it is not sanitized.',
                basename($targetPath)
            ),
            Message::SEVERITY_WARNING,
            self::WARNING_ACTIVE_XML
        );
    }

    /**
     * Whether the root element of markup content does not start within the
     * checked window: the window holds only the prolog (byte order mark,
     * whitespace, XML declaration, processing instructions, comments and the
     * document type, at most `MAX_PROLOG_ITEMS` items), or it ends inside the
     * start tag of the root element, e.g. after a long comment.
     */
    private static function isRootElementBeyondWindow(string $content): bool
    {
        $start = str_starts_with($content, "\xEF\xBB\xBF") ? 3 : 0;
        $start += strspn($content, " \t\n\r\0\x0B", $start);
        if ($start >= \strlen($content)) {
            // only a byte order mark and whitespace
            return true;
        }
        if ($content[$start] !== '<') {
            return false;
        }
        $offset = self::skipProlog($content, true);
        if ($offset === null || $offset >= \strlen($content)) {
            return true;
        }

        // a complete start tag of the root element (attribute values may
        // contain ">"); an error of preg_match() (false) counts as incomplete,
        // so the check fails safe
        return preg_match(
            '/\G<[^\s>\/]++(?:\s++[^\s=>\/]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'>]++))?)*+\s*+\/?>/',
            $content,
            $matches,
            0,
            $offset
        ) !== 1;
    }

    /**
     * Skips the prolog of markup content: byte order mark, whitespace, XML
     * declaration, processing instructions, comments and the document type.
     * Scans with an offset, without copies of the content.
     *
     * @param bool $allowInternalSubset whether a document type may have an internal subset
     * @return int|null offset of the first character after the prolog; null
     *                  if an item does not end within the content, a document
     *                  type is not allowed or there are more than
     *                  `MAX_PROLOG_ITEMS` items
     */
    private static function skipProlog(string $content, bool $allowInternalSubset): ?int
    {
        $whitespace = " \t\n\r\0\x0B";
        $length = \strlen($content);
        $offset = str_starts_with($content, "\xEF\xBB\xBF") ? 3 : 0;
        $offset += strspn($content, $whitespace, $offset);
        $items = 0;
        while ($offset < $length) {
            if (substr_compare($content, '<?', $offset, 2) === 0) {
                $end = strpos($content, '?>', $offset + 2);
                $end = $end === false ? false : $end + 2;
            } elseif (substr_compare($content, '<!--', $offset, 4) === 0) {
                $end = strpos($content, '-->', $offset + 4);
                $end = $end === false ? false : $end + 3;
            } elseif (substr_compare($content, '<!DOCTYPE', $offset, 9, true) === 0) {
                $pattern = $allowInternalSubset
                    ? '/\G<!DOCTYPE[^\[>]*+(?:\[[^\]]*+\]\s*+)?>/i'
                    : '/\G<!DOCTYPE[^\[>]*+>/i';
                $end = preg_match($pattern, $content, $matches, 0, $offset) === 1 ? $offset + \strlen($matches[0]) : false;
            } else {
                return $offset;
            }
            if ($end === false || ++$items > self::MAX_PROLOG_ITEMS) {
                return null;
            }
            $offset = $end + strspn($content, $whitespace, $end);
        }

        return $offset;
    }

    /**
     * Read with XMLReader: no network access, no DTD loading, no entity
     * substitution. Content which is no XML has no XML active content.
     */
    private static function hasXmlActiveContent(string $content): bool
    {
        $previous = libxml_use_internal_errors(true);
        $reader = null;
        try {
            $reader = \XMLReader::XML($content, null, LIBXML_NONET);
            if (!$reader instanceof \XMLReader) {
                return false;
            }
            while ($reader->read()) {
                if (
                    $reader->nodeType === \XMLReader::PI
                    && strtolower($reader->name) === 'xml-stylesheet'
                ) {
                    return true;
                }
                if (
                    $reader->nodeType === \XMLReader::ELEMENT
                    && \in_array($reader->namespaceURI, ['http://www.w3.org/1999/xhtml', 'http://www.w3.org/2000/svg'], true)
                ) {
                    return true;
                }
            }

            return false;
        } catch (\Throwable) {
            return false;
        } finally {
            $reader?->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Whether the root element is `svg`, read with XMLReader: no network
     * access, no DTD loading, no entity substitution.
     *
     * @return bool|null null if XMLReader finds no root element, e.g. the
     *                   content is no XML
     */
    private static function readRootElementIsSvg(string $content): ?bool
    {
        $previous = libxml_use_internal_errors(true);
        $reader = null;
        try {
            $reader = \XMLReader::XML($content, null, LIBXML_NONET);
            if (!$reader instanceof \XMLReader) {
                return null;
            }
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    return strtolower($reader->localName) === 'svg';
                }
            }

            return null;
        } catch (\Throwable) {
            return null;
        } finally {
            $reader?->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * The root element without an XML parser, for content XMLReader cannot
     * read. A document type with an internal subset makes the root element
     * unknown.
     *
     * @return bool|null null if the root element is unknown
     */
    private static function hasSvgRootElement(string $content): ?bool
    {
        $offset = self::skipProlog($content, false);
        if ($offset === null || preg_match('/\G<[a-z_]/i', $content, $matches, 0, $offset) !== 1) {
            return null;
        }

        // the start tag may end with the checked window
        return preg_match('/\G<(?:[a-z0-9_.-]+:)?svg(?:[\s>\/]|$)/i', $content, $matches, 0, $offset) === 1;
    }

    /**
     * @param resource $handle
     * @return bool false if the stream cannot be read or the file cannot be written
     */
    private function writeStream(StreamInterface $stream, $handle): bool
    {
        try {
            while (!$stream->eof()) {
                $chunk = $stream->read(8192);
                if (fwrite($handle, $chunk) !== \strlen($chunk)) {
                    return false;
                }
            }
        } catch (\RuntimeException) {
            return false;
        }

        return true;
    }

    /**
     * @param string|null $sourcePath the `sourcePath` of the configuration
     * @return string absolute path of an allowed file
     * @throws InvalidArgumentException if the file is not allowed
     */
    protected function resolveSourceFile(string $sourceFilePath, ?string $sourcePath = null): string
    {
        return $this->getResourceAccess()->resolveSourceFile($sourceFilePath, $sourcePath);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    protected function getSourcePath(array $configuration): ?string
    {
        return isset($configuration['sourcePath']) ? (string)$configuration['sourcePath'] : null;
    }

    /**
     * The file name must be allowed for written files (see
     * `Typo3PathResolver::assertTargetFileName()`); compressed SVG files
     * (`svgz` in any position of the name), which cannot be sanitized, are
     * refused, and active content (`ACTIVE_CONTENT_EXTENSIONS`, in any
     * position of the name) unless `allowActiveContentTargets` is configured. The last file extension
     * must consist of letters and digits.
     *
     * @return string absolute path in the storage, '' if it cannot be resolved
     * @throws InvalidArgumentException if the file name is not allowed
     */
    protected function getAbsoluteTargetPath(string $targetPath): string
    {
        $absolutePath = GeneralUtility::getFileAbsFileName($targetPath);
        // the name is checked also if the path cannot be resolved, e.g. a
        // storage outside of the project, so that no check is skipped
        $this->getResourceAccess()->assertTargetFileAllowed($absolutePath !== '' ? $absolutePath : $targetPath);
        $fileName = PathUtility::basename($targetPath);
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (preg_match('/^[a-z0-9]+$/', $extension) !== 1) {
            throw new InvalidArgumentException(
                \sprintf('The path "%s" is not allowed: written files need a file extension of letters and digits.', $targetPath),
                Typo3PathResolver::ERROR_FILE_NAME_NOT_ALLOWED
            );
        }
        if (preg_match(self::SVGZ_PATTERN, $fileName) === 1) {
            throw new InvalidArgumentException(
                \sprintf('The path "%s" is not allowed: compressed SVG files (svgz) are not written.', $targetPath),
                Typo3PathResolver::ERROR_FILE_NAME_NOT_ALLOWED
            );
        }
        if (
            preg_match(self::ACTIVE_CONTENT_PATTERN, $fileName) === 1
            && ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowActiveContentTargets'] ?? false) !== true
        ) {
            throw new InvalidArgumentException(
                \sprintf(
                    'The path "%s" is not allowed: files of the types %s are only written if $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'allowActiveContentTargets\'] is true.',
                    $targetPath,
                    implode(', ', self::ACTIVE_CONTENT_EXTENSIONS)
                ),
                Typo3PathResolver::ERROR_FILE_NAME_NOT_ALLOWED
            );
        }

        return $absolutePath;
    }

    /**
     * File name of a source file; for URLs the last segment of the path,
     * without query and fragment
     */
    protected function getSourceFileName(string $sourceFilePath): string
    {
        if (ResourceAccess::isUrl($sourceFilePath)) {
            $sourceFilePath = (string)parse_url($sourceFilePath, PHP_URL_PATH);
        }

        return PathUtility::basename($sourceFilePath);
    }

    /**
     * Process record
     * Generates one or multiple file objects, adds them to the repository and the record field
     *
     * @param array $configuration
     * @param array $record
     * @return bool
     */
    public function process(array $configuration, array &$record): bool
    {
        $separator = ',';
        if (isset($configuration['separator'])) {
            $separator = $configuration['separator'];
        }
        $sourceField = $configuration['sourceField'];
        $targetField = $configuration['targetField'];

        $filePaths = GeneralUtility::trimExplode($separator, $record[$sourceField], true);

        // Prefix all files with the source path
        if (isset($configuration['sourcePath'])) {
            $sourcePath = (string)$configuration['sourcePath'];
            $filePaths = array_map(
                fn(string $filePath): string => $this->buildSourceLocation($sourcePath, $filePath),
                $filePaths
            );
        }

        if ($configuration['multipleRows']) {
            $fieldValue = [];

            foreach ($filePaths as $filePath) {
                $singleValue = $this->getFile($configuration, $filePath);
                $fieldValue[] = $singleValue;
            }
        } else {
            $fieldValue = $this->getFile($configuration, $filePaths[0]);
        }

        $record[$targetField] = $fieldValue;

        return true;
    }

    /**
     * Joins the source path of the configuration and a value of the record.
     * If the source path is a URL, the value cannot change its scheme, host,
     * port or user information.
     *
     * @throws MissingResourceException if the value changes the scheme, host or port of a URL source path
     */
    protected function buildSourceLocation(string $sourcePath, string $value): string
    {
        $location = $sourcePath . $value;
        if (!ResourceAccess::isUrl($sourcePath)) {
            return $location;
        }
        $base = parse_url($sourcePath);
        $result = parse_url($location);
        foreach (['scheme', 'host', 'port', 'user', 'pass'] as $component) {
            if (
                !\is_array($base) || !\is_array($result)
                || strtolower((string)($base[$component] ?? '')) !== strtolower((string)($result[$component] ?? ''))
            ) {
                throw new MissingResourceException(
                    \sprintf('Resource "%s" cannot be loaded: the value must not change the scheme, host or port of the source path.', $location),
                    HttpResourceLoader::ERROR_HOST_NOT_ALLOWED
                );
            }
        }

        return $location;
    }

    /**
     * Check configuration
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (empty($configuration)) {
            $this->logError(1_499_007_587);
            return false;
        }
        if (!isset($configuration['targetDirectoryPath'])) {
            $this->logError(1_497_427_320);
            return false;
        }

        if (!isset($configuration['sourceField'])) {
            $this->logError(1_497_427_335);
            return false;
        }
        if (!isset($configuration['targetField'])) {
            $this->logError(1_497_427_336);
            return false;
        }

        if (!isset($configuration['storageId'])) {
            $this->logError(1_497_427_302);
            return false;
        }

        $this->initializeStorage($configuration);

        if (!$this->resourceStorage instanceof ResourceStorage) {
            $this->logError(1_497_427_346, [$configuration['storageId']]);
            return false;
        }

        if (!$this->resourceStorage->hasFolder($configuration['targetDirectoryPath'])) {
            $storageConfiguration = $this->resourceStorage->getConfiguration();
            $this->logError(1_497_427_363, [$storageConfiguration['basePath'] . ltrim((string)$configuration['targetDirectoryPath'], '/\\')]);

            return false;
        }

        return true;
    }

    /**
     * The file name of the target is the one of the source (for URLs the last
     * segment of the path).
     *
     * @param array $configuration
     * @param string $sourcePath
     * @return string
     */
    protected function getTargetPath($configuration, $sourcePath)
    {
        $storageConfiguration = $this->resourceStorage->getConfiguration();

        $targetDirectoryPath = $this->filePathFactory->createFromParts(
            [
                $storageConfiguration['basePath'],
                $configuration['targetDirectoryPath'],
            ]
        );

        return $targetDirectoryPath . $this->getSourceFileName((string)$sourcePath);
    }
}
