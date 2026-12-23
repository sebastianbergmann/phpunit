--TEST--
phpunit --parallel=2 reports an error in setUpBeforeClass() once for a test class whose tests are divided among workers
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/ErrorBeforeFirstTestTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

EEEE                                                                4 / 4 (100%)

Time: %s, Memory: %s

There was 1 error:

1) PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestTest
RuntimeException: message

%sErrorBeforeFirstTestTest.php:%d

ERRORS!
Tests: 4, Assertions: 0, Errors: 1.
