--TEST--
phpunit --parallel=2 reports an error in setUpBeforeClass() that only occurs for one part of a test class for each test of that part
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/ErrorBeforeFirstTestOfLastPartTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

..EE                                                                4 / 4 (100%)

Time: %s, Memory: %s

There were 2 errors:

1) PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest::testProvided@three with data (3)
RuntimeException: message

%sErrorBeforeFirstTestOfLastPartTest.php:%d

2) PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest::testLast
RuntimeException: message

%sErrorBeforeFirstTestOfLastPartTest.php:%d

ERRORS!
Tests: 4, Assertions: 2, Errors: 2.
