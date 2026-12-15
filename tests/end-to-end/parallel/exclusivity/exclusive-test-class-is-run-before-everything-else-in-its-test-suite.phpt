--TEST--
phpunit --parallel=2 runs a test class that is attributed with #[DoNotRunInParallel] before everything else in its test suite, but after the test suites that precede it
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/test-suites/phpunit.xml';
$_SERVER['argv'][] = '--parallel=2';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$lines = file($log, FILE_IGNORE_NEW_LINES);

unlink($log);

print implode("\n", $lines) . "\n";
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %sphpunit.xml
Parallel:      2 workers

....                                                                4 / 4 (100%)

Time: %s, Memory: %s

OK (4 tests, 4 assertions)
start XExclusiveTest in test suite one
end XExclusiveTest in test suite one
start OrdinaryTest in test suite one
end OrdinaryTest in test suite one
start XExclusiveTest in test suite two
end XExclusiveTest in test suite two
start OrdinaryTest in test suite two
end OrdinaryTest in test suite two
