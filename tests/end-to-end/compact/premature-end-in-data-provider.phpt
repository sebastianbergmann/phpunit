--TEST--
The compact output has a receipt when the PHP process ends while the test suite is loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/ExitInDataProviderTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process while the test suite was loaded.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
