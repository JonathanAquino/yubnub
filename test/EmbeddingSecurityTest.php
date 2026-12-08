<?php

use PHPUnit\Framework\TestCase;

require_once 'app/helpers/HttpUrl.php';
require_once 'app/helpers/Url.php';
require_once 'app/controllers/Controller.php';
require_once 'app/controllers/ExampleController.php';

class EmbeddingSecurityTest extends TestCase {
    /** @dataProvider unsafeDestinations */
    public function testSplitRejectsUnsafeSchemes($url) {
        $_GET = array('urls' => $url);
        $controller = new SplitExampleController(null, null);
        $this->expectException(InvalidArgumentException::class);
        try { $controller->action_split(); } finally { $_GET = array(); }
    }

    public function unsafeDestinations() {
        return array(array('javascript:alert(1)'), array('data:text/html,test'),
            array('//example.org'), array('http://user@example.org/'));
    }

    /** @dataProvider unsafeDestinations */
    public function testPostFormRejectsUnsafeDestinations($url) {
        $this->expectException(InvalidArgumentException::class);
        Url::forHttp($url);
    }

    public function testPostFormPreservesHttpUrlAndParameters() {
        $url = Url::forHttp('https://example.org/?q=hello');
        $this->assertSame('https://example.org/?q=hello', $url->toString());
        $this->assertSame(array(array('name' => 'q', 'value' => 'hello')), $url->getParameters());
    }

    public function testSplitPreservesValidPublicUrls() {
        $_GET = array('urls' => 'https://example.org/ http://example.net/');
        $controller = new SplitExampleController(null, null);
        try { $controller->action_split(); } finally { $_GET = array(); }
        $this->assertSame('https://example.org/', $controller->args['rows'][0]['columns'][0]);
    }
}

class SplitExampleController extends ExampleController {
    public $args;
    public function render($templateName, $args = array()) { $this->args = $args; }
}
