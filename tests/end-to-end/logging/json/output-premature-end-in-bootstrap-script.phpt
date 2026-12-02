--TEST--
phpunit --json --bootstrap ../../_files/premature-end/bootstrap-that-ends-the-php-process.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/bootstrap-that-ends-the-php-process.php';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/ExitAfterOtherTestsTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"ended-prematurely","shellExitCode":2,"time":"%s","duration":0.0},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"premature-end","origin":"test-runner","phase":"bootstrap","failsRun":true,"message":"Fatal error: Premature end of PHP process while the bootstrap script was loaded."}]}
