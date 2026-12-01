--TEST--
phpunit --no-output --log-json php://stdout --bootstrap does-not-exist.php ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = 'php://stdout';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = 'does-not-exist.php';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cannot open bootstrap script "does-not-exist.php"
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--no-output","--log-json","php://stdout","--bootstrap","does-not-exist.php","%sSuccessTest.php"],"bootstrap":["does-not-exist.php"],"extensions":[]},"outcome":{"status":"not-started","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"error","origin":"test-runner","phase":"bootstrap","failsRun":true,"message":"Cannot open bootstrap script \"does-not-exist.php\""}]}
