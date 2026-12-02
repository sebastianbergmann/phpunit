--TEST--
The compact output has a receipt when an example ends the PHP process: the counterexample formatter, which can end the process as well, is not called
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testExits$';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/_files/CounterexampleFormatterThatEndsTheProcessTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
Random Seed:   1234


--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PropertyBasedTesting\CounterexampleFormatterThatEndsTheProcessTest::testExits.

  The PHP process ended while this example of the property was run:

      $value = %d;

--- RECEIPT
Arguments: --no-configuration --do-not-record-test-run-history --random-seed 1234 --filter 'testExits$' --compact %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: %s seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
