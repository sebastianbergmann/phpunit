--TEST--
The --timeout CLI option terminates the child process of the test that is running in a separate process when the time limit for the test run is exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowTestInSeparateProcessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (2 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (2 tests)
Test Suite Started (PHPUnit\TestFixture\Timeout\SlowTestInSeparateProcessTest, 2 tests)
Test Preparation Started (PHPUnit\TestFixture\Timeout\SlowTestInSeparateProcessTest::testOne)
Child Process Started (test requiring process isolation)
Child Process Finished (test requiring process isolation, %s)
Child Process Errored (test requiring process isolation, %s)
Test Errored (PHPUnit\TestFixture\Timeout\SlowTestInSeparateProcessTest::testOne)
This test was aborted because the time limit of 1 second for the test run was exceeded
Test Finished (PHPUnit\TestFixture\Timeout\SlowTestInSeparateProcessTest::testOne)
Test Runner Time Limit Exceeded (1 second)
Test Runner Execution Aborted
Test Suite Finished (PHPUnit\TestFixture\Timeout\SlowTestInSeparateProcessTest, 2 tests)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
