--TEST--
A filtered test run does not prune test run history entries of tests it did not run
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-no-prune-on-filtered-run-' . uniqid();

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
$_SERVER['argv'][] = __DIR__ . '/_files/prune/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testOne';
$_SERVER['argv'][] = '--no-output';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$data = read_test_run_history($historyFile);

$defects = array_keys($data['defects']);
$times   = array_keys($data['times']);

sort($defects);
sort($times);

print "defects:\n";

foreach ($defects as $key) {
    print '  ' . $key . "\n";
}

print "times:\n";

foreach ($times as $key) {
    print '  ' . $key . "\n";
}

unlink($historyFile);
rmdir($cacheDirectory);
--EXPECT--
defects:
  StaleTest::testGone
times:
  PHPUnit\TestFixture\TestRunHistory\Prune\PruneTest::testOne
  StaleTest::testGone
