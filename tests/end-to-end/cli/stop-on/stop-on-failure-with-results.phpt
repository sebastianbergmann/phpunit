--TEST--
The default output names the option that stopped the test run when a test failed
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--stop-on-failure';
$_SERVER['argv'][] = __DIR__ . '/../../_files/stop-on-fail-on/FailureTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

F

The test run was stopped by --stop-on-failure.

Time: %s, Memory: %s

There was 1 failure:

1) PHPUnit\TestFixture\TestRunnerStopping\FailureTest::testOne
Failed asserting that false is true.

%sFailureTest.php:%d

FAILURES!
Tests: 1, Assertions: 1, Failures: 1.
