--TEST--
A worker that runs more than one part of a test class invokes its data provider only once
--FILE--
<?php declare(strict_types=1);
$directory = sys_get_temp_dir() . '/' . uniqid('phpunit_', true);

mkdir($directory);

putenv('PHPUNIT_DIVIDED_TEST_CLASS_DIRECTORY=' . $directory);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--display-deprecations';
$_SERVER['argv'][] = __DIR__ . '/_files/BlockingTest.php';
$_SERVER['argv'][] = __DIR__ . '/_files/DataProviderWithSideEffectTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($directory . '/one');
unlink($directory . '/two');
rmdir($directory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

.DD                                                                 3 / 3 (100%)

Time: %s, Memory: %s

2 tests triggered 1 deprecation:

1) %sDataProviderWithSideEffectTest.php:%d
deprecation in data provider

Triggered by:

* PHPUnit\TestFixture\ParallelDividedTestClass\DataProviderWithSideEffectTest::testProvided#one
  %sDataProviderWithSideEffectTest.php:%d

* PHPUnit\TestFixture\ParallelDividedTestClass\DataProviderWithSideEffectTest::testProvided#two
  %sDataProviderWithSideEffectTest.php:%d

OK, but there were issues!
Tests: 3, Assertions: 3, Deprecations: 1.
