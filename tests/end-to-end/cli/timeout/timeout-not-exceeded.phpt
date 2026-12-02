--TEST--
The --timeout CLI option has no effect when the test run finishes within the time limit
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '60';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/FastTest.php';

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
Test Suite Started (PHPUnit\TestFixture\Timeout\FastTest, 2 tests)
Test Preparation Started (PHPUnit\TestFixture\Timeout\FastTest::testOne)
Test Prepared (PHPUnit\TestFixture\Timeout\FastTest::testOne)
Test Passed (PHPUnit\TestFixture\Timeout\FastTest::testOne)
Test Finished (PHPUnit\TestFixture\Timeout\FastTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\Timeout\FastTest::testTwo)
Test Prepared (PHPUnit\TestFixture\Timeout\FastTest::testTwo)
Test Passed (PHPUnit\TestFixture\Timeout\FastTest::testTwo)
Test Finished (PHPUnit\TestFixture\Timeout\FastTest::testTwo)
Test Suite Finished (PHPUnit\TestFixture\Timeout\FastTest, 2 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
