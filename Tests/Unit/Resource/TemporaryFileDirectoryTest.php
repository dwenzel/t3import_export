<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[CoversClass(TemporaryFileDirectory::class)]
class TemporaryFileDirectoryTest extends TestCase
{
    private TemporaryFileDirectory $subject;

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        $this->subject = new TemporaryFileDirectory();
        GeneralUtility::mkdir_deep($this->subject->getPath());
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_link($file) || is_file($file)) {
                unlink($file);
            } elseif (is_dir($file)) {
                rmdir($file);
            }
        }
    }

    private function createFile(string $path, string $content = 'content'): string
    {
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    #[Test]
    public function pathIsBelowTheVarDirectory(): void
    {
        self::assertSame(Environment::getVarPath() . '/transient/t3import_export/', $this->subject->getPath());
    }

    #[Test]
    public function fileNamesAreRandom(): void
    {
        $name = $this->subject->createFileName();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $name);
        self::assertNotSame($name, $this->subject->createFileName());
    }

    #[Test]
    public function fileInTheDirectoryIsResolved(): void
    {
        $file = $this->createFile($this->subject->getPath() . 'test-' . bin2hex(random_bytes(4)));

        self::assertSame(realpath($file), $this->subject->resolveFile($file));
        self::assertSame(realpath($file), $this->subject->resolveFile(new \SplFileInfo($file)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPathDataProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'no string' => [42];
        yield 'null byte' => ["file\0name"];
        yield 'control character' => ["file\nname"];
        yield 'stream wrapper' => ['php://output'];
        yield 'file wrapper' => ['file:///var/www/export.xml'];
        yield 'missing file' => ['/missing/file'];
    }

    #[Test]
    #[DataProvider('invalidPathDataProvider')]
    public function invalidPathIsNotResolved(mixed $path): void
    {
        self::assertNull($this->subject->resolveFile($path));
    }

    #[Test]
    public function fileOutsideOfTheDirectoryIsNotResolved(): void
    {
        $file = $this->createFile((string)tempnam(sys_get_temp_dir(), 't3ie_tmp_'));

        self::assertNull($this->subject->resolveFile($file));
    }

    #[Test]
    public function symbolicLinkOutOfTheDirectoryIsNotResolved(): void
    {
        $target = $this->createFile((string)tempnam(sys_get_temp_dir(), 't3ie_tmp_'));
        $link = $this->subject->getPath() . 'link-' . bin2hex(random_bytes(4));
        symlink($target, $link);
        $this->files[] = $link;

        self::assertNull($this->subject->resolveFile($link));
    }

    #[Test]
    public function directoryIsNotResolved(): void
    {
        $directory = $this->subject->getPath() . 'dir-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $this->files[] = $directory;

        self::assertNull($this->subject->resolveFile($directory));
    }

    #[Test]
    public function directoryWithTheSamePrefixIsNotResolved(): void
    {
        $directory = rtrim($this->subject->getPath(), '/') . '-other';
        GeneralUtility::mkdir_deep($directory);
        $file = $this->createFile($directory . '/file');
        $this->files[] = $directory;

        self::assertNull($this->subject->resolveFile($file));
    }
}
