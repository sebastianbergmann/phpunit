--TEST--
A test run that is not started has no record and no receipt when a PHPUnit extension replaces the output and compact output is used
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/extension-replace-output-compact/phpunit.xml';
$_SERVER['argv'][] = '--test-id-filter-file';
$_SERVER['argv'][] = 'does-not-exist.txt';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Test ID filter file "does-not-exist.txt" not found
