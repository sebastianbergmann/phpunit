--TEST--
The default output names the option that stopped the test run and its summary does not say OK when the test run was stopped before every selected test was run
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--stop-on-skipped';
$_SERVER['argv'][] = __DIR__ . '/../../_files/stop-on-fail-on/SkippedTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

S

The test run was stopped by --stop-on-skipped.

Time: %s, Memory: %s

STOPPED!
Tests: 1, Assertions: 0, Skipped: 1.
