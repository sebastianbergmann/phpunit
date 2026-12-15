--TEST--
The estimate of how long running the tests in parallel will take is not shorter than running the test classes with tests that are run in separate processes, one after another, takes
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-duration-estimate-parallel-separate-processes-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

file_put_contents(
    $cacheDirectory . '/test-run-history',
    json_encode(
        [
            'version' => 2,
            'defects' => [
            ],
            'times' => [
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimateSeparateProcesses\FirstTest::testOne' => 50,
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimateSeparateProcesses\SecondTest::testOne' => 45,
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimateSeparateProcesses\ThirdTest::testOne' => 60,
            ],
        ],
    ),
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/duration-estimate-separate-processes/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--parallel';
$_SERVER['argv'][] = '4';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($cacheDirectory . '/test-run-history');
rmdir($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s
Parallel:      4 workers
Estimate:      about 95 seconds

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 3 assertions)
