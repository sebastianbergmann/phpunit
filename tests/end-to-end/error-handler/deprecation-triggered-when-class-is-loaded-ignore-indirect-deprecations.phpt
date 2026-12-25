--TEST--
A deprecation that is triggered when a class is loaded for first-party code or test code is reported when indirect deprecations are ignored
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--display-deprecations';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/deprecation-triggered-when-class-is-loaded';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
Configuration: %s

Time: %s, Memory: %s

5 tests triggered 5 deprecations:

1) %sDeprecatedClassUsedByFirstPartyCode.php:7
DeprecatedClassUsedByFirstPartyCode is deprecated

Triggered by:

* PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByFirstPartyCode
  %sDeprecationTest.php:%d

2) %sDeprecatedClassThatUsesDeprecationTrigger.php:4
DeprecatedClassThatUsesDeprecationTrigger is deprecated

Triggered by:

* PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode
  %sDeprecationTest.php:%d

3) %sDeprecatedClassWhoseExistenceIsChecked.php:7
DeprecatedClassWhoseExistenceIsChecked is deprecated

Triggered by:

* PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testExistenceOfClassIsCheckedByFirstPartyCode
  %sDeprecationTest.php:%d

4) %sDeprecatedParentClass.php:7
DeprecatedParentClass is deprecated

Triggered by:

* PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsExtendedByFirstPartyCode
  %sDeprecationTest.php:%d

5) %sDeprecatedClassUsedByTestCode.php:7
DeprecatedClassUsedByTestCode is deprecated

Triggered by:

* PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded\DeprecationTest::testClassIsUsedByTestCode
  %sDeprecationTest.php:%d

OK, but there were issues!
Tests: 6, Assertions: 6, Deprecations: 5.
