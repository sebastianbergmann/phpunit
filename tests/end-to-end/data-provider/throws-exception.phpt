--TEST--
DataProvider: provider throws an exception
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../_files/data-provider/ThrowsExceptionTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

There was 1 PHPUnit error:

1) PHPUnit\TestFixture\DataProvider\ThrowsExceptionTest::testOne
The data provider PHPUnit\TestFixture\DataProvider\ThrowsExceptionTest::values specified for PHPUnit\TestFixture\DataProvider\ThrowsExceptionTest::testOne is invalid
RuntimeException: provider failed
%sThrowsExceptionTest.php:20

%sThrowsExceptionTest.php:24

--

There was 1 PHPUnit test runner warning:

1) No tests found in class "PHPUnit\TestFixture\DataProvider\ThrowsExceptionTest".

No tests executed!
