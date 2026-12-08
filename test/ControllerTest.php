<?php

use PHPUnit\Framework\TestCase;

require_once 'app/controllers/Controller.php';

class ControllerTest extends TestCase {

    protected function setUp(): void {
        $this->controller = new TestController(null, null);
    }

    public function testGetName() {
        $this->assertSame('test', $this->controller->getName());
    }

    public function testLocalRedirectDoesNotUseHostOrDowngradeHttps() {
        $_SERVER['HTTP_HOST'] = 'attacker.invalid';
        $this->assertSame('/command/new', $this->controller->redirectUrl('/command/new'));
        unset($_SERVER['HTTP_HOST']);
    }

    /** @dataProvider invalidRedirects */
    public function testRejectsMalformedRedirects($url) {
        $this->expectException(InvalidArgumentException::class);
        $this->controller->redirectUrl($url);
    }

    public function invalidRedirects() {
        return array(array('//attacker.invalid/'), array("/\r\nLocation:x"),
            array('/\\attacker.invalid/'), array(''));
    }
}

class TestController extends Controller {
    public function redirectUrl($url) { return parent::redirectUrl($url); }
    public function getName() {
        return parent::getName();
    }
}
