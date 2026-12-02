--TEST--
The receipt in the compact output names files inside the working directory relative to the working directory
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--compact';

chdir(__DIR__ . '/../_files/bootstrap-for-test-suite');

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
Configuration: %s

OK (2 tests, 2 assertions)

--- RECEIPT
PHPUnit: %s
PHP: %s
Arguments: --do-not-record-test-run-history --compact
Working directory: %sbootstrap-for-test-suite
Configuration: phpunit.xml (SHA-256: %s)
Bootstrap: tests/bootstrap/bootstrap.php, tests/bootstrap/bootstrap_one.php, tests/bootstrap/bootstrap_two.php
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 0
Tests: 2 run, 2 assertions
