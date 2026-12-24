--TEST--
An extension receives the events it subscribes to when nothing else receives them (process isolation)
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--process-isolation';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/events-received-only-by-extension/phpunit.xml';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECT--
testOne: setUp() called
Test stub created for Countable
testTwo: setUp() called
Test stub created for Countable
