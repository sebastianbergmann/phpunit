--TEST--
The right events are emitted in the right order for a test that uses a data provider closure that returns a generator that throws an exception
--SKIPIF--
<?php declare(strict_types=1);
if (version_compare('8.5.0', PHP_VERSION, '>')) {
    print 'skip: PHP >= 8.5 is required.';
}
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/../_files/data-provider/ClosureGeneratorThrowsExceptionTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Data Provider Method Finished for PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testOne:
Test Triggered PHPUnit Error (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testOne)
The data provider specified for PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testOne is invalid
RuntimeException: generator failed
%sClosureGeneratorThrowsExceptionTest.php:23
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testTwo)
Test Prepared (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testTwo)
Test Passed (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testTwo)
Test Finished (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testTwo)
Test Suite Finished (PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)
