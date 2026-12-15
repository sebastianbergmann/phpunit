--TEST--
phpunit --parallel=2 checks the properties of a class that is run in the main process because one of its tests depends on another class
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/main-process/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers
Random Seed:   1234

..F.                                                                4 / 4 (100%)

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\ParallelProperty\RunsInMainProcessTest::testSumIsAtMostTen
Failed asserting that 11 is equal to 10 or is less than 10.

Property falsified after 2 examples, counterexample shrunk in 4 steps:

    $a = 0;
    $b = 11;

%sRunsInMainProcessTest.php:%d

FAILURES!
Tests: 4, Assertions: 25, Failures: 1, PHPUnit Notices: 1.
