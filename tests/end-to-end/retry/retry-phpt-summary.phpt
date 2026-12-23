--TEST--
A PHPT test that passed after retrying is listed in the test result summary
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

putenv('PHPUNIT_TEST_MARKER=' . create_temporary_directory() . '/marker');

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--retry';
$_SERVER['argv'][] = '3';
$_SERVER['argv'][] = realpath(__DIR__ . '/_files/RetryFlakyPhpt.phpt');

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 retried test:

1) %sRetryFlakyPhpt.phpt
1 failed attempt

OK (1 test, 1 assertion)
