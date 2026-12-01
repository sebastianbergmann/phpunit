--TEST--
phpunit --json ../../event/_files/AssertionFailureInSetUpTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/AssertionFailureInSetUpTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--json","%sAssertionFailureInSetUpTest.php"],"bootstrap":[],"extensions":[]},"outcome":{"status":"completed","shellExitCode":1,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":0,"failed":1,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[{"kind":"failure","origin":"test","phase":"before-test-method","hookMethod":"PHPUnit\\TestFixture\\Event\\AssertionFailureInSetUpTest::beforeTest","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\Event\\AssertionFailureInSetUpTest::testOne","file":"%sAssertionFailureInSetUpTest.php","line":23},"throwable":{"class":"PHPUnit\\Framework\\ExpectationFailedException","type":"assertion"},"message":"Failed asserting that false is true.","file":"%sAssertionFailureInSetUpTest.php","line":20,"trace":["%sAssertionFailureInSetUpTest.php:20"]}]}
