--TEST--
The compact output for a test run that is not started is printed to the standard error stream when --stderr is used
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--stderr';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = 'does-not-exist.php';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/unit/StatusTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  Cannot open bootstrap script "does-not-exist.php"

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --stderr --bootstrap does-not-exist.php %sStatusTest.php
Working directory: %s
Bootstrap: does-not-exist.php
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
