--TEST--
Order by defects,duration-ascending (with test run history): the duration sort discards the defect hoist that precedes it
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require_once __DIR__ . '/../../_files/create_temporary_directory.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = create_temporary_directory();

write_test_run_history($cacheDirectory . '/test-run-history', require __DIR__ . '/fixture/test-methods-with-defects/test-run-history.php');

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--order-by';
$_SERVER['argv'][] = 'defects,duration-ascending';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/fixture/test-methods-with-defects';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (4 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (4 tests)
Test Suite Started (CLI Arguments, 4 tests)
Test Suite Started (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest, 4 tests)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testOne)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testOne)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testOne)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testFour)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testFour)
Test Passed (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testFour)
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testFour)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo)
Test Failed (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo)
Failed asserting that false is true.
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testTwo)
Test Preparation Started (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree)
Test Prepared (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree)
Test Errored (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree)
message
Test Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest::testThree)
Test Suite Finished (PHPUnit\TestFixture\ExecutionOrder\Defects\FooTest, 4 tests)
Test Suite Finished (CLI Arguments, 4 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)
