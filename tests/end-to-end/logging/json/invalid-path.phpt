--TEST--
phpunit --log-json /not/a/directory/result.json ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = __FILE__ . '/result.json';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 PHPUnit test runner warning:

1) Cannot log result of the test run in JSON format to "%s": Directory "%s" does not exist and could not be created

OK, but there were issues!
Tests: 1, Assertions: 1, PHPUnit Warnings: 1.
