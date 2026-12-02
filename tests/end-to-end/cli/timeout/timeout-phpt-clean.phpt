--TEST--
The --timeout CLI option runs the CLEAN section of a PHPT test whose process was terminated because the time limit for the test run was exceeded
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
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/slow-with-clean.phpt';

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
Test Suite Started (%sslow-with-clean.phpt, 1 test)
Test Preparation Started (%sslow-with-clean.phpt)
Test Prepared (%sslow-with-clean.phpt)
Child Process Started (FILE section of a PHPT test)
Child Process Finished (FILE section of a PHPT test, %s)
Test Errored (%sslow-with-clean.phpt)
This test was aborted because the time limit of 1 second for the test run was exceeded
Child Process Started (CLEAN section of a PHPT test)
Child Process Finished (CLEAN section of a PHPT test)
Test Finished (%sslow-with-clean.phpt)
Test Runner Time Limit Exceeded (1 second)
Test Suite Finished (%sslow-with-clean.phpt, 1 test)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
