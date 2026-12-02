--TEST--
The --timeout CLI option does not abort code that is run to clean up after the time limit for the test run was exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowTestWithCleanupTest.php';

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
Test Suite Started (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest, 2 tests)
Test Preparation Started (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::testOne)
Test Prepared (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::testOne)
Test Errored (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::testOne)
This test was aborted because the time limit of 1 second for the test run was exceeded
After Test Method Called (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::tearDown)
After Test Method Finished:
- PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::tearDown
Test Finished (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::testOne)
Test Runner Time Limit Exceeded (1 second)
Test Runner Execution Aborted
After Last Test Method Called (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::tearDownAfterClass)
After Last Test Method Finished:
- PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest::tearDownAfterClass
Test Suite Finished (PHPUnit\TestFixture\Timeout\SlowTestWithCleanupTest, 2 tests)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
