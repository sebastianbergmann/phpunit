--TEST--
The result of the test run in JSON format says that the test run was not started when the time limit for the test run cannot be enforced
--INI--
disable_functions=pcntl_signal,pcntl_alarm,pcntl_async_signals
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"not-started","shellExitCode":2,"time":"%s","duration":0.0},"tests":{"selected":0,"run":0,"passed":0,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"error","origin":"test-runner","failsRun":true,"message":"The time limit for the test run that is configured using --timeout cannot be enforced: the pcntl extension is not available, or its functions pcntl_alarm(), pcntl_signal(), and pcntl_async_signals() are disabled"}]}
