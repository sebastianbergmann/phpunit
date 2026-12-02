--TEST--
The --timeout CLI option stops the test run when a test does not let itself be aborted after the time limit for the test run was exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/TestThatDoesNotLetItselfBeAbortedTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (3 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (3 tests)
Test Suite Started (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest, 3 tests)
Test Preparation Started (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testOne)
Test Prepared (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testOne)
Test Passed (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testOne)
Test Finished (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testTwo)
Test Prepared (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testTwo)
Test Errored (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testTwo)
This test was aborted because the time limit of 1 second for the test run was exceeded
Test Finished (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest::testTwo)
Test Runner Time Limit Exceeded (1 second)
Test Runner Triggered PHPUnit Warning (The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped)
Test Runner Execution Aborted
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
