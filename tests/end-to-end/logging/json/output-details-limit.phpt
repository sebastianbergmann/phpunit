--TEST--
phpunit --json --details-limit 100 ../../_files/details-limit/DetailsTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--details-limit';
$_SERVER['argv'][] = '100';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testFailsWithLongMessage|testErrorsWithLongMessageAndLongStackTrace';
$_SERVER['argv'][] = __DIR__ . '/../../_files/details-limit/DetailsTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"completed","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":2,"run":2,"passed":0,"failed":1,"errored":1,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[{"kind":"failure","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\DetailsLimit\\DetailsTest::testFailsWithLongMessage","file":"%sDetailsTest.php","line":%d},"throwable":{"class":"PHPUnit\\Framework\\ExpectationFailedException","type":"assertion"},"message":"Failed asserting that two strings are identical.","diff":"\n--- Expected\n+++ Actual\n@@ @@\n-'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","file":"%sDetailsTest.php","line":%d,"trace":["%sDetailsTest.php:%d"],"truncated":{"diff":639}},{"kind":"error","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\DetailsLimit\\DetailsTest::testErrorsWithLongMessageAndLongStackTrace","file":"%sDetailsTest.php","line":%d},"throwable":{"class":"RuntimeException","type":"exception"},"message":"message message message message message message message message message message message message mess","file":"%sDetailsTest.php","line":%d,"trace":["%sDetailsTest.php:%d"],"truncated":{"message":400,"trace":12}}]}
