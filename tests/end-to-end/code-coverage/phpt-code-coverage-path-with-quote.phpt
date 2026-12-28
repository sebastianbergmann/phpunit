--TEST--
Code coverage is collected for a PHPT test when the paths of the test, the bootstrap script, and the cache directory contain a single quote
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('xdebug')) {
    print 'skip: This test requires Xdebug';

    exit;
}

if (!in_array('coverage', xdebug_info('mode'), true)) {
    print 'skip: Xdebug mode must include coverage';
}
--INI--
pcov.enabled=0
xdebug.mode=coverage
--FILE--
<?php declare(strict_types=1);
$directory      = __DIR__ . "/_files/phpt-code-coverage-path-with-'-quote";
$cacheDirectory = sys_get_temp_dir() . "/phpunit-cache-directory-with-'-quote-" . bin2hex(random_bytes(8));

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--do-not-record-test-run-history',
    '--no-configuration',
    '--colors=never',
    '--cache-directory',
    $cacheDirectory,
    '--bootstrap',
    $directory . '/bootstrap.php',
    '--coverage-text',
    '--coverage-filter',
    $directory . '/src',
    realpath($directory . '/test.phpt'),
]);

$items = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($cacheDirectory, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST,
);

foreach ($items as $item) {
    if ($item->isDir()) {
        rmdir($item->getPathname());
    } else {
        unlink($item->getPathname());
    }
}

rmdir($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s with Xdebug %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

OK (1 test, 1 assertion)


Code Coverage Report:
  %s

 Summary:
  Classes:  100.00% (1/1)
  Methods:  100.00% (1/1)
  Lines:    100.00% (1/1)

PHPUnit\TestFixture\PhptCodeCoveragePathWithQuote\Greeter
  Methods: 100.00% ( 1/ 1)   Lines: 100.00% (  1/  1)
