<?php

use PHPUnit\Framework\TestCase;

require_once 'app/helpers/functions.php';
require_once 'app/helpers/Parser.php';
require_once 'app/helpers/CommandService.php';
require_once 'app/models/Command.php';

class ParserSecurityTest extends TestCase {
    public function testNestedResponseCannotBecomeLocalStreamFetch() {
        $parser = new NestedSecurityParser(new SecurityCommandStore());
        $command = new Command();
        $command->url = 'https://example.org/?q={read}';
        $_GET = array('debug' => '1');
        ob_start();
        try {
            $this->expectException(InvalidArgumentException::class);
            $parser->run($command, '');
        } finally {
            $output = ob_get_clean();
            $_GET = array();
            $this->assertSame('', $output);
            $this->assertSame('data://text/plain,SECURITY_SENTINEL', $parser->lastTarget);
        }
    }

    public function testDebugParameterDoesNotOutputDefinitions() {
        $parser = new Parser(new SecurityCommandStore());
        $command = new Command();
        $command->url = 'https://example.org/?q=%s';
        $_GET = array('debug' => '1');
        ob_start();
        try {
            $this->assertSame('https://example.org/?q=hello', $parser->run($command, 'hello'));
        } finally {
            $this->assertSame('', ob_get_clean());
            $_GET = array();
        }
    }
}

class SecurityCommandStore {
    public function findCommand($name) {
        $command = new Command();
        $command->name = $name;
        if ($name === 'read') {
            $command->url = '{echo data://text/plain,SECURITY_SENTINEL}';
        } elseif ($name === 'echo') {
            $command->url = 'https://echo.invalid/?text=%s';
        } else {
            return null;
        }
        return $command;
    }
}

class NestedSecurityParser extends Parser {
    public $lastTarget;
    protected function get($url) {
        if (strpos($url, 'https://echo.invalid/?text=') === 0) {
            return urldecode(substr($url, strlen('https://echo.invalid/?text=')));
        }
        $this->lastTarget = $url;
        return parent::get($url);
    }
}
