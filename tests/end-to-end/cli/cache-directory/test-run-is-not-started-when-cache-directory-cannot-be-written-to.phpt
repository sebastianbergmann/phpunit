--TEST--
A test run is not started when the cache directory cannot be written to
--SKIPIF--
<?php declare(strict_types=1);
if (PHP_OS_FAMILY === 'Windows') {
    print 'skip: The permissions of a directory do not prevent writing to it on Windows.';
} elseif (function_exists('posix_getuid') && posix_getuid() === 0) {
    print 'skip: The superuser can write to any directory.';
}
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-cache-directory-' . bin2hex(random_bytes(8));

mkdir($cacheDirectory, 0o555);

register_shutdown_function(
    static function () use ($cacheDirectory): void
    {
        chmod($cacheDirectory, 0o755);
        rmdir($cacheDirectory);
    },
);

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cache directory "%sphpunit-cache-directory-%s" cannot be written to
