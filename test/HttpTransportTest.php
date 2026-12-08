<?php

use PHPUnit\Framework\TestCase;

require_once 'app/helpers/PublicHttpClient.php';

class HttpTransportTest extends TestCase {
    private $process;
    private $port;

    protected function setUp(): void {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $this->process = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $this->port,
            __DIR__ . '/fixtures/http-router.php'),
            array(0 => array('file', '/dev/null', 'r'),
                1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $probe = @fsockopen('127.0.0.1', $this->port, $errno, $error, 0.05);
            if ($probe) {
                fclose($probe);
                return;
            }
            usleep(10000);
        }
        $this->fail('Loopback HTTP fixture did not start');
    }

    protected function tearDown(): void {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }

    public function testNativeTransportPreservesSmallResponses() {
        $result = $this->request('/small', 10);
        $this->assertSame(200, $result['status']);
        $this->assertSame('hello', $result['body']);
    }

    public function testNativeTransportAcceptsExactSizeLimit() {
        $this->assertSame('hello', $this->request('/small', 5)['body']);
    }

    public function testNativeTransportAbortsOversizeResponse() {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('size limit');
        $this->request('/large', 10000);
    }

    public function testNativeTransportDoesNotAutomaticallyFollowRedirects() {
        $result = $this->request('/redirect', 10000);
        $this->assertSame(302, $result['status']);
        $this->assertSame('/small', $result['location']);
        $this->assertSame('', $result['body']);
    }

    public function testNativeTransportTimesOut() {
        $start = microtime(true);
        try {
            $this->request('/slow', 10000, 0.15);
            $this->fail('Expected HTTP timeout');
        } catch (RuntimeException $error) {
            $this->assertLessThan(1.5, microtime(true) - $start);
        }
    }

    private function request($path, $maxBytes, $seconds = 2) {
        // Bypass only the public-address policy to exercise real curl on a local fixture.
        $url = 'http://fixture.invalid:' . $this->port . $path;
        return (new TransportTestClient())->requestFixture($url, $maxBytes, $seconds);
    }
}

class TransportTestClient extends PublicHttpClient {
    public function requestFixture($url, $maxBytes, $seconds) {
        return parent::request($url, HttpUrl::validate($url), '127.0.0.1', $maxBytes, $seconds);
    }
}
