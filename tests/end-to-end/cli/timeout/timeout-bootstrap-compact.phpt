--TEST--
The --timeout CLI option reports a test run that was stopped because the bootstrap script did not end after the time limit for the test run was exceeded as not started in the compact output
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/slow-bootstrap.php';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped while this code was running:

  %sslow-bootstrap.php:%d

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --bootstrap %sslow-bootstrap.php --timeout 1 %sFastTest.php
Working directory: %s
Bootstrap: %sslow-bootstrap.php
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 124
Tests: 0 run, 0 assertions
