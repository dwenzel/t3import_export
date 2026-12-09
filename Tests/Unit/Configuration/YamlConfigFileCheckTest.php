<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Configuration;

use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Configuration\YamlConfigFileCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StringInput;

#[CoversClass(YamlConfigFileCheck::class)]
class YamlConfigFileCheckTest extends TestCase
{
    private string $root;
    private string $allowed;
    private string $outside;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/t3ie-yaml-check-' . bin2hex(random_bytes(6));
        $this->allowed = $this->root . '/allowed';
        $this->outside = $this->root . '/outside';
        mkdir($this->allowed . '/sub', 0777, true);
        mkdir($this->outside, 0777, true);
        file_put_contents($this->allowed . '/tasks.yaml', "import: {}\n");
        file_put_contents($this->allowed . '/sub/more.yaml', "import: {}\n");
        file_put_contents($this->outside . '/tasks.yaml', "import: {}\n");
        // a directory whose name starts like the allowed one
        mkdir($this->root . '/allowed-other', 0777, true);
        file_put_contents($this->root . '/allowed-other/tasks.yaml', "import: {}\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    private function subject(): YamlConfigFileCheck
    {
        return new YamlConfigFileCheck([$this->allowed]);
    }

    #[Test]
    public function fileInAnAllowedDirectoryIsResolvedToItsRealPath(): void
    {
        self::assertSame(realpath($this->allowed . '/tasks.yaml'), $this->subject()->resolvePath($this->allowed . '/tasks.yaml'));
    }

    #[Test]
    public function fileInASubdirectoryIsAllowed(): void
    {
        self::assertSame(realpath($this->allowed . '/sub/more.yaml'), $this->subject()->resolvePath($this->allowed . '/sub/more.yaml'));
    }

    #[Test]
    public function relativePathIsRelativeToTheWorkingDirectory(): void
    {
        $workingDirectory = getcwd();
        self::assertIsString($workingDirectory);
        chdir($this->allowed);
        try {
            $path = $this->subject()->resolvePath('sub/more.yaml');
        } finally {
            chdir($workingDirectory);
        }

        self::assertSame(realpath($this->allowed . '/sub/more.yaml'), $path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathsThatAreNotAllowedDataProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'ftp' => ['ftp://example.org/tasks.yaml'];
        yield 'http' => ['http://example.org/tasks.yaml'];
        yield 'file wrapper' => ['file:///var/www/config/tasks.yaml'];
        yield 'php filter' => ['php://filter/resource=/var/www/config/tasks.yaml'];
        yield 'phar' => ['phar:///tmp/archive.phar/tasks.yaml'];
        yield 'data' => ['data:text/plain;base64,aW1wb3J0OiB7fQ=='];
        yield 'EXT path' => ['EXT:t3import_export/Configuration/ImportExport/tasks.yaml'];
        yield 'dot dot' => ['../tasks.yaml'];
        yield 'dot dot inside' => ['/var/www/config/../tasks.yaml'];
        yield 'dot dot with backslash' => ['config\\..\\tasks.yaml'];
        yield 'null byte' => ["tasks.yaml\0.txt"];
    }

    #[Test]
    #[DataProvider('pathsThatAreNotAllowedDataProvider')]
    public function pathIsNotAllowed(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_PATH_NOT_ALLOWED);

        $this->subject()->resolvePath($path);
    }

    #[Test]
    public function pathWithDotDotIntoTheAllowedDirectoryIsNotAllowed(): void
    {
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_PATH_NOT_ALLOWED);

        $this->subject()->resolvePath($this->allowed . '/sub/../tasks.yaml');
    }

    #[Test]
    public function missingFileIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_FILE_NOT_FOUND);

        $this->subject()->resolvePath($this->allowed . '/missing.yaml');
    }

    #[Test]
    public function directoryIsNotAFile(): void
    {
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_FILE_NOT_FOUND);

        $this->subject()->resolvePath($this->allowed . '/sub');
    }

    #[Test]
    public function fileOutsideOfTheAllowedDirectoriesIsNotAllowed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject()->resolvePath($this->outside . '/tasks.yaml');
    }

    #[Test]
    public function directoryWithTheSamePrefixIsNotAllowed(): void
    {
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject()->resolvePath($this->root . '/allowed-other/tasks.yaml');
    }

    #[Test]
    public function symbolicLinkOutOfTheAllowedDirectoryIsNotAllowed(): void
    {
        symlink($this->outside . '/tasks.yaml', $this->allowed . '/link.yaml');
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject()->resolvePath($this->allowed . '/link.yaml');
    }

    #[Test]
    public function allowedDirectoryMayBeASymbolicLink(): void
    {
        symlink($this->allowed, $this->root . '/linked');
        $subject = new YamlConfigFileCheck([$this->root . '/linked']);

        self::assertSame(realpath($this->allowed . '/tasks.yaml'), $subject->resolvePath($this->root . '/linked/tasks.yaml'));
    }

    #[Test]
    public function withoutAllowedDirectoriesNoFileIsAllowed(): void
    {
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileCheck([]))->resolvePath($this->allowed . '/tasks.yaml');
    }

    #[Test]
    public function argvInputOfTheCommandLineIsAccepted(): void
    {
        self::assertSame(
            realpath($this->allowed . '/tasks.yaml'),
            $this->subject()->resolve(new ArgvInput(['typo3', 'some:command']), $this->allowed . '/tasks.yaml')
        );
    }

    /**
     * @return iterable<string, array{InputInterface|null}>
     */
    public static function inputsOfOtherCodeDataProvider(): iterable
    {
        // the scheduler task "Execute console commands" passes an ArrayInput
        yield 'ArrayInput' => [new ArrayInput([])];
        yield 'StringInput' => [new StringInput('')];
        yield 'subclass of ArgvInput' => [new class (['typo3']) extends ArgvInput {}];
        yield 'no input' => [null];
    }

    #[Test]
    #[DataProvider('inputsOfOtherCodeDataProvider')]
    public function inputOfOtherCodeIsRefused(?InputInterface $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_NOT_COMMAND_LINE);

        $this->subject()->resolve($input, $this->allowed . '/tasks.yaml');
    }

    #[Test]
    public function configuredDirectoriesAreEmptyWithoutValidConfiguration(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = 'EXT:t3import_export/Configuration/ImportExport';
        self::assertSame([], YamlConfigFileCheck::configuredDirectories());

        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['yamlConfigurationDirectories'] = [];
        self::assertSame([], YamlConfigFileCheck::configuredDirectories());
    }

    #[Test]
    public function rootOfTheFileSystemIsNoAllowedDirectory(): void
    {
        $this->expectExceptionCode(YamlConfigFileCheck::ERROR_DIRECTORY_NOT_ALLOWED);

        (new YamlConfigFileCheck(['/']))->resolvePath($this->allowed . '/tasks.yaml');
    }
}
