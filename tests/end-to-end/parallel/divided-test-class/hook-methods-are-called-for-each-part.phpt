--TEST--
phpunit --parallel=2 calls setUpBeforeClass() and tearDownAfterClass() for each part of a test class whose tests are divided among workers
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--log-events-text';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/HookMethodsTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

foreach (file($logfile) as $line) {
    if (str_contains($line, 'Test Method Called') || str_contains($line, 'Test Suite Started') || str_contains($line, 'Test Suite Finished') || str_contains($line, 'Test Passed')) {
        print $line;
    }
}

unlink($logfile);
--EXPECT--
Test Suite Started (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest, 2 tests)
Before First Test Method Called (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::setUpBeforeClass)
Test Passed (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::testOne)
After Last Test Method Called (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::tearDownAfterClass)
Before First Test Method Called (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::setUpBeforeClass)
Test Passed (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::testTwo)
After Last Test Method Called (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest::tearDownAfterClass)
Test Suite Finished (PHPUnit\TestFixture\ParallelDividedTestClass\HookMethodsTest, 2 tests)
