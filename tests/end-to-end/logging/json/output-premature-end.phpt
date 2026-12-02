--TEST--
phpunit --json ../../_files/premature-end/ExitAfterOtherTestsTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/ExitAfterOtherTestsTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
output
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"ended-prematurely","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":4,"run":2,"passed":1,"failed":1,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":2},"observations":[{"kind":"failure","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\PrematureEnd\\ExitAfterOtherTestsTest::testThatFails","file":"%sExitAfterOtherTestsTest.php","line":%d},"throwable":{"class":"PHPUnit\\Framework\\ExpectationFailedException","type":"assertion"},"message":"Failed asserting that false is true.","file":"%sExitAfterOtherTestsTest.php","line":%d,"trace":["%sExitAfterOtherTestsTest.php:%d"]},{"kind":"premature-end","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\PrematureEnd\\ExitAfterOtherTestsTest::testThatEndsThePhpProcess","file":"%sExitAfterOtherTestsTest.php","line":%d},"message":"Fatal error: Premature end of PHP process when running PHPUnit\\TestFixture\\PrematureEnd\\ExitAfterOtherTestsTest::testThatEndsThePhpProcess."}]}
