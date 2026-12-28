--TEST--
Names of constants, global variables, and keys of superglobal variables that contain special characters are preserved for a test that is run in a separate process
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/process-isolation-names-with-special-characters';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s

DDD                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK, but there were issues!
Tests: 3, Assertions: 8, PHPUnit Deprecations: 3.
