--TEST--
The location of an exception that is thrown by code used by a data provider is reported
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/ExceptionInHelperTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There were 4 PHPUnit errors:

1) PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithProviderThatReturns
The data provider PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::providerThatReturns specified for PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithProviderThatReturns is invalid
RuntimeException: message from helper
%sThrowingHelper.php:20
%sExceptionInHelperTest.php:21

%sExceptionInHelperTest.php:42

2) PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithProviderThatYields
The data provider specified for PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithProviderThatYields is invalid
RuntimeException: message from helper
%sThrowingHelper.php:20
%sExceptionInHelperTest.php:28

%sExceptionInHelperTest.php:48

3) PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithPreviousException
The data provider PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::providerWithPreviousException specified for PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithPreviousException is invalid
RuntimeException: message from helper
%sThrowingHelper.php:27
%sExceptionInHelperTest.php:33

%sExceptionInHelperTest.php:54

4) PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithFailedAssertion
The data provider PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::providerWithFailedAssertion specified for PHPUnit\TestFixture\DataProvider\ExceptionInHelperTest::testWithFailedAssertion is invalid
message from assertion
%sThrowingHelper.php:32
%sExceptionInHelperTest.php:38

%sExceptionInHelperTest.php:60

ERRORS!
Tests: 1, Assertions: 1, Errors: 4.
