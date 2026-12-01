--TEST--
phpunit --json ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--json","%sSuccessTest.php"],"bootstrap":[],"extensions":[]},"outcome":{"status":"completed","shellExitCode":0,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[]}
