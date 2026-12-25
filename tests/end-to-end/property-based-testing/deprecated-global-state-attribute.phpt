--TEST--
The use of a deprecated attribute for dealing with global state is reported once for a property and not for each of its examples
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--display-phpunit-deprecations';
$_SERVER['argv'][] = __DIR__ . '/_files/DeprecatedGlobalStateAttributeTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Random Seed:   1234

DF                                                                  2 / 2 (100%)

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\PropertyBasedTesting\DeprecatedGlobalStateAttributeTest::testIsFalsified
Failed asserting that 0 is not identical to 0.

Property falsified after 1 example with this counterexample:

    $value = 0;

%sDeprecatedGlobalStateAttributeTest.php:%d

--

2 tests triggered 2 PHPUnit deprecations:

1) PHPUnit\TestFixture\PropertyBasedTesting\DeprecatedGlobalStateAttributeTest::testHolds
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.

%sDeprecatedGlobalStateAttributeTest.php:%d

2) PHPUnit\TestFixture\PropertyBasedTesting\DeprecatedGlobalStateAttributeTest::testIsFalsified
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.

%sDeprecatedGlobalStateAttributeTest.php:%d

FAILURES!
Tests: 2, Assertions: 11, Failures: 1, PHPUnit Deprecations: 2.
