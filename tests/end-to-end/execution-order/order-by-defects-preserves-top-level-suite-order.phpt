--TEST--
Order by defects (with test run history): Top-level testsuite order is preserved when child suites contain equally-weighted defects
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require_once __DIR__ . '/../../_files/create_temporary_directory.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = create_temporary_directory();

write_test_run_history($cacheDirectory . '/test-run-history', require __DIR__ . '/fixture/two-suites-with-defects/test-run-history.php');

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/fixture/two-suites-with-defects/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--debug';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (2 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (2 tests)
Test Suite Started (%s, 2 tests)
Test Suite Started (unit, 1 test)
Test Suite Started (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest::testOne)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest::testOne)
Test Failed (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest::testOne)
Failed asserting that false is true.
Test Finished (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\UnitTest, 1 test)
Test Suite Finished (unit, 1 test)
Test Suite Started (end-to-end, 1 test)
Test Suite Started (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest::testOne)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest::testOne)
Test Failed (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest::testOne)
Failed asserting that false is true.
Test Finished (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\ExecutionOrder\TwoSuites\EndToEndTest, 1 test)
Test Suite Finished (end-to-end, 1 test)
Test Suite Finished (%s, 2 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 1)
