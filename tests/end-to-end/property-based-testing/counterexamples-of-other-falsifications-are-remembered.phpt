--TEST--
The counterexamples of the other ways in which a property was falsified are remembered in the test run history after its minimal counterexample
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-counterexamples-of-other-falsifications-are-remembered-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$historyFile = $cacheDirectory . '/test-run-history';

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testIsFalsifiedInTwoWays';
$_SERVER['argv'][] = __DIR__ . '/_files/OtherFalsificationsTest.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$data = read_test_run_history($historyFile);

foreach ($data['counterexamples'] as $test => $choiceSequences) {
    print $test . ': ' . json_encode($choiceSequences) . PHP_EOL;
}

unlink($historyFile);
rmdir($cacheDirectory);
--EXPECTF--
PHPUnit\TestFixture\PropertyBasedTesting\OtherFalsificationsTest::testIsFalsifiedInTwoWays: [[500],[%d]]
