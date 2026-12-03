--TEST--
The compact output has a record and a receipt for a test run that is not started because the test ID filter file does not exist
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--test-id-filter-file';
$_SERVER['argv'][] = 'does-not-exist.txt';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/unit/StatusTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  Test ID filter file "does-not-exist.txt" not found

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --test-id-filter-file does-not-exist.txt %sStatusTest.php
Working directory: %s
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
