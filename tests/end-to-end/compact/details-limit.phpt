--TEST--
phpunit --compact --details-limit 100 --display-incomplete ../_files/details-limit/DetailsTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--details-limit';
$_SERVER['argv'][] = '100';
$_SERVER['argv'][] = '--display-incomplete';
$_SERVER['argv'][] = __DIR__ . '/../_files/details-limit/DetailsTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- FAILURE: PHPUnit\TestFixture\DetailsLimit\DetailsTest::testFailsWithLongMessage
  Failed asserting that two strings are identical.
  --- Expected
  +++ Actual
  @@ @@
  -'aaaaaaaaaaaaaaaaaaa
  [truncated by --details-limit: 586 more characters]

  %sDetailsTest.php:%d

--- ERROR: PHPUnit\TestFixture\DetailsLimit\DetailsTest::testErrorsWithLongMessageAndLongStackTrace
  RuntimeException: message message message message message message message message message message me
  [truncated by --details-limit: 317 more characters]

  %sDetailsTest.php:%d
  [truncated by --details-limit: 11 more frames]

--- OUTPUT: PHPUnit\TestFixture\DetailsLimit\DetailsTest::testPrintsLongOutput
  0123456789012345678
  0123456789012345678
  0123456789012345678
  0123456789012345678
  0123456789012345678
  [truncated by --details-limit: 899 more characters]

--- FAILURE: PHPUnit\TestFixture\DetailsLimit\DetailsTest::testFailsWithShortMessage
  Failed asserting that false is true.

  %sDetailsTest.php:%d

ERRORS (5 tests, 3 assertions, 1 error, 2 failures, 1 incomplete)

--- INCOMPLETE: PHPUnit\TestFixture\DetailsLimit\DetailsTest::testIsIncompleteWithLongMessage
  incomplete incomplete incomplete incomplete incomplete incomplete incomplete incomplete incomplete i
  [truncated by --details-limit: 119 more characters]

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --details-limit 100 --display-incomplete %s
Working directory: %s
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 2
Tests: 5 run, 3 assertions, 1 errored, 2 failed, 1 incomplete
