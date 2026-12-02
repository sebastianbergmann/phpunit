--TEST--
The compact output has a receipt when a second SIGINT ends the test run at once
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
$_SERVER['argv'][] = __DIR__ . '/../_files/stop-on-fail-on/InterruptTwiceTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- INTERRUPTED
  Test execution was interrupted by a second signal and ended at once.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (interrupted)
Duration: %s seconds
Shell exit code: 130
Tests: 1 run, 1 assertion
