--TEST--
phpunit --json --testdox ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--testdox';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--json","--testdox","%sSuccessTest.php"],"bootstrap":[],"extensions":[]},"outcome":{"status":"completed","shellExitCode":1,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[{"kind":"phpunit-warning","origin":"test-runner","failsRun":true,"message":"Options --json and --testdox cannot be used together"}]}
