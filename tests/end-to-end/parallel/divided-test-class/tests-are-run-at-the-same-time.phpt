--TEST--
phpunit --parallel=2 runs tests of a test class that is attributed with #[RunTestsInParallel] at the same time
--FILE--
<?php declare(strict_types=1);
$directory = sys_get_temp_dir() . '/' . uniqid('phpunit_', true);

mkdir($directory);

putenv('PHPUNIT_DIVIDED_TEST_CLASS_DIRECTORY=' . $directory);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/SimultaneousTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($directory . '/one');
unlink($directory . '/two');
rmdir($directory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

..                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK (2 tests, 2 assertions)
