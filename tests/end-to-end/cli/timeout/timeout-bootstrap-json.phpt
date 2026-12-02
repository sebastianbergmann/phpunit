--TEST--
The --timeout CLI option reports a test run that was stopped because the bootstrap script did not end after the time limit for the test run was exceeded as not started in the result of the test run in JSON format
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/slow-bootstrap.php';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{%s},"outcome":{"status":"not-started","shellExitCode":124,"time":"%s","duration":0.0},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"error","origin":"test-runner","failsRun":true,"message":"The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped while this code was running:\n\n%sslow-bootstrap.php:%d"}]}
