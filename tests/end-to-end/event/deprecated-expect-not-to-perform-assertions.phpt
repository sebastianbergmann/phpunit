--TEST--
The right events are emitted in the right order for a test that uses the deprecated expectNotToPerformAssertions() method
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/DeprecatedExpectNotToPerformAssertionsTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest::testExpectNotToPerformAssertions)
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest::testExpectNotToPerformAssertions)
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest::testExpectNotToPerformAssertions)
expectNotToPerformAssertions() is deprecated and will be removed in PHPUnit 15. Use the #[DoesNotPerformAssertions] attribute instead.
Test Passed (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest::testExpectNotToPerformAssertions)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest::testExpectNotToPerformAssertions)
Test Suite Finished (PHPUnit\TestFixture\Event\DeprecatedExpectNotToPerformAssertionsTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
