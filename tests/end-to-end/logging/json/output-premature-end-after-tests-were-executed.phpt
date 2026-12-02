--TEST--
phpunit --json --testdox-text ends-php-process://directory/logfile ../../_files/premature-end/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
use PHPUnit\TestFixture\PrematureEnd\StreamThatEndsThePhpProcess;

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--testdox-text';
$_SERVER['argv'][] = 'ends-php-process://directory/logfile';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/../../_files/premature-end/StreamThatEndsThePhpProcess.php';

stream_wrapper_register('ends-php-process', StreamThatEndsThePhpProcess::class);

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"ended-prematurely","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[{"kind":"premature-end","origin":"test-runner","failsRun":true,"message":"Fatal error: Premature end of PHP process while the result of the test run was reported."}]}
