--TEST--
The configuration and the PHPUNIT_CHILD_PROCESS constant are available to the bootstrap script in a child process
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/bootstrap-script-in-child-process';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s

DD                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK, but there were issues!
Tests: 2, Assertions: 4, PHPUnit Deprecations: 2.
