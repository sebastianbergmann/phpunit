--TEST--
Shutdown Handler: exit(0) in a bootstrap script
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/bootstrap-that-ends-the-php-process.php';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/ExitAfterOtherTestsTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Fatal error: Premature end of PHP process while the bootstrap script was loaded.
