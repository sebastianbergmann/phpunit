--TEST--
The --timeout CLI option aborts the data provider that is running when the time limit for the test run is exceeded
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowDataProviderTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Data Provider Method Called (PHPUnit\TestFixture\Timeout\SlowDataProviderTest::provider for test method PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne)
Data Provider Method Finished for PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne:
- PHPUnit\TestFixture\Timeout\SlowDataProviderTest::provider
Test Triggered PHPUnit Error (PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne)
The data provider PHPUnit\TestFixture\Timeout\SlowDataProviderTest::provider specified for PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne is invalid
This data provider was aborted because the time limit of 1 second for the test run was exceeded
%sSlowDataProviderTest.php:23
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\Timeout\SlowDataProviderTest, 1 test)
Test Runner Time Limit Exceeded (1 second)
Test Runner Execution Aborted
Test Suite Finished (PHPUnit\TestFixture\Timeout\SlowDataProviderTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
The time limit of 1 second for the test run was exceeded.
PHPUnit Finished (Shell Exit Code: 124)
