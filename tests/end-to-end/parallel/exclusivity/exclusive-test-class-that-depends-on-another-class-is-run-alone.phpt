--TEST--
phpunit --parallel=3 runs a test class that is attributed with #[DoNotRunInParallel] and depends on another test class alone, once that test class has been run
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = '--display-phpunit-notices';
$_SERVER['argv'][] = __DIR__ . '/_files/dependency/';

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

There was 1 PHPUnit test runner notice:

1) The tests of class PHPUnit\TestFixture\ParallelExclusivity\Dependency\BExclusiveTest are run in the main process instead of a parallel worker because test PHPUnit\TestFixture\ParallelExclusivity\Dependency\BExclusiveTest::testOne depends on PHPUnit\TestFixture\ParallelExclusivity\Dependency\AOrdinaryTest::class, a test of another class

OK, but there were issues!
Tests: 3, Assertions: 3, PHPUnit Notices: 1.
bool(true)
bool(true)
