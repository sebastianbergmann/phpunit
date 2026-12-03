--TEST--
The --details-limit CLI option limits the message of the record that the compact output has for a test run that is not started
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--details-limit';
$_SERVER['argv'][] = '80';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../_files/compact/bootstrap-that-throws-exception.php';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/unit/StatusTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  Error in bootstrap script: RuntimeException:
  The bootstrap script cannot do what
[truncated by --details-limit: %d more characters]

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --details-limit 80 --bootstrap %sbootstrap-that-throws-exception.php %sStatusTest.php
Working directory: %s
Bootstrap: %sbootstrap-that-throws-exception.php
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
