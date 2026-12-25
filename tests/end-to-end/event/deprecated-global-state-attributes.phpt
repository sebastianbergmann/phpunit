--TEST--
The right events are emitted in the right order for tests that use deprecated attributes for dealing with global state
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/DeprecatedGlobalStateAttributesTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (4 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (4 tests)
Test Suite Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest, 4 tests)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAttributeOnClass)
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAttributeOnClass)
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAttributeOnClass)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAttributeOnClass)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAttributeOnClass)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testSameAttributeOnClassAndMethod)
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testSameAttributeOnClassAndMethod)
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testSameAttributeOnClassAndMethod)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testSameAttributeOnClassAndMethod)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testSameAttributeOnClassAndMethod)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
The #[BackupStaticProperties] attribute is deprecated and will be removed in PHPUnit 15.
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
The #[ExcludeGlobalVariableFromBackup] attribute is deprecated and will be removed in PHPUnit 15.
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
The #[ExcludeStaticPropertyFromBackup] attribute is deprecated and will be removed in PHPUnit 15.
Test Triggered PHPUnit Deprecation (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
The #[PreserveGlobalState] attribute is deprecated and will be removed in PHPUnit 15.
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testAllAttributes)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testIgnoresPhpunitDeprecations)
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testIgnoresPhpunitDeprecations)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testIgnoresPhpunitDeprecations)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest::testIgnoresPhpunitDeprecations)
Test Suite Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateAttributesTest, 4 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
