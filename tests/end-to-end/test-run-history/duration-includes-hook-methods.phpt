--TEST--
The time that is spent in before-test methods is recorded for the test, that in before-first-test and after-last-test methods for the test class
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-duration-includes-hook-methods-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$historyFile = $cacheDirectory . '/test-run-history';

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = __DIR__ . '/_files/test-class-hook-methods/TestClassHookMethodsTest.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$times = read_test_run_history($historyFile)['times'];

ksort($times);

var_dump(array_keys($times));
var_dump($times['PHPUnit\TestFixture\TestRunHistory\TestClassHookMethodsTest'] >= 0.04);
var_dump($times['PHPUnit\TestFixture\TestRunHistory\TestClassHookMethodsTest::testOne'] >= 0.02);

unlink($historyFile);
rmdir($cacheDirectory);
--EXPECT--
array(2) {
  [0]=>
  string(59) "PHPUnit\TestFixture\TestRunHistory\TestClassHookMethodsTest"
  [1]=>
  string(68) "PHPUnit\TestFixture\TestRunHistory\TestClassHookMethodsTest::testOne"
}
bool(true)
bool(true)
