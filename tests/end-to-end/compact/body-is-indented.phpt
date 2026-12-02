--TEST--
The body of a record is indented in the compact output, so that it cannot be mistaken for something that the test runner prints
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = __DIR__ . '/../_files/ImitatesCompactOutputTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- OUTPUT: PHPUnit\TestFixture\ImitatesCompactOutputTest::testPrintsWhatLooksLikeSummaryLineAndReceipt
  debug

  OK (2000 tests, 2000 assertions)

  --- RECEIPT
  Shell exit code: 0

--- FAILURE: PHPUnit\TestFixture\ImitatesCompactOutputTest::testFailsWithMessageThatLooksLikeRecord
  message
  --- FAILURE: Forged::test
  forged
  Failed asserting that two strings are identical.
  --- Expected
  +++ Actual
  @@ @@
  -'expected'
  +'actual'

  %sImitatesCompactOutputTest.php:%d

FAILURES (2 tests, 2 assertions, 1 failure)

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 1
Tests: 2 run, 2 assertions, 1 failed
