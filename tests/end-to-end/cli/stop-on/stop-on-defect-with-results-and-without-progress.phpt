--TEST--
The default output names the option that stopped the test run when no progress is printed
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--stop-on-defect';
$_SERVER['argv'][] = __DIR__ . '/../../_files/stop-on-fail-on/FailureTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

The test run was stopped by --stop-on-defect.

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\TestRunnerStopping\FailureTest::testOne
Failed asserting that false is true.

%sFailureTest.php:%d

FAILURES!
Tests: 1, Assertions: 1, Failures: 1.
