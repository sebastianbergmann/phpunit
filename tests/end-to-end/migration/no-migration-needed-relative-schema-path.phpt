--TEST--
Configuration migration is not possible when the configuration file uses a relative schema path and validates against the current schema
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../_files/create_temporary_directory.php';

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--migrate-configuration';

chdir(create_temporary_directory());
copy(__DIR__ . '/_files/no-migration-needed-relative-schema-path/phpunit.xml', 'phpunit.xml');

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Migration of %s failed:
The file does not need to be migrated
