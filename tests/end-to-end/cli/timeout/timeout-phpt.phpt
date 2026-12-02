--TEST--
The --timeout CLI option terminates the process of the PHPT test that is running when the time limit for the test run is exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/slow.phpt';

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
Test Suite Started (%sslow.phpt, 1 test)
Test Preparation Started (%sslow.phpt)
Test Prepared (%sslow.phpt)
Child Process Started (FILE section of a PHPT test)
Child Process Finished (FILE section of a PHPT test, %s)
Test Errored (%sslow.phpt)
This test was aborted because the time limit of 1 second for the test run was exceeded
Test Finished (%sslow.phpt)
Test Runner Time Limit Exceeded (1 second)
Test Suite Finished (%sslow.phpt, 1 test)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
