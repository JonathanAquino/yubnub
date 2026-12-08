<?php

use PHPUnit\Framework\TestCase;

require_once 'app/helpers/PublicHttpClient.php';

class PublicHttpClientTest extends TestCase {
    /** @dataProvider unsafeUrls */
    public function testRejectsUnsafeUrls($url) {
        $client = new StubPublicHttpClient();
        $this->expectException(InvalidArgumentException::class);
        $client->get($url, 10000);
    }

    public function unsafeUrls() {
        return array_map(function ($url) { return array($url); }, array(
            'file:///etc/passwd', 'php://filter/resource=config/MyConfig.php',
            'data://text/plain,test', 'ftp://example.org/a', '//example.org/a',
            'https://user:pass@example.org/', "https://example.org/\r\nHeader:x",
            'https://example.org\\@127.0.0.1/'));
    }

    /** @dataProvider privateAddresses */
    public function testRejectsNonPublicAddresses($address) {
        $client = new StubPublicHttpClient();
        $client->addresses = array($address);
        $this->expectException(RuntimeException::class);
        $client->get('https://example.org/', 10000);
    }

    public function privateAddresses() {
        return array_map(function ($address) { return array($address); }, array(
            '127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.1.1',
            '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1',
            '255.255.255.255', '192.0.2.1', '198.18.0.1', '::1', '::',
            'fc00::1', 'fe80::1', '::ffff:127.0.0.1', '64:ff9b::7f00:1',
            '2002:7f00:1::', '2001:db8::1', '2001::1', '3fff::1'));
    }

    public function testRejectsMixedPublicAndPrivateDns() {
        $client = new StubPublicHttpClient();
        $client->addresses = array('8.8.8.8', '127.0.0.1');
        $this->expectException(RuntimeException::class);
        $client->get('https://example.org/', 10000);
    }

    public function testPinsCheckedAddressAndAllowsPublicIpv6() {
        $client = new StubPublicHttpClient();
        $client->addresses = array('2606:4700:4700::1111');
        $this->assertSame('hello', $client->get('https://example.org/', 10000));
        $this->assertSame('2606:4700:4700::1111', $client->requests[0][1]);
    }

    public function testRevalidatesRedirectDestination() {
        $client = new StubPublicHttpClient();
        $client->responses = array(array('status' => 302,
            'location' => 'http://127.0.0.1/private', 'body' => ''));
        $this->expectException(RuntimeException::class);
        try {
            $client->get('https://example.org/', 10000);
        } finally {
            $this->assertCount(1, $client->requests);
        }
    }

    public function testChecksDnsAgainForSameHostRedirect() {
        $client = new StubPublicHttpClient();
        $client->dnsSequence = array(array('8.8.8.8'), array('127.0.0.1'));
        $client->responses = array(array('status' => 302, 'location' => '/next', 'body' => ''));
        $this->expectException(RuntimeException::class);
        $client->get('https://example.org/', 10000);
    }

    public function testFollowsRelativePublicRedirect() {
        $client = new StubPublicHttpClient();
        $client->responses = array(array('status' => 302, 'location' => '../next?a=1', 'body' => ''),
            array('status' => 200, 'location' => '', 'body' => 'ok'));
        $this->assertSame('ok', $client->get('https://example.org/path/start', 10000));
        $this->assertSame('https://example.org/path/../next?a=1', $client->requests[1][0]);
    }

    public function testBoundsRedirects() {
        $client = new StubPublicHttpClient();
        $client->responses = array_fill(0, 4,
            array('status' => 302, 'location' => '/again', 'body' => ''));
        $this->expectException(RuntimeException::class);
        $client->get('https://example.org/', 10000);
    }

    public function testRealClientRejectsLocalFilesBeforeReading() {
        $this->expectException(InvalidArgumentException::class);
        (new PublicHttpClient())->get('file://' . __FILE__, 10000);
    }
}

class StubPublicHttpClient extends PublicHttpClient {
    public $addresses = array('8.8.8.8');
    public $dnsSequence = array();
    public $requests = array();
    public $responses = array();

    protected function resolve($host) {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return array($host);
        }
        return $this->dnsSequence ? array_shift($this->dnsSequence) : $this->addresses;
    }

    protected function request($url, $parts, $address, $maxBytes, $seconds) {
        $this->requests[] = array($url, $address, $maxBytes, $seconds);
        return $this->responses ? array_shift($this->responses) :
            array('status' => 200, 'location' => '', 'body' => 'hello');
    }
}
