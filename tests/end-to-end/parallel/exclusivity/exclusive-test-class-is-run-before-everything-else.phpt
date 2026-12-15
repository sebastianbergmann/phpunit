--TEST--
phpunit --parallel=2 runs the test classes that are attributed with #[DoNotRunInParallel] one at a time and before everything else, and reports them when it is their turn
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--testdox';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = __DIR__ . '/_files/runs-first/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$lines = file($log, FILE_IGNORE_NEW_LINES);

unlink($log);

print implode("\n", array_slice($lines, 0, 4)) . "\n";

$others = array_slice($lines, 4);

sort($others);

print implode("\n", $others) . "\n";
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers
Random Seed:   1234

.......                                                             7 / 7 (100%)

Time: %s, Memory: %s

AOrdinary (PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\AOrdinary)
 ✔ One

BSeparate Process (PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\BSeparateProcess)
 ✔ One

CExclusive (PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\CExclusive)
 ✔ One

DExclusive (PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\DExclusive)
 ✔ That is retried
 ✔ That is property

EOrdinary (PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\EOrdinary)
 ✔ One

There was 1 retried test:

1) PHPUnit\TestFixture\ParallelExclusivity\RunsFirst\DExclusiveTest::testThatIsRetried
1 failed attempt

OK (7 tests, 16 assertions)
start CExclusiveTest
end CExclusiveTest
start DExclusiveTest
end DExclusiveTest
end AOrdinaryTest
end BSeparateProcessTest
end EOrdinaryTest
end ordinary.phpt
start AOrdinaryTest
start BSeparateProcessTest
start EOrdinaryTest
start ordinary.phpt
