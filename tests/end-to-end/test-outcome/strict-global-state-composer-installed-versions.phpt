--TEST--
A test is not considered risky when it uses Composer\InstalledVersions, and the data of this class is restored after the test
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--static-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = __DIR__ . '/../_files/strict-global-state/tests/ComposerInstalledVersionsTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK, but there were issues!
Tests: 3, Assertions: 3, PHPUnit Deprecations: 2.
