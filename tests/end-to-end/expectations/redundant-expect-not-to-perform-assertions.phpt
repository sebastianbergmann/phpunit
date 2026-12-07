--TEST--
Calling expectNotToPerformAssertions() in a test that is already expected not to perform assertions triggers a PHPUnit notice
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--display-phpunit-notices';
$_SERVER['argv'][] = __DIR__ . '/_files/RedundantExpectNotToPerformAssertionsTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

DD                                                                  2 / 2 (100%)

Time: %s, Memory: %s

2 tests triggered 2 PHPUnit notices:

1) PHPUnit\TestFixture\RedundantExpectNotToPerformAssertions\RedundantExpectNotToPerformAssertionsTest::testOne
expectNotToPerformAssertions() is redundant because the test is already expected not to perform assertions

%s%eRedundantExpectNotToPerformAssertionsTest.php:18

2) PHPUnit\TestFixture\RedundantExpectNotToPerformAssertions\RedundantExpectNotToPerformAssertionsTest::testTwo
expectNotToPerformAssertions() is redundant because the test is already expected not to perform assertions

%s%eRedundantExpectNotToPerformAssertionsTest.php:23

OK, but there were issues!
Tests: 2, Assertions: 0, PHPUnit Deprecations: 2, PHPUnit Notices: 2.
