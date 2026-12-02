--TEST--
The compact output has a receipt when the PHP process ends because a test exhausts the memory limit
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/MemoryLimitExhaustedTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
%A
--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\MemoryLimitExhaustedTest::testThatExhaustsTheMemoryLimit.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: %s seconds
Shell exit code: 2
Tests: 1 run, 1 assertion
