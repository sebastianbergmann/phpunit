--TEST--
The use of a deprecated attribute for dealing with global state is reported once for a test that is run in a separate process
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/DeprecatedPreserveGlobalStateInSeparateProcessTest.php';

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
Test Suite Started (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest::testOne)
Child Process Started (test requiring process isolation)
Child Process Finished (test requiring process isolation)
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest::testOne)
The #[PreserveGlobalState] attribute is deprecated and will be removed in PHPUnit 15.
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest::testOne)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest::testOne)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\Event\DeprecatedPreserveGlobalStateInSeparateProcessTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
