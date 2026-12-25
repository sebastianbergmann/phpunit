--TEST--
https://github.com/sebastianbergmann/phpunit/issues/1335
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/1335/bootstrap1335.php';
$_SERVER['argv'][] = __DIR__ . '/1335/Issue1335Test.php';

require_once __DIR__ . '/../../bootstrap.php';
(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

DDDDDDDDDDDD                                                      12 / 12 (100%)

Time: %s, Memory: %s

OK, but there were issues!
Tests: 12, Assertions: 12, PHPUnit Deprecations: 12.
