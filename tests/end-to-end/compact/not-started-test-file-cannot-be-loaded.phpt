--TEST--
The compact output has a record and a receipt for a test run that is not started because a test file cannot be loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../../_files/abstract/with-test-suffix/AbstractTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  Class PHPUnit\TestFixture\AbstractTest declared in %sAbstractTest.php is abstract

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %sAbstractTest.php
Working directory: %s
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 1
Tests: 0 run, 0 assertions
