--TEST--
Test impact data is recorded when the directory for the cache of the static analysis for code coverage cannot be created
--FILE--
<?php declare(strict_types=1);
require __DIR__ . '/../../../_files/delete_directory.php';

$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-cache-directory-' . bin2hex(random_bytes(8));

mkdir($cacheDirectory);

// a directory cannot be created where a file is
touch($cacheDirectory . DIRECTORY_SEPARATOR . 'code-coverage');

register_shutdown_function(
    static function () use ($cacheDirectory): void
    {
        delete_directory($cacheDirectory);
    },
);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/outside-of-tests/phpunit.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

var_dump(is_file($cacheDirectory . DIRECTORY_SEPARATOR . 'test-impact-data'));
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s with DriverThatReportsWhatWasLoadedWhileItRan 1.0.0
Configuration: %s

Time: %s, Memory: %s

There was 1 PHPUnit test runner warning:

1) The result of the static analysis for code coverage is not cached: directory "%sphpunit-cache-directory-%s%ecode-coverage" cannot be created or written to

OK, but there were issues!
Tests: 7, Assertions: 7, PHPUnit Warnings: 1.
bool(true)
