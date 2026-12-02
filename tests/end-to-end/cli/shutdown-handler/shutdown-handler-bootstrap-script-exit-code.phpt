--TEST--
Shutdown Handler: process exits with exit code 2 when a bootstrap script calls exit(0)
--FILE--
<?php declare(strict_types=1);

$process = proc_open(
    [
        PHP_BINARY,
        __DIR__ . '/../../../../phpunit',
        '--do-not-record-test-run-history',
        '--no-configuration',
        '--bootstrap',
        __DIR__ . '/../../_files/premature-end/bootstrap-that-ends-the-php-process.php',
        __DIR__ . '/../../_files/premature-end/ExitAfterOtherTestsTest.php',
    ],
    [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
);

stream_get_contents($pipes[1]);
fclose($pipes[1]);

stream_get_contents($pipes[2]);
fclose($pipes[2]);

$exitCode = proc_close($process);

print 'Exit code: ' . $exitCode . PHP_EOL;
--EXPECT--
Exit code: 2
