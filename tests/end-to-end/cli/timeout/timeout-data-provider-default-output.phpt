--TEST--
The message about the exceeded time limit for the test run is separated from the result when no test was run
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowDataProviderTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

The time limit of 1 second for the test run was exceeded.

There was 1 PHPUnit error:

1) PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne
The data provider PHPUnit\TestFixture\Timeout\SlowDataProviderTest::provider specified for PHPUnit\TestFixture\Timeout\SlowDataProviderTest::testOne is invalid
This data provider was aborted because the time limit of 1 second for the test run was exceeded
%sSlowDataProviderTest.php:23

%sSlowDataProviderTest.php:%d

No tests executed!
