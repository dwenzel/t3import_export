<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Persistence;

use CPSIT\T3importExport\Domain\Model\DataStream;
use CPSIT\T3importExport\Domain\Model\Dto\FileInfo;
use CPSIT\T3importExport\Domain\Model\TaskResult;
use CPSIT\T3importExport\Persistence\DataTargetFileStream;
use CPSIT\T3importExport\Resource\TemporaryFileDirectory;
use CPSIT\T3importExport\Persistence\DataTargetXMLStream;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;

/**
 * Without `output = file`, the document is written to the output only on the
 * command line. In other requests it is written into a temporary file, as with
 * `output = file`.
 *
 * @coversDefaultClass \CPSIT\T3importExport\Persistence\DataTargetXMLStream
 */
class DataTargetXMLStreamOutputTest extends TestCase
{
    protected const DOCUMENT = '<?xml version="1.0" encoding="UTF-8"?><rows><row>a</row><row>b</row></rows>';

    /**
     * @var list<string>
     */
    protected array $createdFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    protected function createSubject(bool $cli): DataTargetXMLStream
    {
        $persistenceManager = $this->createMock(PersistenceManagerInterface::class);

        return new class (null, $persistenceManager, $cli) extends DataTargetXMLStream {
            public function __construct($repository, $persistenceManager, public bool $cli)
            {
                parent::__construct($repository, $persistenceManager);
            }

            public function getTempFile(): ?string
            {
                return $this->tempFile;
            }

            protected function isCli(): bool
            {
                return $this->cli;
            }
        };
    }

    /**
     * Persists two records and returns the output
     */
    protected function export(DataTargetXMLStream $subject, array $configuration, TaskResult $result): string
    {
        ob_start();
        try {
            foreach (['<row>a</row>', '<row>b</row>'] as $buffer) {
                $stream = new DataStream();
                $stream->setStreamBuffer($buffer);
                $subject->persist($stream, $configuration);
                $result->add($stream);
                if ($subject->getTempFile() !== 'php://output') {
                    $this->createdFiles[] = (string)$subject->getTempFile();
                }
            }
            $subject->persistAll($result, $configuration);
        } finally {
            $output = (string)ob_get_clean();
        }

        return $output;
    }

    /**
     * @return array<string, array{array}>
     */
    public function webRequestConfigurationDataProvider(): array
    {
        return [
            'no output option' => [[]],
            'output direct' => [['output' => 'direct']],
            'output file' => [['output' => 'file']],
        ];
    }

    /**
     * @test
     * @dataProvider webRequestConfigurationDataProvider
     */
    public function persistWritesTemporaryFileOutsideOfCommandLine(array $configuration): void
    {
        $subject = $this->createSubject(false);
        $result = new TaskResult();

        $output = $this->export($subject, $configuration, $result);

        self::assertSame('', $output);
        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        self::assertStringStartsWith((new TemporaryFileDirectory())->getPath(), $fileInfo->getPathname());
        self::assertSame(self::DOCUMENT, file_get_contents($fileInfo->getPathname()));
    }

    /**
     * @test
     */
    public function persistWritesDocumentToOutputOnCommandLine(): void
    {
        $subject = $this->createSubject(true);
        $result = new TaskResult();

        $output = $this->export($subject, [], $result);

        self::assertSame(self::DOCUMENT, $output);
        self::assertSame('php://output', $subject->getTempFile());
        self::assertNull($result->getInfo());
    }

    /**
     * @test
     */
    public function persistAllDeletesTemporaryFileOfWebRequestWithoutRecords(): void
    {
        $subject = $this->createSubject(false);
        $stream = new DataStream();
        $stream->setStreamBuffer('<row>a</row>');
        $subject->persist($stream, []);
        $tempFile = (string)$subject->getTempFile();
        $this->createdFiles[] = $tempFile;
        self::assertFileExists($tempFile);
        $result = new TaskResult();

        $subject->persistAll($result, []);

        self::assertFileDoesNotExist($tempFile);
        self::assertNull($result->getInfo());
    }

    /**
     * @test
     */
    public function persistAllKeepsTemporaryFileWithOutputFileWithoutRecords(): void
    {
        $subject = $this->createSubject(false);
        $stream = new DataStream();
        $stream->setStreamBuffer('<row>a</row>');
        $subject->persist($stream, ['output' => 'file']);
        $tempFile = (string)$subject->getTempFile();
        $this->createdFiles[] = $tempFile;

        $subject->persistAll(new TaskResult(), ['output' => 'file']);

        self::assertFileExists($tempFile);
    }

    /**
     * @test
     */
    public function persistWritesTemporaryFileWithOutputFileOnCommandLine(): void
    {
        $subject = $this->createSubject(true);
        $result = new TaskResult();

        $output = $this->export($subject, ['output' => 'file'], $result);

        self::assertSame('', $output);
        $fileInfo = $result->getInfo();
        self::assertInstanceOf(FileInfo::class, $fileInfo);
        self::assertSame(self::DOCUMENT, file_get_contents($fileInfo->getPathname()));
    }
}
