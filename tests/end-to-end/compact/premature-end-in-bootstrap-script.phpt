--TEST--
The compact output has a receipt when the PHP process ends while the bootstrap script is loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/bootstrap-that-ends-the-php-process.php';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/ExitAfterOtherTestsTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process while the bootstrap script was loaded.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --bootstrap %s
Working directory: %s
Bootstrap: %sbootstrap-that-ends-the-php-process.php
Started: %s
Ended: %s (ended-prematurely)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
