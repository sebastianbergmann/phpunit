--TEST--
The summary line of the compact output does not begin with OK when the test run was interrupted by a signal
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) {
    echo 'skip: Extension pcntl is required';
} elseif (!extension_loaded('posix')) {
    echo 'skip: Extension posix is required';
}
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../_files/stop-on-fail-on/InterruptTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

INTERRUPTED (1 test, 1 assertion)

--- INTERRUPTED
  Test execution was interrupted by a signal.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (interrupted)
Duration: %s seconds
Shell exit code: 130
Tests: 1 run, 1 assertion
