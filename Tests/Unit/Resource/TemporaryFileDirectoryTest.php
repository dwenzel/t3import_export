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
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_link($file) || is_file($file)) {
                unlink($file);
            } elseif (is_dir($file)) {
                GeneralUtility::rmdir($file, true);
            }
        }
    }

    #[Test]
    public function getPathIsInTheVarDirectory(): void
    {
        self::assertSame(Environment::getVarPath() . '/transient/t3import_export/', $this->subject->getPath());
    }

    #[Test]
    public function createCreatesTheDirectory(): void
    {
        self::assertDirectoryExists($this->subject->create());
    }

    #[Test]
    public function createFileNameReturnsRandomNames(): void
    {
        $name = $this->subject->createFileName();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $name);
        self::assertNotSame($name, $this->subject->createFileName());
    }

    #[Test]
    public function resolveFileReturnsRealPathOfFileInTheDirectory(): void
    {
        $file = $this->subject->create() . $this->subject->createFileName();
        file_put_contents($file, 'foo');
        $this->files[] = $file;

        self::assertSame(realpath($file), $this->subject->resolveFile($file));
        self::assertSame(realpath($file), $this->subject->resolveFile(new \SplFileInfo($file)));
    }

    public static function invalidPathDataProvider(): \Generator
    {
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'array' => [[]];
        yield 'nul byte' => ["foo\0bar"];
        yield 'php stream' => ['php://output'];
        yield 'file scheme' => ['file://' . __FILE__];
        yield 'outside' => [__FILE__];
        yield 'missing' => ['/missing/file'];
    }

    #[Test]
    #[DataProvider('invalidPathDataProvider')]
    public function resolveFileReturnsNullForInvalidPath(mixed $path): void
    {
        self::assertNull($this->subject->resolveFile($path));
    }

    #[Test]
    public function resolveFileReturnsNullForDirectory(): void
    {
        $directory = $this->subject->create() . 'directory-' . $this->subject->createFileName();
        GeneralUtility::mkdir_deep($directory);
        $this->files[] = $directory;

        self::assertNull($this->subject->resolveFile($directory));
    }

    #[Test]
    public function resolveFileReturnsNullForSymbolicLinkToFileOutside(): void
    {
        $link = $this->subject->create() . $this->subject->createFileName();
        symlink(__FILE__, $link);
        $this->files[] = $link;

        self::assertNull($this->subject->resolveFile($link));
    }

    #[Test]
    public function resolveFileReturnsNullForDirectoryWithSamePrefix(): void
    {
        $directory = rtrim($this->subject->getPath(), '/') . '-other';
        GeneralUtility::mkdir_deep($directory);
        $this->files[] = $directory;
        file_put_contents($directory . '/file', 'foo');

        self::assertNull($this->subject->resolveFile($directory . '/file'));
    }
}
