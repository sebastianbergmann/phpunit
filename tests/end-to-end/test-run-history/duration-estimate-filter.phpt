--TEST--
The estimate of how long running the tests will take only considers the tests that are selected
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-duration-estimate-filter-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

file_put_contents(
    $cacheDirectory . '/test-run-history',
    json_encode(
        [
            'version' => 2,
            'defects' => [
            ],
            'times' => [
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testOne' => 60,
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\FirstTest::testTwo' => 30.5,
                'PHPUnit\TestFixture\TestRunHistory\DurationEstimate\SecondTest::testThree' => 45,
            ],
        ],
    ),
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/duration-estimate/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testThree';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($cacheDirectory . '/test-run-history');
rmdir($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s
Estimate:      about 45 seconds

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

OK (1 test, 1 assertion)
