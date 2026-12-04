--TEST--
--warm-coverage-cache caches the result of the static analysis that a test run with the configured code coverage driver uses
--FILE--
<?php declare(strict_types=1);
$run = static function (string ...$arguments): string
{
    $process = proc_open(
        [
            PHP_BINARY,
            __DIR__ . '/../../../phpunit',
            '--do-not-record-test-run-history',
            '--configuration',
            __DIR__ . '/_files/code-coverage-driver/phpunit-with-driver-that-does-not-depend-on-compilation.xml',
            ...$arguments,
        ],
        [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
    );

    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

    fclose($pipes[1]);
    fclose($pipes[2]);

    proc_close($process);

    return $output;
};

// the test run caches the result of the static analysis that it uses
$run('--no-output');

// that result is what the cache is warmed with
print $run('--warm-coverage-cache');
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../_files/delete_directory.php';

delete_directory(__DIR__ . '/_files/code-coverage-driver/.phpunit.cache.driver-that-does-not-depend-on-compilation');
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Warming cache for static analysis ... [%s]

1 file processed, 1 cache hit, 0 cache misses
