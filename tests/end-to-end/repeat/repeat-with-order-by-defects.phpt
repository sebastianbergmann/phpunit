--TEST--
--repeat works with --order-by=defects
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

$cacheDirectory = create_temporary_directory();

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--repeat';
$_SERVER['argv'][] = '2';
$_SERVER['argv'][] = '--order-by=defects';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/SuccessTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (4 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (4 tests)
Test Suite Started (PHPUnit\TestFixture\Repeat\SuccessTest, 4 tests)
Test Suite for Repeated Test Method Started (PHPUnit\TestFixture\Repeat\SuccessTest::testOne, 2 repetitions)
Test Preparation Started (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 1 of 2))
Test Prepared (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 1 of 2))
Test Passed (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 1 of 2))
Test Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 1 of 2))
Test Preparation Started (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 2 of 2))
Test Prepared (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 2 of 2))
Test Passed (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 2 of 2))
Test Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testOne (repetition 2 of 2))
Test Suite for Repeated Test Method Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testOne, 2 repetitions)
Test Suite for Repeated Test Method Started (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo, 2 repetitions)
Test Preparation Started (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 1 of 2))
Test Prepared (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 1 of 2))
Test Passed (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 1 of 2))
Test Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 1 of 2))
Test Preparation Started (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 2 of 2))
Test Prepared (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 2 of 2))
Test Passed (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 2 of 2))
Test Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo (repetition 2 of 2))
Test Suite for Repeated Test Method Finished (PHPUnit\TestFixture\Repeat\SuccessTest::testTwo, 2 repetitions)
Test Suite Finished (PHPUnit\TestFixture\Repeat\SuccessTest, 4 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
