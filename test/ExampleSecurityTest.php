<?php

use PHPUnit\Framework\TestCase;

require_once 'app/controllers/Controller.php';
require_once 'app/controllers/ExampleController.php';

class ExampleSecurityTest extends TestCase {
    /** @dataProvider textActions */
    public function testTextHelpersDeclarePlainText($action) {
        $controller = new TextExampleController(null, null);
        $_GET = array('text' => '<b>hello</b>', 'format' => '123');
        ob_start();
        try {
            $controller->$action();
            $body = ob_get_contents();
        } finally {
            ob_end_clean();
            $_GET = array();
        }
        $this->assertTrue($controller->plainTextCalled);
        $this->assertNotSame('', $body);
        if ($action === 'action_echo') {
            $this->assertSame('<b>hello</b>', $body);
        }
    }

    public function textActions() {
        return array_map(function ($action) { return array($action); },
            array('action_echo', 'action_today', 'action_ucase', 'action_lcase', 'action_to_phonetics'));
    }
}

class TextExampleController extends ExampleController {
    public $plainTextCalled = false;
    protected function plainText() { $this->plainTextCalled = true; }
}
