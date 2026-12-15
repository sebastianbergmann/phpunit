--TEST--
phpunit --parallel=3 runs a test class that is attributed with #[DoNotRunInParallel] and is run in a separate process alone
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = __DIR__ . '/_files/separate-process/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$lines = file($log, FILE_IGNORE_NEW_LINES);

unlink($log);

$start = array_search('start BExclusiveTest', $lines, true);

var_dump($lines[$start + 1] === 'end BExclusiveTest');
var_dump(array_search('end AOrdinaryTest', $lines, true) < $start);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      3 workers

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 3 assertions)
bool(true)
bool(true)
