<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Resource;

use CPSIT\ImportExportCore\Exception\MissingResourceException;
use CPSIT\ImportExportCore\Resource\HttpResourceLoader;
use CPSIT\T3importExport\Component\PreProcessor\GenerateFileResource;
use CPSIT\T3importExport\Resource\ResourceAccess;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * URLs are loaded with the HTTP client of TYPO3 through the services of the
 * container (`ResourceAccess`, `ResourceLoaderFactory`). The client gets a
 * mock handler, no request leaves the test.
 */
class HttpResourceLoaderTest extends FunctionalTestCase
{
    private const string ALLOWED_URL = 'https://data.example.org/courses.xml';

    private const string CONTENTS = '<courses/>';

    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => [
            't3import_export' => [
                'allowedHosts' => ['data.example.org'],
            ],
        ],
    ];

    /**
     * @var array<int, array{request: \Psr\Http\Message\RequestInterface}>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        $stack = HandlerStack::create(new MockHandler([new Response(200, [], self::CONTENTS)]));
        $stack->push(Middleware::history($this->requests));
        // read when the HTTP client of TYPO3 is created
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler'] = $stack;
    }

    #[Test]
    public function resourceAccessOfTheContainerLoadsUrlFromAllowedHost(): void
    {
        self::assertTrue($this->getContainer()->has(ResourceAccess::class), 'ResourceAccess is not a public service');
        $resourceAccess = GeneralUtility::makeInstance(ResourceAccess::class);
        self::assertSame($this->getContainer()->get(ResourceAccess::class), $resourceAccess);

        self::assertSame(self::CONTENTS, $resourceAccess->load(self::ALLOWED_URL));
        self::assertCount(1, $this->requests);
        self::assertSame(self::ALLOWED_URL, (string)$this->requests[0]['request']->getUri());
    }

    #[Test]
    public function resourceAccessWithoutLoaderLoadsUrlFromAllowedHost(): void
    {
        self::assertSame(self::CONTENTS, (new ResourceAccess())->load(self::ALLOWED_URL));
        self::assertCount(1, $this->requests);
        self::assertSame(self::ALLOWED_URL, (string)$this->requests[0]['request']->getUri());
    }

    #[Test]
    public function componentLoadsUrlFromAllowedHost(): void
    {
        $component = GeneralUtility::makeInstance(GenerateFileResource::class);

        self::assertSame(self::CONTENTS, $component->loadResource(['url' => self::ALLOWED_URL]));
    }

    #[Test]
    public function urlOfHostThatIsNotAllowedIsRejectedWithoutRequest(): void
    {
        $resourceAccess = GeneralUtility::makeInstance(ResourceAccess::class);

        try {
            $resourceAccess->load('https://other.example.org/courses.xml');
            self::fail('A URL of a host that is not allowed was loaded.');
        } catch (MissingResourceException $exception) {
            self::assertSame(HttpResourceLoader::ERROR_HOST_NOT_ALLOWED, $exception->getCode());
        }
        self::assertFalse($resourceAccess->isUrlAllowed('https://other.example.org/courses.xml'));
        self::assertTrue($resourceAccess->isUrlAllowed(self::ALLOWED_URL));
        self::assertSame([], $this->requests);
    }
}
