<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Resource;

use CPSIT\T3importExport\Resource\AllowedHosts;
use CPSIT\T3importExport\Resource\AllowedHostsClient;
use CPSIT\T3importExport\Resource\HostNotAllowedException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\Request;

class AllowedHostsClientTest extends TestCase
{
    #[Test]
    public function sendRequestPassesRequestToAllowedHostToClient(): void
    {
        $request = new Request('https://example.com/feed.xml');
        $response = $this->createStub(ResponseInterface::class);
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->once())->method('sendRequest')->with($request)->willReturn($response);

        $subject = new AllowedHostsClient($client, new AllowedHosts(['example.com']));

        self::assertSame($response, $subject->sendRequest($request));
    }

    #[Test]
    public function sendRequestRefusesRequestToHostThatIsNotAllowed(): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->never())->method('sendRequest');

        $subject = new AllowedHostsClient($client, new AllowedHosts(['example.com']));

        $this->expectException(HostNotAllowedException::class);
        $this->expectExceptionCode(HostNotAllowedException::ERROR_HOST_NOT_ALLOWED);
        $this->expectExceptionMessage('The request to "https://example.org/feed.xml" is not sent');

        $subject->sendRequest(new Request('https://example.org/feed.xml'));
    }

    #[Test]
    public function sendRequestRefusesRequestToPortThatIsNotAllowed(): void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects($this->never())->method('sendRequest');

        $subject = new AllowedHostsClient($client, new AllowedHosts(['example.com']));

        $this->expectException(HostNotAllowedException::class);

        $subject->sendRequest(new Request('https://example.com:8443/feed.xml'));
    }
}
