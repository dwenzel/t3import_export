<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\ImportExportCore\Exception\MissingResourceException;
use CPSIT\ImportExportCore\Resource\HttpResourceLoader;
use CPSIT\T3importExport\Resource\ResourceLoaderFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

#[CoversClass(ResourceLoaderFactory::class)]
class ResourceLoaderFactoryTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $configuration = [];

    protected function setUp(): void
    {
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
    }

    #[Test]
    public function createdLoaderRefusesUrlsWithoutAllowedHosts(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts']);
        $subject = new ResourceLoaderFactory(
            $this->createStub(ClientInterface::class),
            $this->createStub(RequestFactory::class)
        );

        self::assertFalse($subject->createHttpResourceLoader()->isHostAllowed('https://example.org/news.csv'));
    }

    #[Test]
    public function createdLoaderLoadsUrlOfAllowedHostAndPort(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org:8443'];
        $requestedUrls = [];
        $subject = new ResourceLoaderFactory(
            $this->createClient([new Response(200, [], 'id')], $requestedUrls),
            $this->createRequestFactory()
        );

        self::assertSame('id', $subject->createHttpResourceLoader()->open('https://data.example.org:8443/news.csv')->getContents());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function allowedUrlDataProvider(): iterable
    {
        yield 'host, default port' => [['data.example.org'], 'https://data.example.org/news.csv'];
        yield 'host with port' => [['data.example.org:8443'], 'https://data.example.org:8443/news.csv'];
        yield 'host with port, upper case and trailing dot' => [['Data.Example.org.:8443'], 'https://data.example.org:8443/news.csv'];
        yield 'subdomains with port' => [['*.example.org:8080'], 'http://data.example.org:8080/news.csv'];
        yield 'IPv6 address with port' => [['[::1]:8080'], 'http://[::1]:8080/news.csv'];
        yield 'all hosts and ports' => [['*'], 'https://data.example.org:8443/news.csv'];
    }

    /**
     * @param list<string> $allowedHosts
     */
    #[Test]
    #[DataProvider('allowedUrlDataProvider')]
    public function createdLoaderLoadsUrlOfAllowedEntry(array $allowedHosts, string $url): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = $allowedHosts;
        $requestedUrls = [];
        $subject = new ResourceLoaderFactory(
            $this->createClient([new Response(200, [], 'id')], $requestedUrls),
            $this->createRequestFactory()
        );

        self::assertSame('id', $subject->createHttpResourceLoader()->open($url)->getContents());
        self::assertSame([$url], $requestedUrls);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedUrlDataProvider(): iterable
    {
        yield 'host, other port' => [['data.example.org'], 'https://data.example.org:8443/news.csv'];
        yield 'host, port of the other scheme' => [['data.example.org'], 'https://data.example.org:80/news.csv'];
        yield 'host with port, default port' => [['data.example.org:8443'], 'https://data.example.org/news.csv'];
        yield 'host with port, other port' => [['data.example.org:8443'], 'https://data.example.org:9443/news.csv'];
        yield 'subdomains, other port' => [['*.example.org'], 'https://data.example.org:8443/news.csv'];
        yield 'subdomains with port, default port' => [['*.example.org:8080'], 'http://data.example.org/news.csv'];
        yield 'subdomains with port, other port' => [['*.example.org:8080'], 'http://data.example.org:8081/news.csv'];
        yield 'IPv6 address, other port' => [['[::1]'], 'http://[::1]:8080/news.csv'];
        yield 'other host with allowed port' => [['data.example.org:8443'], 'https://other.example.org:8443/news.csv'];
        yield 'malformed entry with trailing dot after port' => [['a.org:80.'], 'http://a.org:80/news.csv'];
    }

    /**
     * @param list<string> $allowedHosts
     */
    #[Test]
    #[DataProvider('refusedUrlDataProvider')]
    public function createdLoaderDoesNotRequestUrlOfAnotherHostOrPort(array $allowedHosts, string $url): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = $allowedHosts;
        $requestedUrls = [];
        $subject = new ResourceLoaderFactory($this->createClient([], $requestedUrls), $this->createRequestFactory());
        $loader = $subject->createHttpResourceLoader();

        self::assertFalse($loader->isHostAllowed($url));
        try {
            $loader->open($url);
            self::fail('The URL is loaded.');
        } catch (MissingResourceException $exception) {
            self::assertSame(HttpResourceLoader::ERROR_HOST_NOT_ALLOWED, $exception->getCode());
        }
        self::assertSame([], $requestedUrls);
    }

    #[Test]
    public function createdLoaderDoesNotFollowRedirectToAnotherPort(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org'];
        $requestedUrls = [];
        $subject = new ResourceLoaderFactory(
            $this->createClient([new Response(302, ['Location' => 'https://data.example.org:8443/news.csv'])], $requestedUrls),
            $this->createRequestFactory()
        );

        try {
            $subject->createHttpResourceLoader()->open('https://data.example.org/news.csv');
            self::fail('The redirect is followed.');
        } catch (MissingResourceException $exception) {
            self::assertSame(HttpResourceLoader::ERROR_HOST_NOT_ALLOWED, $exception->getCode());
        }
        self::assertSame(['https://data.example.org/news.csv'], $requestedUrls);
    }

    #[Test]
    public function createdLoaderFollowsRedirectToAllowedPort(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = ['data.example.org', '*.example.org:8443'];
        $requestedUrls = [];
        $subject = new ResourceLoaderFactory(
            $this->createClient(
                [new Response(302, ['Location' => 'https://files.example.org:8443/news.csv']), new Response(200, [], 'id')],
                $requestedUrls
            ),
            $this->createRequestFactory()
        );

        self::assertSame('id', $subject->createHttpResourceLoader()->open('https://data.example.org/news.csv')->getContents());
        self::assertSame(['https://data.example.org/news.csv', 'https://files.example.org:8443/news.csv'], $requestedUrls);
    }

    /**
     * @param list<ResponseInterface> $responses
     * @param list<string> $requestedUrls
     */
    private function createClient(array $responses, array &$requestedUrls): ClientInterface
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('sendRequest')->willReturnCallback(
            static function (RequestInterface $request) use (&$responses, &$requestedUrls): ResponseInterface {
                $requestedUrls[] = (string)$request->getUri();

                return array_shift($responses) ?? throw new \LogicException('unexpected request');
            }
        );

        return $client;
    }

    private function createRequestFactory(): RequestFactory
    {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('createRequest')->willReturnCallback(
            static fn(string $method, $uri): Request => new Request($method, $uri)
        );

        return $requestFactory;
    }
}
