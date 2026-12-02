--TEST--
The --timeout CLI option aborts the before-first-test method that is running when the time limit for the test run is exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowBeforeFirstTestMethodTest.php';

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
Test Suite Started (PHPUnit\TestFixture\Timeout\SlowBeforeFirstTestMethodTest, 1 test)
Before First Test Method Called (PHPUnit\TestFixture\Timeout\SlowBeforeFirstTestMethodTest::setUpBeforeClass)
Before First Test Method Errored (PHPUnit\TestFixture\Timeout\SlowBeforeFirstTestMethodTest::setUpBeforeClass)
This method was aborted because the time limit of 1 second for the test run was exceeded
Before First Test Method Finished:
- PHPUnit\TestFixture\Timeout\SlowBeforeFirstTestMethodTest::setUpBeforeClass
Test Suite Finished (PHPUnit\TestFixture\Timeout\SlowBeforeFirstTestMethodTest, 1 test)
Test Runner Time Limit Exceeded (1 second)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
