--TEST--
The --timeout CLI option aborts the after-last-test method that is running when the time limit for the test run is exceeded
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowAfterLastTestMethodTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::testOne)
Test Prepared (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::testOne)
Test Passed (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::testOne)
Test Finished (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::testOne)
After Last Test Method Called (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::tearDownAfterClass)
After Last Test Method Errored (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::tearDownAfterClass)
This method was aborted because the time limit of 1 second for the test run was exceeded
After Last Test Method Finished:
- PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest::tearDownAfterClass
Test Suite Finished (PHPUnit\TestFixture\Timeout\SlowAfterLastTestMethodTest, 1 test)
Test Runner Time Limit Exceeded (1 second)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
