--TEST--
The summary line of the compact output does not begin with OK when the time limit for the test run was exceeded and the test that was aborted passed
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../_files/timeout/TestThatPassesAlthoughItWasAbortedTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

TIME LIMIT EXCEEDED (1 test, 1 assertion)

--- TIME LIMIT EXCEEDED
  The time limit of 1 second for the test run was exceeded.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --timeout 1 %s
Working directory: %s
Started: %s
Ended: %s (time-limit-exceeded)
Duration: %s seconds
Shell exit code: 124
Tests: 1 run, 1 assertion
