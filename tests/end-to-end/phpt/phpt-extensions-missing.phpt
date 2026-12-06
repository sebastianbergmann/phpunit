--TEST--
PHPT runner skips a test that requires an extension that is not loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-extensions-missing.phpt';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (%s%ephpt-extensions-missing.phpt, 1 test)
Test Preparation Started (%s%ephpt-extensions-missing.phpt)
Test Prepared (%s%ephpt-extensions-missing.phpt)
Test Skipped (%s%ephpt-extensions-missing.phpt)
Required extension missing: this_extension_does_not_exist
Test Finished (%s%ephpt-extensions-missing.phpt)
Test Suite Finished (%s%ephpt-extensions-missing.phpt, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
