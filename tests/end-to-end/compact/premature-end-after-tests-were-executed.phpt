--TEST--
The compact output has a receipt when the PHP process ends while the result of the test run is reported
--FILE--
<?php declare(strict_types=1);
use PHPUnit\TestFixture\PrematureEnd\StreamThatEndsThePhpProcess;

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--testdox-text';
$_SERVER['argv'][] = 'ends-php-process://directory/logfile';
$_SERVER['argv'][] = __DIR__ . '/../_files/premature-end/SuccessTest.php';

require __DIR__ . '/../../bootstrap.php';
require __DIR__ . '/../_files/premature-end/StreamThatEndsThePhpProcess.php';

stream_wrapper_register('ends-php-process', StreamThatEndsThePhpProcess::class);

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s


--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process while the result of the test run was reported.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact --testdox-text ends-php-process://directory/logfile %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: %s seconds
Shell exit code: 2
Tests: 1 run, 1 assertion
