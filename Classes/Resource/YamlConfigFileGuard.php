<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Resource;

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
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Checks the YAML configuration file of the option `--yaml-config` of the
 * commands `t3import-export:import-set` and `t3import-export:export-set`.
 *
 * - The option is only accepted if the command is run directly from the
 *   console (`vendor/bin/typo3 ...`), not by the scheduler or by another
 *   command (these run the command with an `ArrayInput`).
 * - The file must be a local file inside one of the directories in
 *   `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']`.
 *   Paths with control characters, `..` segments and stream wrappers or other
 *   schemes are rejected. Symbolic links are resolved: the real path must be
 *   inside the real path of a configured directory. Relative file paths are
 *   relative to the current working directory; `EXT:` paths are allowed.
 *   The directories are read when the command runs and resolved like the
 *   extension does when it loads the YAML files of these directories (an
 *   array of `EXT:` paths, absolute paths, or paths relative to the public
 *   directory).
 */
final readonly class YamlConfigFileGuard
{
    public const int ERROR_NOT_RUN_FROM_CONSOLE = 1795400311;
    public const int ERROR_PATH_NOT_ALLOWED = 1795400312;
    public const int ERROR_DIRECTORY_NOT_ALLOWED = 1795400313;

    /**
     * @var list<string> absolute paths
     */
    private array $directories;

    /**
     * @param list<string>|null $directories allowed directories; default: the configured `yamlConfigurationDirectories`
     */
    public function __construct(?array $directories = null)
    {
        $directories ??= self::configuredDirectories();
        $resolved = [];
        foreach ($directories as $directory) {
            $absolute = GeneralUtility::getFileAbsFileName($directory);
            if ($absolute !== '') {
                $resolved[] = $absolute;
            }
        }
        $this->directories = $resolved;
    }

    /**
     * @throws InvalidArgumentException if the command is not run directly from the console
     */
    public function assertRunFromConsole(InputInterface $input): void
    {
        if (!Environment::isCli() || !$input instanceof ArgvInput) {
            throw new InvalidArgumentException(
                'The option --yaml-config is only accepted if the command is run directly from the console, not by the scheduler or another command.',
                self::ERROR_NOT_RUN_FROM_CONSOLE
            );
        }
    }

    /**
     * @return string real path of the file
     * @throws InvalidArgumentException if the file is not allowed
     */
    public function resolve(string $path): string
    {
        if (
            trim($path) === ''
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
            || (!PathUtility::isExtensionPath($path) && preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]+:#', $path) === 1)
            || \in_array('..', preg_split('#[/\\\\]+#', $path) ?: [], true)
        ) {
            throw $this->notAllowed(
                $path,
                'empty paths, control characters, ".." segments and stream wrappers are not allowed.',
                self::ERROR_PATH_NOT_ALLOWED
            );
        }
        $absolutePath = PathUtility::isExtensionPath($path) ? GeneralUtility::getFileAbsFileName($path) : $path;
        $realPath = $absolutePath === '' ? false : realpath($absolutePath);
        if ($realPath === false || !is_file($realPath) || !$this->isInDirectories($realPath)) {
            throw $this->notAllowed(
                $path,
                'the file must exist inside one of the directories in'
                . ' $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'yamlConfigurationDirectories\'].',
                self::ERROR_DIRECTORY_NOT_ALLOWED
            );
        }

        return $realPath;
    }

    private function isInDirectories(string $realPath): bool
    {
        foreach ($this->directories as $directory) {
            $realDirectory = realpath($directory);
            if ($realDirectory !== false && str_starts_with($realPath, rtrim($realDirectory, '/\\') . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function configuredDirectories(): array
    {
        // an array, as for the YAML files loaded by Extension::boot()
        $configured = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] ?? [];
        if (!\is_array($configured)) {
            return [];
        }

        return array_values(array_filter(
            $configured,
            static fn(mixed $value): bool => \is_string($value) && trim($value) !== ''
        ));
    }

    private function notAllowed(string $path, string $reason, int $code): InvalidArgumentException
    {
        return new InvalidArgumentException(
            \sprintf('The YAML configuration file "%s" cannot be loaded: %s', addcslashes($path, "\0..\37\177"), $reason),
            $code
        );
    }
}
