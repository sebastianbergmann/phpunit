--TEST--
The result of the test run in JSON format records paths inside the working directory relative to the working directory
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testFailsInTheSameWayForEachDataSet';
$_SERVER['argv'][] = 'SameOutcomeForDataSetsTest.php';

require __DIR__ . '/../../../bootstrap.php';

chdir(__DIR__ . '/_files');

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":{"version":"%s","php":"%s","workingDirectory":"%s_files","time":"%s","arguments":["--do-not-record-test-run-history","--no-configuration","--json","--filter","testFailsInTheSameWayForEachDataSet","SameOutcomeForDataSetsTest.php"],"bootstrap":[],"extensions":[]},"outcome":{"status":"completed","shellExitCode":1,"time":"%s","duration":%f},"tests":{"selected":2,"run":2,"passed":0,"failed":2,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":2},"observations":[{"kind":"failure","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#0","file":"SameOutcomeForDataSetsTest.php","line":%d},"count":2,"tests":["PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#0","PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#two"],"throwable":{"class":"PHPUnit\\Framework\\ExpectationFailedException","type":"assertion"},"message":"Failed asserting that two strings are identical.","diff":"\n--- Expected\n+++ Actual\n@@ @@\n-'expected'\n+'actual'\n","file":"SameOutcomeForDataSetsTest.php","line":%d,"trace":["SameOutcomeForDataSetsTest.php:%d"%S]}]}
