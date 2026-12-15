<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Resource;

use CPSIT\T3importExport\Exception\InvalidArgumentException;
use CPSIT\T3importExport\Component\Finisher\ValidateXML as ValidateXMLFinisher;
use CPSIT\T3importExport\Component\PreProcessor\ValidateXML as ValidateXMLPreProcessor;
use CPSIT\T3importExport\Persistence\DataSourceCSV;
use CPSIT\T3importExport\Persistence\DataSourceXML;
use CPSIT\T3importExport\Resource\FileSourceGuard;
use CPSIT\T3importExport\Validation\Configuration\ResourcePathConfigurationValidator;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * URLs in the configuration of components are loaded only from allowed hosts.
 *
 * No network is used: a handler in the HTTP settings of TYPO3 answers every
 * request with the configured responses and records the requested URLs.
 */
class ConfiguredUrlTest extends FunctionalTestCase
{
    protected const ALLOWED_HOST = 'data.example.org';

    protected const CSV = "key,value\nfirst,one\n";

    protected const XML = '<?xml version="1.0"?><root><item><value>one</value></item></root>';

    protected const SCHEMA = '<?xml version="1.0"?><xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">'
        . '<xs:element name="a" type="xs:string"/></xs:schema>';

    /**
     * All characters are given: the defaults of `DataSourceCSV` are not valid
     * for `str_getcsv()` on this branch.
     */
    protected const CSV_CONFIGURATION = ['delimiter' => ',', 'enclosure' => '"', 'escape' => '\\'];

    protected array $testExtensionsToLoad = [
        'typo3conf/ext/t3import_export',
    ];

    /**
     * @var list<string>
     */
    protected static array $requestedUrls = [];

    /**
     * @var array<string, array{int, array<string, string>, string}> status, headers and body by URL
     */
    protected static array $responses = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$requestedUrls = [];
        self::$responses = [];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowedHosts'] = [self::ALLOWED_HOST];
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['t3import_export_test'] = self::class . '::handler';
    }

    public static function handler(callable $next): callable
    {
        return static function (RequestInterface $request, array $options): PromiseInterface {
            $url = (string)$request->getUri();
            self::$requestedUrls[] = $url;

            [$status, $headers, $body] = self::$responses[$url] ?? [404, [], ''];

            return Create::promiseFor(new Response($status, $headers, $body));
        };
    }

    /**
     * @return array<string, array{\Closure(string): mixed}>
     */
    public static function componentDataProvider(): array
    {
        return [
            'DataSourceCSV url' => [
                static fn(string $url): iterable => (new DataSourceCSV(new ResourcePathConfigurationValidator()))
                    ->getRecords(['url' => $url] + self::CSV_CONFIGURATION),
            ],
            'DataSourceXML url' => [
                static fn(string $url): iterable => (new DataSourceXML())
                    ->getRecords(['url' => $url, 'expression' => '//item']),
            ],
            'PreProcessor ValidateXML schema.url' => [
                static function (string $url): bool {
                    $record = ['uid' => 1, 'xml' => '<a>x</a>'];

                    return (new ValidateXMLPreProcessor())
                        ->process(['fields' => 'xml', 'schema' => ['url' => $url]], $record);
                },
            ],
            'Finisher ValidateXML url' => [
                static function (string $url): bool {
                    $records = [];
                    $result = [];

                    return (new ValidateXMLFinisher())->process(['url' => $url], $records, $result);
                },
            ],
        ];
    }

    /**
     * @test
     * @dataProvider componentDataProvider
     */
    public function urlOfOtherHostIsRefusedWithoutRequest(\Closure $load): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        try {
            $load('http://other.example.org/source');
        } finally {
            self::assertSame([], self::$requestedUrls);
        }
    }

    /**
     * @test
     * @dataProvider componentDataProvider
     */
    public function otherPortOfAllowedHostIsRefusedWithoutRequest(\Closure $load): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        try {
            $load('http://' . self::ALLOWED_HOST . ':8080/source');
        } finally {
            self::assertSame([], self::$requestedUrls);
        }
    }

    /**
     * @test
     * @dataProvider componentDataProvider
     */
    public function fileUrlIsRefused(\Closure $load): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 't3import_export');
        file_put_contents($file, self::CSV);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_URL_NOT_ALLOWED);

        try {
            $load('file://' . $file);
        } finally {
            unlink($file);
            self::assertSame([], self::$requestedUrls);
        }
    }

    /**
     * @test
     * @dataProvider componentDataProvider
     */
    public function redirectToOtherHostIsRefused(\Closure $load): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/source';
        self::$responses[$url] = [302, ['Location' => 'http://other.example.org/source'], ''];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionCode(FileSourceGuard::ERROR_HOST_NOT_ALLOWED);

        try {
            $load($url);
        } finally {
            self::assertSame([$url], self::$requestedUrls);
        }
    }

    /**
     * @test
     */
    public function dataSourceCsvLoadsUrlOfAllowedHost(): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/records.csv';
        self::$responses[$url] = [200, [], self::CSV];

        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords(['url' => $url] + self::CSV_CONFIGURATION);

        self::assertSame([['key' => 'first', 'value' => 'one']], $records);
        self::assertSame([$url], self::$requestedUrls);
    }

    /**
     * @test
     */
    public function dataSourceCsvFollowsRedirectToAllowedHost(): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/records.csv';
        $target = 'https://' . self::ALLOWED_HOST . '/moved.csv';
        self::$responses[$url] = [301, ['Location' => '/moved.csv'], ''];
        self::$responses[$target] = [200, [], self::CSV];

        $records = (new DataSourceCSV(new ResourcePathConfigurationValidator()))
            ->getRecords(['url' => $url] + self::CSV_CONFIGURATION);

        self::assertSame([['key' => 'first', 'value' => 'one']], $records);
        self::assertSame([$url, $target], self::$requestedUrls);
    }

    /**
     * @test
     */
    public function dataSourceXmlLoadsUrlOfAllowedHost(): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/records.xml';
        self::$responses[$url] = [200, [], self::XML];

        $records = (new DataSourceXML())->getRecords(['url' => $url, 'expression' => '//item']);

        self::assertSame([['value' => 'one']], $records);
        self::assertSame([$url], self::$requestedUrls);
    }

    /**
     * @test
     */
    public function validateXmlPreProcessorLoadsSchemaUrlOfAllowedHost(): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/schema.xsd';
        self::$responses[$url] = [200, [], self::SCHEMA];
        $configuration = ['fields' => 'xml', 'schema' => ['url' => $url]];
        $valid = ['uid' => 1, 'xml' => '<a>x</a>'];
        $invalid = ['uid' => 2, 'xml' => '<b>x</b>'];
        $subject = new ValidateXMLPreProcessor();

        self::assertTrue($subject->process($configuration, $valid));
        self::assertFalse($subject->process($configuration, $invalid));
        self::assertSame([$url, $url], self::$requestedUrls);
    }

    /**
     * @test
     */
    public function validateXmlFinisherLoadsUrlOfAllowedHost(): void
    {
        $url = 'https://' . self::ALLOWED_HOST . '/export.xml';
        self::$responses[$url] = [200, [], self::XML];
        $records = [];
        $result = [];

        self::assertTrue((new ValidateXMLFinisher())->process(['url' => $url], $records, $result));
        self::assertSame([$url], self::$requestedUrls);
    }
}
