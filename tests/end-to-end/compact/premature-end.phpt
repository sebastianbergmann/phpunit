--TEST--
The compact output has a receipt when the PHP process ends while a test is running
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/ExitAfterOtherTestsTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- FAILURE: PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatFails
  Failed asserting that false is true.

  %sExitAfterOtherTestsTest.php:%d

--- OUTPUT
  output

--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatEndsThePhpProcess.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: %s seconds
Shell exit code: 2
Tests: 2 run, 2 assertions, 1 failed
