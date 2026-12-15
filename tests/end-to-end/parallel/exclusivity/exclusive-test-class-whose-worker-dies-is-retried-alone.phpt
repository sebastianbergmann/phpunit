--TEST--
phpunit --parallel=2 runs a test class that is attributed with #[DoNotRunInParallel] alone when it is retried because its worker died
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/crash/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$lines = file($log, FILE_IGNORE_NEW_LINES);

unlink($log);

print implode("\n", $lines) . "\n";
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

..                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK (2 tests, 2 assertions)
start BExclusiveTest
start BExclusiveTest
end BExclusiveTest
start AOrdinaryTest
end AOrdinaryTest
