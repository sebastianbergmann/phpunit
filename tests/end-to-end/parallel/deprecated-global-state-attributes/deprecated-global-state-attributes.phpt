--TEST--
phpunit --parallel=2 reports the use of a deprecated attribute for dealing with global state once for each test that is run in a worker
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--display-phpunit-deprecations';
$_SERVER['argv'][] = __DIR__ . '/_files/';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

DD                                                                  2 / 2 (100%)

Time: %s, Memory: %s

2 tests triggered 2 PHPUnit deprecations:

1) PHPUnit\TestFixture\ParallelDeprecatedGlobalStateAttributes\ATest::testOne
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.

%sATest.php:%d

2) PHPUnit\TestFixture\ParallelDeprecatedGlobalStateAttributes\BTest::testOne
The #[BackupGlobals] attribute is deprecated and will be removed in PHPUnit 15.

%sBTest.php:%d

OK, but there were issues!
Tests: 2, Assertions: 2, PHPUnit Deprecations: 2.
