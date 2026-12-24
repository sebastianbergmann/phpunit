--TEST--
An issue that is triggered while a test that is run in a separate process prevents code from being autoloaded is reported
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--display-warnings';
$_SERVER['argv'][] = __DIR__ . '/_files/IssueTriggeredWhileCodeCannotBeAutoloadedTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

W                                                                   1 / 1 (100%)

Time: %s, Memory: %s

1 test triggered 1 warning:

1) %sIssueTriggeredWhileCodeCannotBeAutoloadedTest.php:%d
warning

OK, but there were issues!
Tests: 1, Assertions: 1, Warnings: 1, Deprecations: 1.
