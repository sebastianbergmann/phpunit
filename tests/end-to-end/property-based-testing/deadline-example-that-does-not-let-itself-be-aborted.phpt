--TEST--
The test run is stopped when an example of a property does not let itself be aborted after the deadline of the test run has passed
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/_files/ExampleThatDoesNotLetItselfBeAbortedTest.php';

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
Test Suite Started (PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatDoesNotLetItselfBeAbortedTest, 1 test)
Test Suite for Property Started (PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatDoesNotLetItselfBeAbortedTest::testDoesNotLetItselfBeAborted, 10 examples)
Test Runner Time Limit Exceeded (1 second)
Test Runner Triggered PHPUnit Warning (The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped while this code was running:

%sExampleThatDoesNotLetItselfBeAbortedTest.php:%d)
Test Runner Execution Aborted
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
