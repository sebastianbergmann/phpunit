--TEST--
PHPT tests have a PHPUNIT_PROCESS_TOKEN of their own that all of their sections use
--FILE--
<?php declare(strict_types=1);
$prefix = getenv('PHPUNIT_PROCESS_TOKEN') . '-';

putenv('PREFIX_FOR_TEMPORARY_FILES=' . $prefix);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-process-token.phpt';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-process-token-subprocess.phpt';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print PHP_EOL;

var_dump(glob(sys_get_temp_dir() . '/' . $prefix . '*'));
var_dump(preg_match('/^main_[0-9a-f]{32}$/', getenv('PHPUNIT_PROCESS_TOKEN')));
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

..                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK (2 tests, 2 assertions)

array(0) {
}
int(1)
