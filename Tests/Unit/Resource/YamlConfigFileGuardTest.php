<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\YamlConfigFileGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\StringInput;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[CoversClass(YamlConfigFileGuard::class)]
class YamlConfigFileGuardTest extends TestCase
{
    private string $directory;
    private string $outsideDirectory;
    private mixed $configuredDirectories;

    protected function setUp(): void
    {
        $this->directory = Environment::getVarPath() . '/tests/yaml-config-guard-' . uniqid('', true);
        $this->outsideDirectory = Environment::getVarPath() . '/tests/yaml-config-outside-' . uniqid('', true);
        GeneralUtility::mkdir_deep($this->directory . '/sets');
        GeneralUtility::mkdir_deep($this->outsideDirectory);
        file_put_contents($this->directory . '/sets/import.yaml', 'import: {}');
        file_put_contents($this->outsideDirectory . '/import.yaml', 'import: {}');
        $this->configuredDirectories = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [$this->directory];
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir($this->directory, true);
        GeneralUtility::rmdir($this->outsideDirectory, true);
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = $this->configuredDirectories;
    }

    #[Test]
    public function resolveReturnsRealPathOfFileInConfiguredDirectory(): void
    {
        self::assertSame(
            realpath($this->directory . '/sets/import.yaml'),
            (new YamlConfigFileGuard())->resolve($this->directory . '/sets/import.yaml')
        );
    }

    #[Test]
    public function resolveAcceptsRelativePathFromWorkingDirectory(): void
    {
        $workingDirectory = getcwd();
        chdir($this->directory);
        try {
            self::assertSame(
                realpath($this->directory . '/sets/import.yaml'),
                (new YamlConfigFileGuard())->resolve('sets/import.yaml')
            );
        } finally {
            chdir((string)$workingDirectory);
        }
    }

    public static function invalidPathDataProvider(): \Generator
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'ftp' => ['ftp://example.org/import.yaml'];
        yield 'http' => ['http://example.org/import.yaml'];
        yield 'php filter' => ['php://filter/resource=import.yaml'];
        yield 'phar' => ['phar:///tmp/archive.phar/import.yaml'];
        yield 'data' => ['data:text/plain,import: {}'];
        yield 'file scheme' => ['file:///import.yaml'];
        yield 'nul byte' => ["import.yaml\0.txt"];
        yield 'newline' => ["import\n.yaml"];
        yield 'dot dot' => ['sets/../../import.yaml'];
        yield 'dot dot backslash' => ['sets\\..\\import.yaml'];
    }

    #[Test]
    #[DataProvider('invalidPathDataProvider')]
    public function resolveRefusesInvalidPath(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_PATH_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($path);
    }

    #[Test]
    public function resolveRefusesDotDotSegmentInsideConfiguredDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_PATH_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/sets/../sets/import.yaml');
    }

    #[Test]
    public function resolveRefusesFileOutsideConfiguredDirectories(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->outsideDirectory . '/import.yaml');
    }

    #[Test]
    public function resolveRefusesSymbolicLinkToFileOutsideConfiguredDirectories(): void
    {
        symlink($this->outsideDirectory . '/import.yaml', $this->directory . '/link.yaml');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/link.yaml');
    }

    #[Test]
    public function resolveRefusesMissingFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/missing.yaml');
    }

    #[Test]
    public function resolveRefusesDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/sets');
    }

    #[Test]
    public function resolveRefusesFileWithoutConfiguredDirectories(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/sets/import.yaml');
    }

    #[Test]
    public function resolveRefusesFileIfDirectoriesAreNoArray(): void
    {
        // Extension::boot() loads YAML files only from an array of directories
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = $this->directory;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileGuard())->resolve($this->directory . '/sets/import.yaml');
    }

    #[Test]
    public function resolveRefusesDirectoryWithSamePrefix(): void
    {
        $guard = new YamlConfigFileGuard([$this->directory . '/se']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $guard->resolve($this->directory . '/sets/import.yaml');
    }

    #[Test]
    public function assertRunFromConsoleAcceptsArgvInput(): void
    {
        (new YamlConfigFileGuard())->assertRunFromConsole(new ArgvInput(['typo3', 'set']));
        (new YamlConfigFileGuard())->assertRunFromConsole(new StringInput('set'));

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function assertRunFromConsoleRefusesArrayInputOfTheScheduler(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileGuard::ERROR_NOT_RUN_FROM_CONSOLE);

        (new YamlConfigFileGuard())->assertRunFromConsole(new ArrayInput(['set' => 'foo', '--yaml-config' => 'import.yaml']));
    }

    #[Test]
    public function assertRunFromConsoleRefusesRequestsOutsideOfCli(): void
    {
        $isCli = Environment::isCli();
        $this->initializeEnvironment(false);
        try {
            (new YamlConfigFileGuard())->assertRunFromConsole(new ArgvInput(['typo3', 'set']));
            self::fail('The option must be refused outside of CLI.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(YamlConfigFileGuard::ERROR_NOT_RUN_FROM_CONSOLE, $exception->getCode());
        } finally {
            $this->initializeEnvironment($isCli);
        }
    }

    private function initializeEnvironment(bool $isCli): void
    {
        Environment::initialize(
            Environment::getContext(),
            $isCli,
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
    }
}
