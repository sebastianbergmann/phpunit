--TEST--
Bootstrap scripts specific to test suites are loaded for all test suites when the default test suite is ignored using --all
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/../../_files/bootstrap-for-test-suite/default-test-suite.xml';
$_SERVER['argv'][] = '--all';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s)
Test Runner Configured
Bootstrap Finished (%stests/bootstrap/bootstrap.php)
Bootstrap Finished (%stests/bootstrap/bootstrap_one.php)
Bootstrap Finished (%stests/bootstrap/bootstrap_two.php)
Event Facade Sealed
Test Suite Loaded (2 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (2 tests)
Test Suite Started (%sdefault-test-suite.xml, 2 tests)
Test Suite Started (one, 1 test)
Test Suite Started (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest::testOne)
Test Prepared (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest::testOne)
Test Passed (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest::testOne)
Test Finished (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\BootstrapForTestSuite\OneTest, 1 test)
Test Suite Finished (one, 1 test)
Test Suite Started (two, 1 test)
Test Suite Started (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest::testTwo)
Test Prepared (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest::testTwo)
Test Passed (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest::testTwo)
Test Finished (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest::testTwo)
Test Suite Finished (PHPUnit\TestFixture\BootstrapForTestSuite\TwoTest, 1 test)
Test Suite Finished (two, 1 test)
Test Suite Finished (%sdefault-test-suite.xml, 2 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
