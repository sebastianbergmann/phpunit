--TEST--
An extension has access to the outcome of a test run that is not started because a test file cannot be loaded
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/outcome-of-test-run/phpunit.xml';
$_SERVER['argv'][] = __DIR__ . '/../../_files/abstract/with-test-suffix/AbstractTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
Class PHPUnit\TestFixture\AbstractTest declared in %sAbstractTest.php is abstract
status: not-started
shell exit code: 1
tests run: 0
failed tests: 0
warnings triggered by tests: 0
warnings triggered by the test runner: 0
