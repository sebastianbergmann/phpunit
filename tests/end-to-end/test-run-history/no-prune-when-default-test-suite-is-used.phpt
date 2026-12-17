--TEST--
A test run that only runs the default test suite does not prune test run history entries of tests it did not run
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-no-prune-when-default-test-suite-is-used-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$historyFile = $cacheDirectory . '/test-run-history';

write_test_run_history(
    $historyFile,
    [
        'defects' => ['StaleTest::testGone' => 7],
        'times'   => ['StaleTest::testGone' => 1.5],
    ],
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/prune-with-default-test-suite/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--no-output';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$data = read_test_run_history($historyFile);

$times = array_keys($data['times']);

sort($times);

print "times:\n";

foreach ($times as $key) {
    print '  ' . $key . "\n";
}

unlink($historyFile);
rmdir($cacheDirectory);
--EXPECT--
times:
  PHPUnit\TestFixture\TestRunHistory\PruneWithDefaultTestSuite\FirstTest::testOne
  StaleTest::testGone
