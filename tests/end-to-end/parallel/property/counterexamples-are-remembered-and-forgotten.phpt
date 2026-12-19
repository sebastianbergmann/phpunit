--TEST--
phpunit --parallel=2 remembers the counterexample of a property that is falsified in a worker in the test run history, and forgets the one of a property that holds
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../bootstrap.php';

require __DIR__ . '/../../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-parallel-counterexamples-are-remembered-and-forgotten-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$historyFile = $cacheDirectory . '/test-run-history';

write_test_run_history(
    $historyFile,
    [
        'counterexamples' => [
            'PHPUnit\TestFixture\ParallelProperty\RememberedCounterexampleTest::testHolds' => [[0, 5]],
        ],
    ],
);

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testHolds|testSumIsAtMostTen';
$_SERVER['argv'][] = __DIR__ . '/_files/RememberedCounterexampleTest.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$data = read_test_run_history($historyFile);

foreach ($data['counterexamples'] as $test => $choiceSequence) {
    print $test . ': ' . json_encode($choiceSequence) . PHP_EOL;
}

unlink($historyFile);
rmdir($cacheDirectory);
--EXPECT--
PHPUnit\TestFixture\ParallelProperty\RememberedCounterexampleTest::testSumIsAtMostTen: [[0,11]]
