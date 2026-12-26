<?php

namespace Helge\Tests;

use Helge\Client\RdapClientInterface;
use Helge\Client\WhoisClientInterface;
use Helge\Loader\JsonLoader;
use Helge\Loader\RdapBootstrapLoader;
use Helge\Service\DomainAvailability;
use PHPUnit\Framework\TestCase;

class RdapDomainAvailabilityTest extends TestCase
{
    private function fakeRdapClient(int $statusCode, ?string &$capturedEndpoint = null, ?string &$capturedDomain = null): RdapClientInterface
    {
        return new class($statusCode, $capturedEndpoint, $capturedDomain) implements RdapClientInterface {
            private int $statusCode;
            private $capturedEndpoint;
            private $capturedDomain;

            public function __construct(int $statusCode, &$capturedEndpoint, &$capturedDomain)
            {
                $this->statusCode = $statusCode;
                $this->capturedEndpoint = &$capturedEndpoint;
                $this->capturedDomain = &$capturedDomain;
            }

            public function query(string $endpoint, string $domain): int
            {
                $this->capturedEndpoint = $endpoint;
                $this->capturedDomain = $domain;
                return $this->statusCode;
            }

            public function getResponse(): ?string
            {
                return null;
            }

            public function getStatusCode(): ?int
            {
                return $this->statusCode;
            }
        };
    }

    private function fakeWhoisClient(string $response, bool &$called): WhoisClientInterface
    {
        return new class($response, $called) implements WhoisClientInterface {
            private string $server = '';
            private int $port = 43;
            private string $response;
            private $called;

            public function __construct(string $response, bool &$called)
            {
                $this->response = $response;
                $this->called = &$called;
            }

            public function setServer($server) { $this->server = $server; }
            public function getServer() { return $this->server; }
            public function setPort($port) { $this->port = $port; }
            public function getPort() { return $this->port; }
            public function query($domainName) { $this->called = true; return true; }
            public function getResponse() { return $this->response; }
        };
    }

    public function testRdap404MeansAvailable()
    {
        $whoisCalled = false;
        $endpoint = null;
        $domain = null;

        $service = DomainAvailability::withRdap(
            $this->fakeRdapClient(404, $endpoint, $domain),
            new RdapBootstrapLoader(),
            $this->fakeWhoisClient('', $whoisCalled),
            new JsonLoader('src/data/servers.json')
        );

        $this->assertTrue($service->isAvailable('example.dev'));
        $this->assertFalse($whoisCalled);
        $this->assertSame('example.dev', $domain);
        $this->assertStringContainsString('rdap', $endpoint);
    }

    public function testRdap200MeansTaken()
    {
        $whoisCalled = false;

        $service = DomainAvailability::withRdap(
            $this->fakeRdapClient(200),
            new RdapBootstrapLoader(),
            $this->fakeWhoisClient('', $whoisCalled),
            new JsonLoader('src/data/servers.json')
        );

        $this->assertFalse($service->isAvailable('google.dev'));
        $this->assertFalse($whoisCalled);
    }

    public function testRdap429ThrowsRateLimitException()
    {
        $whoisCalled = false;

        $service = DomainAvailability::withRdap(
            $this->fakeRdapClient(429),
            new RdapBootstrapLoader(),
            $this->fakeWhoisClient('', $whoisCalled),
            new JsonLoader('src/data/servers.json')
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('RDAP rate limit exceeded');

        $service->isAvailable('example.dev');
    }

    public function testMultiLevelTldUsesTopLevelRdapEndpoint()
    {
        $whoisCalled = false;
        $endpoint = null;
        $domain = null;

        $service = DomainAvailability::withRdap(
            $this->fakeRdapClient(404, $endpoint, $domain),
            new RdapBootstrapLoader(),
            $this->fakeWhoisClient('', $whoisCalled),
            new JsonLoader('src/data/servers.json')
        );

        $this->assertTrue($service->isAvailable('sub.example.co.uk'));
        $this->assertSame('example.co.uk', $domain);
        $this->assertStringContainsString('nominet.uk', $endpoint);
        $this->assertFalse($whoisCalled);
    }

    public function testFallsBackToWhoisWhenTldNotInRdap()
    {
        $whoisCalled = false;

        $service = DomainAvailability::withRdap(
            $this->fakeRdapClient(200),
            new RdapBootstrapLoader(),
            $this->fakeWhoisClient('Status: free', $whoisCalled),
            new JsonLoader('src/data/servers.json')
        );

        // .de is not in IANA RDAP bootstrap, so it should fall back to WHOIS
        $this->assertTrue($service->isAvailable('example.de'));
        $this->assertTrue($whoisCalled);
    }

    public function testSupportedTldsIncludesRdapAndWhois()
    {
        $service = DomainAvailability::withRdap();
        $tlds = $service->supportedTlds();

        $this->assertGreaterThan(1200, count($tlds));
        $this->assertContains('dev', $tlds);
        $this->assertContains('ai', $tlds);
        $this->assertContains('de', $tlds);
    }

    public function testLiveRdapLookup()
    {
        $service = DomainAvailability::withRdap();

        $this->assertFalse($service->isAvailable('google.dev'));
        $this->assertTrue($service->isAvailable('helge-sverre-domain-availability-9942.dev'));
    }
}
