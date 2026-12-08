<?php
define('SERVER_ROOT', realpath('..'));
require_once SERVER_ROOT . '/config/Config.php';
require_once SERVER_ROOT . '/config/MyConfig.php';
require_once SERVER_ROOT . '/app/helpers/functions.php';
require_once SERVER_ROOT . '/app/helpers/Autoloader.php';
require_once SERVER_ROOT . '/lib/Mustache/Autoloader.php';
Mustache_Autoloader::register();

$config = new MyConfig();
error_reporting($config->getErrorReportingLevel());
ini_set('display_errors', $config->shouldDisplayErrors());
spl_autoload_register(array(new Autoloader(), 'load'));

$dispatcher = new Dispatcher($config);
try {
    $dispatcher->dispatch($_SERVER['REQUEST_URI']);
} catch (Throwable $error) {
    error_log('YubNub request failed: ' . get_class($error));
    http_response_code($error instanceof InvalidArgumentException ? 400 : 500);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Unable to process this request.';
}
