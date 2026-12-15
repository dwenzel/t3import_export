<?php

declare(strict_types=1);
namespace CPSIT\T3importExport\Tests\Unit;

use CPSIT\ImportExportCore\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use CPSIT\T3importExport\Resource\ResourceTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Concrete class for testing ResourceTrait
 */
class ResourceTraitTestClass
{
    use ResourceTrait;
}

/**
 * Class ResourceTraitTest
 */
class ResourceTraitTest extends TestCase
{
    protected ResourceTraitTestClass $subject;

    /**
     * Temporary directory with the allowed directory `allowed/` and the directory `outside/`
     */
    protected string $directory = '';

    protected function setUp(): void
    {
        $this->subject = new ResourceTraitTestClass();
        $this->directory = sys_get_temp_dir() . '/' . uniqid('t3import-export-resource', true);
        mkdir($this->directory . '/allowed', 0777, true);
        mkdir($this->directory . '/outside', 0777, true);
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org'];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories'] = [$this->directory . '/allowed'];
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        GeneralUtility::rmdir($this->directory, true);
        unset(
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'],
            $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['fileSourceDirectories']
        );
        parent::tearDown();
    }

    #[Test]
    public function loadResourceReturnsNullForEmptyConfiguration(): void
    {
        $result = $this->subject->loadResource([]);
        $this->assertNull($result);
    }

    #[Test]
    public function loadResourceReturnsNullForNonExistentFile(): void
    {
        $configuration = ['file' => $this->directory . '/allowed/nonexistent.txt'];
        $result = $this->subject->loadResource($configuration);
        $this->assertNull($result);
    }

    protected function requestFactory(): RequestFactory&MockObject
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        GeneralUtility::addInstance(RequestFactory::class, $requestFactory);

        return $requestFactory;
    }

    #[Test]
    public function loadResourceLoadsUrlOfAllowedHost(): void
    {
        $response = new Response();
        $response->getBody()->write('content');
        $response->getBody()->rewind();
        $this->requestFactory()->expects(self::once())
            ->method('request')
            ->with('https://data.example.org/source.csv', 'GET', self::callback(
                static fn(array $options): bool => $options['allow_redirects'] === false
            ))
            ->willReturn($response);

        self::assertSame('content', $this->subject->loadResource(['url' => 'https://data.example.org/source.csv']));
    }

    #[Test]
    public function loadResourceReturnsNullIfUrlCannotBeLoaded(): void
    {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturn(new Response('php://temp', 404));
        GeneralUtility::addInstance(RequestFactory::class, $requestFactory);

        self::assertNull($this->subject->loadResource(['url' => 'https://data.example.org/source.csv']));
    }

    #[Test]
    public function loadResourceRejectsUrlOfOtherHostWithoutRequest(): void
    {
        $this->requestFactory()->expects(self::never())->method('request');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        $this->subject->loadResource(['url' => 'http://other.example.org/source.csv']);
    }

    #[Test]
    public function loadResourceRejectsOtherSchemes(): void
    {
        $this->requestFactory()->expects(self::never())->method('request');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_URL_NOT_ALLOWED);

        $this->subject->loadResource(['file' => 'file:///tmp/source.csv']);
    }

    #[Test]
    public function loadResourceRejectsRedirectToOtherHost(): void
    {
        $this->requestFactory()->expects(self::once())
            ->method('request')
            ->willReturn(new Response('php://temp', 302, ['Location' => 'http://other.example.org/source.csv']));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        $this->subject->loadResource(['url' => 'https://data.example.org/source.csv']);
    }

    #[Test]
    public function loadResourceReadsFileOfAllowedDirectory(): void
    {
        file_put_contents($this->directory . '/allowed/source.csv', 'content');

        self::assertSame('content', $this->subject->loadResource(['file' => $this->directory . '/allowed/source.csv']));
    }

    #[Test]
    public function loadResourceRejectsFileOutsideOfAllowedDirectories(): void
    {
        file_put_contents($this->directory . '/outside/settings.php', 'content');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject->loadResource(['file' => $this->directory . '/outside/settings.php']);
    }

    #[Test]
    public function loadResourceRejectsMissingFileOutsideOfAllowedDirectories(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject->loadResource(['file' => $this->directory . '/outside/missing.txt']);
    }

    #[Test]
    public function loadResourceRejectsRelativePathOutsideOfAllowedDirectories(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject->loadResource(['file' => 'typo3conf/system/settings.php']);
    }

    #[Test]
    public function loadResourceRejectsDotDotSegments(): void
    {
        file_put_contents($this->directory . '/outside/.env', 'content');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_PATH_NOT_ALLOWED);

        $this->subject->loadResource(['file' => $this->directory . '/allowed/../outside/.env']);
    }

    #[Test]
    public function loadResourceRejectsSymbolicLinkToFileOutsideOfAllowedDirectories(): void
    {
        file_put_contents($this->directory . '/outside/.env', 'content');
        symlink($this->directory . '/outside/.env', $this->directory . '/allowed/link.csv');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_DIRECTORY_NOT_ALLOWED);

        $this->subject->loadResource(['file' => $this->directory . '/allowed/link.csv']);
    }
}
