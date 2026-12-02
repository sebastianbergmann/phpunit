--TEST--
The compact output has a receipt when the PHP process ends because a test exhausts the memory limit
--FILE--
<?php declare(strict_types=1);
// The test runner is run in a process of its own: when code coverage is
// collected for this test, the process of this test collects it when it
// ends, which requires memory that is not available after the memory limit
// was exhausted
$process = proc_open(
    [
        PHP_BINARY,
        __DIR__ . '/../../../phpunit',
        '--do-not-record-test-run-history',
        '--no-configuration',
        '--compact',
        __DIR__ . '/../_files/premature-end/MemoryLimitExhaustedTest.php',
    ],
    [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
);

print stream_get_contents($pipes[1]);
fclose($pipes[1]);

stream_get_contents($pipes[2]);
fclose($pipes[2]);

print 'Exit code: ' . proc_close($process) . PHP_EOL;
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
%A
--- ENDED PREMATURELY
  Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\MemoryLimitExhaustedTest::testThatExhaustsTheMemoryLimit.

--- RECEIPT
Arguments: --do-not-record-test-run-history --no-configuration --compact %s
Working directory: %s
Started: %s
Ended: %s (ended-prematurely)
Duration: %s seconds
Shell exit code: 2
Tests: 1 run, 1 assertion
Exit code: 2
