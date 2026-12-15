--TEST--
https://github.com/sebastianbergmann/phpunit/issues/6105
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('xdebug')) {
    print 'skip: Xdebug is not loaded';

    exit;
}

if (!in_array('develop', xdebug_info('mode'), true) &&
    !in_array('debug', xdebug_info('mode'), true) &&
    !in_array('coverage', xdebug_info('mode'), true)) {
    print 'skip: Xdebug mode must include develop, debug, or coverage';

    exit;
}

if (ini_get('xdebug.start_with_request') === '1') {
    print 'skip: Xdebug emits a warning that breaks output expectations when xdebug.start_with_request=1 is configured';

    exit;
}
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-regression-6105-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = __DIR__ . '/6105/IssueTest6105.php';

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../_files/delete_directory.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

delete_directory($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s
Configuration: %s

..                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK (2 tests, 3 assertions)
