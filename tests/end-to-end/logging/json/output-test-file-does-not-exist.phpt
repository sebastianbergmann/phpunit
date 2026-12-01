--TEST--
phpunit --json does-not-exist.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = 'does-not-exist.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--json","does-not-exist.php"],"bootstrap":[],"extensions":[]},"outcome":{"status":"not-started","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"error","origin":"test-runner","phase":"test-suite-loading","failsRun":true,"message":"Test file \"does-not-exist.php\" not found"}]}
