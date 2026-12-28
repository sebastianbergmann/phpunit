--TEST--
phpunit --parallel=2 does not create temporary files that other users can access
--SKIPIF--
<?php declare(strict_types=1);
if (PHP_OS_FAMILY === 'Windows') {
    print 'skip: Permissions are not represented by file modes on Windows';
}
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../_files/create_temporary_directory.php';

$temporaryDirectory = create_temporary_directory();

putenv('TMPDIR=' . $temporaryDirectory);

// the permissions of files must not depend on what the user configured
umask(0);

$process = proc_open(
    [
        PHP_BINARY,
        __DIR__ . '/../../../../phpunit',
        '--do-not-record-test-run-history',
        '--no-configuration',
        '--parallel=2',
        __DIR__ . '/_files/permissions',
    ],
    [1 => ['pipe', 'w']],
    $pipes,
);

print stream_get_contents($pipes[1]);

fclose($pipes[1]);
proc_close($process);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 5 assertions)
