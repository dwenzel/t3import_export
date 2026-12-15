<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Configuration;

/*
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
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Checks a file of the option `--yaml-config` of the commands before it is
 * loaded:
 *
 * - The command must be run directly on the command line (`vendor/bin/typo3`).
 *   Commands run by other code, e.g. by the scheduler task "Execute console
 *   commands", get their input as `ArrayInput`; the option is refused there.
 * - The path must be a local path: no stream wrapper (`scheme://`), no `..`
 *   segment and no null byte. Relative paths are relative to the working
 *   directory.
 * - The real path of the file (symbolic links resolved) must be inside the real
 *   path of one of the configured YAML directories
 *   (`$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories']`)
 *   or one of their subdirectories.
 */
final readonly class YamlConfigFileCheck
{
    public const int ERROR_NOT_COMMAND_LINE = 1797200101;
    public const int ERROR_PATH_NOT_ALLOWED = 1797200102;
    public const int ERROR_FILE_NOT_FOUND = 1797200103;
    public const int ERROR_DIRECTORY_NOT_ALLOWED = 1797200104;

    /**
     * @param list<string>|null $directories allowed directories (absolute
     *                                       paths); default: the configured
     *                                       YAML directories
     */
    public function __construct(
        private ?array $directories = null,
    ) {}

    /**
     * Checks the input of the command and the path, and returns the real path
     * of the file
     *
     * @throws InvalidArgumentException if the file must not be loaded
     */
    public function resolve(?InputInterface $input, string $path): string
    {
        self::assertCommandLineInput($input);

        return $this->resolvePath($path);
    }

    /**
     * @throws InvalidArgumentException if the command is not run directly on
     *                                  the command line
     */
    public static function assertCommandLineInput(?InputInterface $input): void
    {
        // the console application of TYPO3 passes an ArgvInput; StringInput
        // (a subclass) and ArrayInput are built by other code
        if ($input === null || $input::class !== ArgvInput::class || PHP_SAPI !== 'cli') {
            throw new InvalidArgumentException(
                'The option --yaml-config is only allowed when the command is run directly on the command line, not by the scheduler or other code.'
                . ' Put the file into one of the configured YAML directories (yamlConfigurationDirectories) instead.',
                self::ERROR_NOT_COMMAND_LINE
            );
        }
    }

    /**
     * @throws InvalidArgumentException if the path is not allowed
     */
    public function resolvePath(string $path): string
    {
        if (
            trim($path) === ''
            || str_contains($path, "\0")
            || preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]+:#', $path) === 1
            || \in_array('..', preg_split('#[/\\\\]+#', $path) ?: [], true)
        ) {
            throw new InvalidArgumentException(
                sprintf('The YAML file "%s" is not allowed: only local paths without ".." segments are allowed.', str_replace("\0", '\0', $path)),
                self::ERROR_PATH_NOT_ALLOWED
            );
        }

        $absolutePath = PathUtility::isAbsolutePath($path) ? $path : getcwd() . '/' . $path;
        $realPath = realpath($absolutePath);
        if ($realPath === false || !is_file($realPath)) {
            throw new InvalidArgumentException(
                sprintf('The YAML file "%s" does not exist.', $path),
                self::ERROR_FILE_NOT_FOUND
            );
        }

        foreach ($this->directories ?? self::configuredDirectories() as $directory) {
            $realDirectory = realpath($directory);
            if ($realDirectory === false || !is_dir($realDirectory)) {
                continue;
            }
            $realDirectory = rtrim($realDirectory, '/\\');
            // the root of the file system (or of a drive) is no allowed directory
            if ($realDirectory === '' || preg_match('/^[a-zA-Z]:$/', $realDirectory) === 1) {
                continue;
            }
            if (str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR)) {
                return $realPath;
            }
        }

        throw new InvalidArgumentException(
            sprintf(
                'The YAML file "%s" is not allowed: it must be inside one of the configured YAML directories'
                . ' ($GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'t3import_export\'][\'yamlConfigurationDirectories\']).',
                $path
            ),
            self::ERROR_DIRECTORY_NOT_ALLOWED
        );
    }

    /**
     * The configured YAML directories as absolute paths; directories that
     * cannot be resolved are left out
     *
     * @return list<string>
     */
    public static function configuredDirectories(): array
    {
        $configured = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] ?? [];
        if (!\is_array($configured)) {
            return [];
        }
        $directories = [];
        foreach ($configured as $directory) {
            if (!\is_string($directory) || trim($directory) === '') {
                continue;
            }
            $absolutePath = GeneralUtility::getFileAbsFileName($directory);
            if ($absolutePath !== '') {
                $directories[] = $absolutePath;
            }
        }

        return $directories;
    }
}
