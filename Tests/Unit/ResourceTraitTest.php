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

    protected function setUp(): void
    {
        $this->subject = new ResourceTraitTestClass();
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org'];
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']);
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
        $configuration = ['file' => 'nonexistent/file.txt'];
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
}
