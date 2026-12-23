--TEST--
Configuration migration from PHPUnit 8.5 format works with custom filename
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = 'custom.xml';
$_SERVER['argv'][] = '--migrate-configuration';

chdir(create_temporary_directory());
copy(__DIR__ . '/_files/migration-from-85/phpunit-8.5.xml', 'custom.xml');

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Created backup:         %scustom.xml.bak
Migrated configuration: %scustom.xml
