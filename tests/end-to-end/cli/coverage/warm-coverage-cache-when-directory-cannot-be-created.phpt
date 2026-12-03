--TEST--
--warm-coverage-cache reports that the directory for the cache for static analysis cannot be created
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-cache-directory-' . bin2hex(random_bytes(8));

mkdir($cacheDirectory);

// a directory cannot be created where a file is
touch($cacheDirectory . DIRECTORY_SEPARATOR . 'code-coverage');

register_shutdown_function(
    static function () use ($cacheDirectory): void
    {
        unlink($cacheDirectory . DIRECTORY_SEPARATOR . 'code-coverage');
        rmdir($cacheDirectory);
    },
);

$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--coverage-filter';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files';
$_SERVER['argv'][] = '--warm-coverage-cache';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Directory "%sphpunit-cache-directory-%s%ecode-coverage" for the cache for static analysis cannot be created or written to
