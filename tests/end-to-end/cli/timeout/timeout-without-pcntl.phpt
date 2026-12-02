--TEST--
The --timeout CLI option cannot be used when the time limit for the test run cannot be enforced
--INI--
disable_functions=pcntl_signal,pcntl_alarm,pcntl_async_signals
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

The time limit for the test run that is configured using --timeout cannot be enforced: the pcntl extension is not available, or its functions pcntl_alarm(), pcntl_signal(), and pcntl_async_signals() are disabled
