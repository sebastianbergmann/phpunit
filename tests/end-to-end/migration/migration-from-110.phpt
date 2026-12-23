--TEST--
Configuration migration from PHPUnit 11.0 format works
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--migrate-configuration';

chdir(create_temporary_directory());
copy(__DIR__ . '/_files/migration-from-110/phpunit-11.0.xml', 'phpunit.xml');

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Created backup:         %sphpunit.xml.bak
Migrated configuration: %sphpunit.xml
