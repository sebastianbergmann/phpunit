--TEST--
PHPT runner does not add an environment variable when {PWD} is used in the ENV section and the path contains a line break
--SKIPIF--
<?php declare(strict_types=1);
if (PHP_OS_FAMILY === 'Windows') {
    print 'skip: The name of a directory cannot contain a line break on Windows';
}
--FILE--
<?php declare(strict_types=1);
$directory = sys_get_temp_dir() . '/phpunit-' . bin2hex(random_bytes(8)) . "\nADDED_BY_LINE_BREAK=value";

mkdir($directory);
copy(__DIR__ . '/../_files/phpt-env-pwd.phpt', $directory . '/test.phpt');

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = $directory . '/test.phpt';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

unlink($directory . '/test.phpt');
rmdir($directory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

OK (1 test, 1 assertion)
