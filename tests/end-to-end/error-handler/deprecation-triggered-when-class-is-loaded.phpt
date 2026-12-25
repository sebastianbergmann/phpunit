--TEST--
The code that uses a class, not Composer's class loader, is identified as the caller of a deprecation that is triggered when the class is loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/deprecation-triggered-when-class-is-loaded';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Bootstrap Finished (%sautoload.php)
Event Facade Sealed
Test Suite Loaded (6 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (6 tests)
Test Suite Started (%sphpunit.xml, 6 tests)
Test Suite Started (default, 6 tests)
Test Suite Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest, 6 tests)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode, issue triggered by first-party code calling into third-party code, suppressed using operator) in %sDeprecatedClassUsedByFirstPartyCode.php:7
DeprecatedClassUsedByFirstPartyCode is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode, issue triggered by first-party code calling into third-party code, suppressed using operator) in %sDeprecatedClassThatUsesDeprecationTrigger.php:4
DeprecatedClassThatUsesDeprecationTrigger is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode, issue triggered by first-party code calling into third-party code, suppressed using operator) in %sDeprecatedClassWhoseExistenceIsChecked.php:7
DeprecatedClassWhoseExistenceIsChecked is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode, issue triggered by first-party code calling into third-party code, suppressed using operator) in %sDeprecatedParentClass.php:7
DeprecatedParentClass is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode, issue triggered by test code calling into third-party code, suppressed using operator) in %sDeprecatedClassUsedByTestCode.php:7
DeprecatedClassUsedByTestCode is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode)
Test Preparation Started (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByThirdPartyCode)
Test Prepared (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByThirdPartyCode)
Test Triggered Deprecation (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByThirdPartyCode, issue triggered by third-party code calling into third-party code, suppressed using operator) in %sDeprecatedClassUsedByThirdPartyCode.php:7
DeprecatedClassUsedByThirdPartyCode is deprecated
Test Passed (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByThirdPartyCode)
Test Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByThirdPartyCode)
Test Suite Finished (PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest, 6 tests)
Test Suite Finished (default, 6 tests)
Test Suite Finished (%sphpunit.xml, 6 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
