--TEST--
phpunit --parallel=2 neither executes nor obeys files that another user created next to its temporary files
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../_files/create_temporary_directory.php';

$directory          = create_temporary_directory();
$temporaryDirectory = $directory . DIRECTORY_SEPARATOR . 'tmp';
$marker             = $directory . DIRECTORY_SEPARATOR . 'marker';

mkdir($temporaryDirectory);

putenv('TMPDIR=' . $temporaryDirectory);
putenv('TMP=' . $temporaryDirectory);
putenv('TEMP=' . $temporaryDirectory);
putenv('PHPUNIT_TEST_MARKER=' . $marker);

$process = proc_open(
    [
        PHP_BINARY,
        __DIR__ . '/../../../../phpunit',
        '--do-not-record-test-run-history',
        '--no-configuration',
        '--parallel=2',
        __DIR__ . '/_files/planted-files',
    ],
    [1 => ['pipe', 'w']],
    $pipes,
);

print stream_get_contents($pipes[1]);

fclose($pipes[1]);
proc_close($process);

print PHP_EOL . PHP_EOL . 'Planted command was executed: ';
var_dump(is_file($marker));

print 'Directories left behind: ';
var_dump(count(glob($temporaryDirectory . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR)));
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Parallel:      2 workers

...                                                                 3 / 3 (100%)

Time: %s, Memory: %s

OK (3 tests, 4 assertions)


Planted command was executed: bool(false)
Directories left behind: int(0)
