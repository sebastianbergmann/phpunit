--TEST--
The result in JSON format says that the test run was not started when the cache directory cannot be created
--FILE--
<?php declare(strict_types=1);
// a directory cannot be created below a file
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __FILE__ . DIRECTORY_SEPARATOR . 'cache';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,%s"outcome":{"status":"not-started","shellExitCode":2,%s"observations":[{"kind":"error","origin":"test-runner","failsRun":true,"message":"Cache directory \"%s\" cannot be created"}]}
