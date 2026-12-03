--TEST--
The compact output prints paths inside the working directory relative to the working directory in stack traces and in the headers of records for issues
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--display-all-issues';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testFailWithDeprecation';
$_SERVER['argv'][] = 'OutcomesAndIssuesTest.php';

require_once __DIR__ . '/../../bootstrap.php';

chdir(__DIR__ . '/../_files');

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- FAILURE: PHPUnit\TestFixture\OutcomesAndIssuesTest::testFailWithDeprecation
  Failed asserting that false is true.

  OutcomesAndIssuesTest.php:%d

FAILURES (1 test, 1 assertion, 1 failure, 1 deprecation)

--- DEPRECATION: OutcomesAndIssuesTest.php:%d
  deprecation message

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --display-all-issues --filter testFailWithDeprecation OutcomesAndIssuesTest.php
Working directory: %s_files
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 1
Tests: 1 run, 1 assertion, 1 failed
Issues triggered by tests: 1 deprecation
