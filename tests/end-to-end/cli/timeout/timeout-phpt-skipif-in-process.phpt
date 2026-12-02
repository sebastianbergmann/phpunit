--TEST--
The --timeout CLI option aborts the SKIPIF section of a PHPT test that is running in the test runner's process when the time limit for the test run is exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/slow-skipif-in-process.phpt';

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
Test Suite Started (%sslow-skipif-in-process.phpt, 1 test)
Test Preparation Started (%sslow-skipif-in-process.phpt)
Test Prepared (%sslow-skipif-in-process.phpt)
Test Errored (%sslow-skipif-in-process.phpt)
This test was aborted because the time limit of 1 second for the test run was exceeded
Test Finished (%sslow-skipif-in-process.phpt)
Test Runner Time Limit Exceeded (1 second)
Test Suite Finished (%sslow-skipif-in-process.phpt, 1 test)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
