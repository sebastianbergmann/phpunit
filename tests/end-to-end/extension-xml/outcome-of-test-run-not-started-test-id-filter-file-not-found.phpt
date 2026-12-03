--TEST--
An extension has access to the outcome of a test run that is not started because the test ID filter file does not exist
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/outcome-of-test-run/phpunit.xml';
$_SERVER['argv'][] = '--test-id-filter-file';
$_SERVER['argv'][] = 'does-not-exist.txt';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Test ID filter file "does-not-exist.txt" not found
status: not-started
shell exit code: 2
tests run: 0
failed tests: 0
warnings triggered by tests: 0
warnings triggered by the test runner: 0
