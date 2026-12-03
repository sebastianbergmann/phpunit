--TEST--
The warning about the result of the static analysis for code coverage that is not cached is triggered once when tests are run in separate processes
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

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--process-isolation';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/code-coverage-driver/phpunit-with-fake-data.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s with CustomDriverWithFakeData 1.0.0
Configuration: %s

Time: %s, Memory: %s

There was 1 PHPUnit test runner warning:

1) The result of the static analysis for code coverage is not cached: directory "%sphpunit-cache-directory-%s%ecode-coverage" cannot be created or written to

OK, but there were issues!
Tests: 1, Assertions: 1, PHPUnit Warnings: 1.


Code Coverage Report:%w
  %s

 Summary:%w
  Classes:  100.00% (1/1)
  Methods:  100.00% (1/1)
  Lines:    100.00% (1/1)

PHPUnit\TestFixture\CodeCoverageDriver\Foo
  Methods: 100.00% ( 1/ 1)   Lines: 100.00% (  1/  1)
