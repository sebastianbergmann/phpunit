--TEST--
An extension is not notified of the outcome of a test run that is not started before the extensions are loaded
--FILE--
<?php declare(strict_types=1);
// a directory cannot be created below a file
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/outcome-of-test-run/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __FILE__ . DIRECTORY_SEPARATOR . 'cache';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cache directory "%soutcome-of-test-run-not-started-before-extensions-are-loaded.phpt%ecache" cannot be created
