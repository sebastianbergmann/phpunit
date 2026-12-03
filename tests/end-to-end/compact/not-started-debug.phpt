--TEST--
A test run that is not started has no record and no receipt when --debug is used together with --compact
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = 'does-not-exist.php';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/unit/StatusTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cannot open bootstrap script "does-not-exist.php"
