--TEST--
The estimate of how long running the tests will take treats a test that was skipped when it was last run as a test that takes no time
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-duration-estimate-skipped-test-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

file_put_contents(
    $cacheDirectory . '/test-run-history',
    json_encode(
        [
            'version' => 2,
            'defects' => [
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testTwo' => 1,
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\SecondTest::testThree' => 1,
            ],
            'times' => [
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testOne' => 60,
            ],
        ],
    ),
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/duration-estimate/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($cacheDirectory . '/test-run-history');
rmdir($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s
Estimate:      about 60 seconds

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 3 assertions)
