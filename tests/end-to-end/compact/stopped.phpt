--TEST--
The summary line of the compact output does not begin with OK when the test run was stopped before every selected test was run
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--stop-on-skipped';
$_SERVER['argv'][] = __DIR__ . '/../_files/stop-on-fail-on/SkippedTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

STOPPED (1 test, 0 assertions, 1 skipped)

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --stop-on-skipped %s
Working directory: %s
Started: %s
Ended: %s (stopped by --stop-on-skipped)
Duration: %s seconds
Shell exit code: 0
Tests: 1 run, 0 assertions, 1 skipped
