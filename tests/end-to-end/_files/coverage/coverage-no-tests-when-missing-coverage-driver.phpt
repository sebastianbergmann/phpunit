--TEST--
Don't run tests when coverage driver is not loaded
--SKIPIF--
<?php declare(strict_types=1);
if (extension_loaded('xdebug') || extension_loaded('pcov')) {
    print 'skip: No debug driver should be loaded.';
}
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../_files/create_temporary_directory.php';

$cacheDirectory = create_temporary_directory();

$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--coverage-html';
$_SERVER['argv'][] = 'my_coverage_folder';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
Configuration: %s

There was 1 PHPUnit test runner warning:

1) No code coverage driver available that supports line coverage

No tests executed!

