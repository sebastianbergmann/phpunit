--TEST--
phpunit --parallel=2 does not divide a test class with a test that depends on a test of another test class
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--display-phpunit-notices';
$_SERVER['argv'][] = __DIR__ . '/_files/OtherTest.php';
$_SERVER['argv'][] = __DIR__ . '/_files/DependsOnOtherClassTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

There were 2 PHPUnit test runner notices:

1) The tests of class PHPUnit\TestFixture\ParallelDividedTestClass\OtherTest are run in the main process instead of a parallel worker because test PHPUnit\TestFixture\ParallelDividedTestClass\DependsOnOtherClassTest::testTwo depends on PHPUnit\TestFixture\ParallelDividedTestClass\OtherTest::testOne, a test of this class

2) The tests of class PHPUnit\TestFixture\ParallelDividedTestClass\DependsOnOtherClassTest are run in the main process instead of a parallel worker because test PHPUnit\TestFixture\ParallelDividedTestClass\DependsOnOtherClassTest::testTwo depends on PHPUnit\TestFixture\ParallelDividedTestClass\OtherTest::testOne, a test of another class

OK, but there were issues!
Tests: 3, Assertions: 3, PHPUnit Notices: 2.
