--TEST--
#[Retry] in combination with #[RunTestsInSeparateProcesses] retries the test in a new process
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

putenv('PHPUNIT_TEST_COUNTER=' . create_temporary_directory() . '/counter');

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/RetryTestsInSeparateProcessesTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest, 1 test)
Test Suite for Retried Test Method Started (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne, up to 2 attempts)
Test Attempt Failed (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne)
Failed asserting that 1 is greater than 1.
Test Preparation Started (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne (attempt 2 of 2))
Child Process Started (test requiring process isolation)
Child Process Finished (test requiring process isolation)
Test Prepared (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne (attempt 2 of 2))
Test Passed (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne (attempt 2 of 2))
Test Finished (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne (attempt 2 of 2))
Test Suite for Retried Test Method Finished (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest::testOne, up to 2 attempts)
Test Suite Finished (PHPUnit\TestFixture\Retry\RetryTestsInSeparateProcessesTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
