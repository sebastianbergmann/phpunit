--TEST--
The --timeout CLI option cannot be used when the time limit for the test run cannot be enforced, and the compact output has a record and a receipt for the test run that is not started
--INI--
disable_functions=pcntl_signal,pcntl_alarm,pcntl_async_signals
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  The time limit for the test run that is configured using --timeout cannot be enforced: the pcntl extension is not available, or its functions pcntl_alarm(), pcntl_signal(), and pcntl_async_signals() are disabled

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --timeout 1 %sFastTest.php
Working directory: %s
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
