--TEST--
phpunit --validate-configuration without configuration file
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../../_files/create_temporary_directory.php';

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--validate-configuration';

chdir(create_temporary_directory());

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

No configuration file found to validate
