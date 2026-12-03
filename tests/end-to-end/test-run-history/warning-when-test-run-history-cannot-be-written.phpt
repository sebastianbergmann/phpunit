--TEST--
A test runner warning is triggered when the test run history cannot be written
--SKIPIF--
<?php declare(strict_types=1);
if (PHP_OS_FAMILY === 'Windows') {
    print 'skip: The permissions of a directory do not prevent writing to it on Windows.';
} elseif (function_exists('posix_getuid') && posix_getuid() === 0) {
    print 'skip: The superuser can write to any directory.';
}
--FILE--
<?php declare(strict_types=1);
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-run-history-' . bin2hex(random_bytes(8));

mkdir($directory);

// without a cache directory, the test run history is recorded next to the XML configuration file
file_put_contents($directory . DIRECTORY_SEPARATOR . 'phpunit.xml', '<?xml version="1.0" encoding="UTF-8"?><phpunit/>');

chmod($directory, 0o555);

register_shutdown_function(
    static function () use ($directory): void
    {
        chmod($directory, 0o755);
        unlink($directory . DIRECTORY_SEPARATOR . 'phpunit.xml');
        rmdir($directory);
    },
);

$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = $directory . DIRECTORY_SEPARATOR . 'phpunit.xml';
$_SERVER['argv'][] = __DIR__ . '/../event/_files/SuccessTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s
Configuration: %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 PHPUnit test runner warning:

1) The test run history could not be recorded: File "%sphpunit-test-run-history-%s%e.phpunit.result.cache" cannot be written

OK, but there were issues!
Tests: 1, Assertions: 1, PHPUnit Warnings: 1.
