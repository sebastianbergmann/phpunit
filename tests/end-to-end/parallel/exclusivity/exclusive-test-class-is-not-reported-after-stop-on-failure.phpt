--TEST--
phpunit --parallel=2 --stop-on-failure does not report a test class that is attributed with #[DoNotRunInParallel] and has been run before a test that fails, but follows it in the test suite
--FILE--
<?php declare(strict_types=1);
$log = tempnam(sys_get_temp_dir(), 'phpunit_exclusivity_');

putenv('PHPUNIT_TEST_LOG=' . $log);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--stop-on-failure';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = __DIR__ . '/_files/stop-on-failure/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

$lines = file($log, FILE_IGNORE_NEW_LINES);

unlink($log);

print implode("\n", $lines) . "\n";
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

F

The test run was stopped by --stop-on-failure.

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\ParallelExclusivity\StopOnFailure\AFailingTest::testOne
failure

%sAFailingTest.php:%d

FAILURES!
Tests: 1, Assertions: 1, Failures: 1.
BExclusiveTest
AFailingTest
