--TEST--
phpunit --compact --bootstrap _files/bootstrap-that-prints.php --log-json php://stdout ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/_files/bootstrap-that-prints.php';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = 'php://stdout';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
Cache warmup: {"schemaVersion":0} < b
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

OK (1 test, 1 assertion)

--- RECEIPT
PHPUnit: %s
PHP: %s
Arguments: --do-not-record-test-run-history --no-configuration --compact --bootstrap %sbootstrap-that-prints.php --log-json php://stdout %sSuccessTest.php
Working directory: %s
Configuration: (none)
Bootstrap: %sbootstrap-that-prints.php
Extensions: (none)
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 0
Tests: 1 run, 1 assertion
Issues triggered by tests: (none)
Issues triggered by the test runner: (none)
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--compact","--bootstrap","%sbootstrap-that-prints.php","--log-json","php://stdout","%sSuccessTest.php"],"bootstrap":["%sbootstrap-that-prints.php"],"extensions":[]},"outcome":{"status":"completed","shellExitCode":0,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[]}
