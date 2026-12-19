--TEST--
The estimate of how long running the tests in parallel will take is not shorter than the test class that takes the longest
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../bootstrap.php';

require __DIR__ . '/../_files/test-run-history.php';

$cacheDirectory = sys_get_temp_dir() . '/phpunit-duration-estimate-parallel-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

write_test_run_history(
    $cacheDirectory . '/test-run-history',
    [
        'times' => [
            'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testOne' => 60,
            'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testTwo' => 30.5,
            'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\SecondTest::testThree' => 45,
        ],
    ],
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/duration-estimate/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--parallel';
$_SERVER['argv'][] = '4';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($cacheDirectory . '/test-run-history');
rmdir($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s
Parallel:      4 workers
Estimate:      about 91 seconds

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 3 assertions)
