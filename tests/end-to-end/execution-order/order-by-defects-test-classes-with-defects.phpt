--TEST--
Order by defects (with test run history): Test classes with defects
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require_once __DIR__ . '/../../_files/create_temporary_directory.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = create_temporary_directory();

write_test_run_history($cacheDirectory . '/test-run-history', require __DIR__ . '/fixture/test-classes-with-defects/test-run-history.php');

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--order-by';
$_SERVER['argv'][] = 'defects';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/fixture/test-classes-with-defects';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (8 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (8 tests)
Test Suite Started (CLI Arguments, 8 tests)
Test Suite Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest, 4 tests)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree)
Test Errored (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree)
message
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testThree)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo)
Test Failed (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo)
Failed asserting that false is true.
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testTwo)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testOne)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testOne)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testOne)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testFour)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testFour)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testFour)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest::testFour)
Test Suite Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BarTest, 4 tests)
Test Suite Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest, 4 tests)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree)
Test Errored (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree)
message
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testThree)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo)
Test Failed (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo)
Failed asserting that false is true.
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testTwo)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testOne)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testOne)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testOne)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testFour)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testFour)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testFour)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest::testFour)
Test Suite Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\BazTest, 4 tests)
Test Suite Finished (CLI Arguments, 8 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)
