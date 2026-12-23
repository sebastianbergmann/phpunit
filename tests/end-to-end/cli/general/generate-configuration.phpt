--TEST--
phpunit --generate-configuration
--STDIN--




--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../_files/create_temporary_directory.php';

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--generate-configuration';

require_once __DIR__ . '/../../../bootstrap.php';
chdir(create_temporary_directory());
(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Generating phpunit.xml in %s

Bootstrap script (relative to path shown above; default: vendor/autoload.php): Tests directory (relative to path shown above; default: tests): Source directory (relative to path shown above; default: src): Cache directory (relative to path shown above; default: .phpunit.cache): 
Generated phpunit.xml in %s.
Make sure to exclude the .phpunit.cache directory from version control.
