--TEST--
phpunit --parallel=3 reports the tests of a test class that is attributed with #[RunTestsInParallel] as a sequential run does
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = __DIR__ . '/_files/DividedTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      3 workers

...F.S                                                              6 / 6 (100%)

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest::testProvided@three with data (3)
Failed asserting that 3 is not identical to 3.

%sDividedTest.php:%d

FAILURES!
Tests: 6, Assertions: 5, Failures: 1, Skipped: 1.
