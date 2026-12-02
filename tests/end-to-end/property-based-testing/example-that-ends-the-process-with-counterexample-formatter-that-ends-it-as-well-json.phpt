--TEST--
The result of the test run in JSON format is written without calling the counterexample formatter, which can end the PHP process as well, when an example ends the PHP process
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testExits$';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = __DIR__ . '/_files/CounterexampleFormatterThatEndsTheProcessTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"ended-prematurely","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":1,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"premature-end","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\PropertyBasedTesting\\CounterexampleFormatterThatEndsTheProcessTest::testExits","file":"%sCounterexampleFormatterThatEndsTheProcessTest.php","line":%d},"message":"Fatal error: Premature end of PHP process when running PHPUnit\\TestFixture\\PropertyBasedTesting\\CounterexampleFormatterThatEndsTheProcessTest::testExits.\n\nThe PHP process ended while this example of the property was run:\n\n    $value = %d;"}]}
