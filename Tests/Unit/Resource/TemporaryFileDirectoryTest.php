<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class TemporaryFileDirectoryTest extends TestCase
{
    protected TemporaryFileDirectory $subject;

    protected string $outsideDirectory = '';

    /**
     * @var string[]
     */
    protected array $files = [];

    protected function setUp(): void
    {
        $this->subject = new TemporaryFileDirectory();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_link($file) || is_file($file)) {
                unlink($file);
            }
        }
        if ($this->outsideDirectory !== '') {
            GeneralUtility::rmdir($this->outsideDirectory, true);
        }
        parent::tearDown();
    }

    protected function createFileInDirectory(string $content = 'content'): string
    {
        $file = $this->subject->create() . $this->subject->createFileName();
        file_put_contents($file, $content);
        $this->files[] = $file;

        return $file;
    }

    protected function createOutsideDirectory(): string
    {
        $this->outsideDirectory = sys_get_temp_dir() . '/' . uniqid('t3import-export-outside', true);
        mkdir($this->outsideDirectory);

        return $this->outsideDirectory;
    }

    /**
     * @test
     */
    public function getPathReturnsTransientDirectoryOfVarPath(): void
    {
        self::assertSame(Environment::getVarPath() . '/transient/t3import_export/', $this->subject->getPath());
    }

    /**
     * @test
     */
    public function getPathIsNotInPublicTypo3tempDirectory(): void
    {
        self::assertStringNotContainsString('tx_importexport_', $this->subject->getPath());
    }

    /**
     * @test
     */
    public function createCreatesDirectory(): void
    {
        $path = $this->subject->create();

        self::assertSame($this->subject->getPath(), $path);
        self::assertDirectoryExists($path);
    }

    /**
     * @test
     */
    public function createFileNameReturnsRandomNames(): void
    {
        $first = $this->subject->createFileName();
        $second = $this->subject->createFileName();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first);
        self::assertNotSame($first, $second);
    }

    /**
     * @test
     */
    public function resolveFileReturnsRealPathOfFileInDirectory(): void
    {
        $file = $this->createFileInDirectory();

        self::assertSame(realpath($file), $this->subject->resolveFile($file));
    }

    /**
     * @test
     */
    public function resolveFileAcceptsSplFileInfo(): void
    {
        $file = $this->createFileInDirectory();

        self::assertSame(realpath($file), $this->subject->resolveFile(new FileInfo($file)));
    }

    public function invalidPathDataProvider(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'array' => [['foo']],
            'php://output' => ['php://output'],
            'php://filter' => ['php://filter/resource=/etc/passwd'],
            'phar' => ['phar:///tmp/foo.phar/bar'],
            'file wrapper' => ['file:///etc/passwd'],
            'null byte' => ["/etc/passwd\0"],
            'line feed' => ["/etc/passwd\n"],
            'file outside' => ['/etc/passwd'],
            'missing file' => [Environment::getVarPath() . '/transient/t3import_export/missing-file'],
            'directory itself' => [Environment::getVarPath() . '/transient/t3import_export/'],
            'dot dot' => [Environment::getVarPath() . '/transient/t3import_export/../../../../../../../../etc/passwd'],
        ];
    }

    /**
     * @test
     * @dataProvider invalidPathDataProvider
     * @param mixed $path
     */
    public function resolveFileReturnsNullForPathOutsideOfDirectory($path): void
    {
        $this->subject->create();

        self::assertNull($this->subject->resolveFile($path));
    }

    /**
     * @test
     */
    public function resolveFileReturnsNullForFileOfOtherDirectory(): void
    {
        $directory = $this->createOutsideDirectory();
        file_put_contents($directory . '/file.txt', 'secret');

        self::assertNull($this->subject->resolveFile($directory . '/file.txt'));
    }

    /**
     * @test
     */
    public function resolveFileReturnsNullForSymbolicLinkToFileOfOtherDirectory(): void
    {
        $directory = $this->createOutsideDirectory();
        file_put_contents($directory . '/file.txt', 'secret');
        $link = $this->subject->create() . $this->subject->createFileName();
        symlink($directory . '/file.txt', $link);
        $this->files[] = $link;

        self::assertNull($this->subject->resolveFile($link));
    }

    /**
     * @test
     */
    public function resolveFileReturnsNullForFileInDirectoryWithSamePrefix(): void
    {
        $directory = rtrim($this->subject->getPath(), '/') . '-other/';
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . 'file.txt', 'secret');

        try {
            self::assertNull($this->subject->resolveFile($directory . 'file.txt'));
        } finally {
            GeneralUtility::rmdir($directory, true);
        }
    }
}
