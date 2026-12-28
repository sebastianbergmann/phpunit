--TEST--
DataProviderClosure: generator returned by closure throws an exception
--SKIPIF--
<?php declare(strict_types=1);
if (version_compare('8.5.0', PHP_VERSION, '>')) {
    print 'skip: PHP >= 8.5 is required.';
}
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../_files/data-provider/ClosureGeneratorThrowsExceptionTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 PHPUnit error:

1) PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testOne
The data provider specified for PHPUnit\TestFixture\DataProvider\ClosureGeneratorThrowsExceptionTest::testOne is invalid
RuntimeException: generator failed
%sClosureGeneratorThrowsExceptionTest.php:23

%sClosureGeneratorThrowsExceptionTest.php:25

ERRORS!
Tests: 1, Assertions: 1, Errors: 1.
