--TEST--
Possibility to migrate XML configuration file from PHPUnit 9.5 format is detected
--CONFLICTS--
all
--FILE--
<?php declare(strict_types=1);
$cacheDirectory = sys_get_temp_dir() . '/phpunit-migration-from-95-detected-' . uniqid();

@mkdir($cacheDirectory, 0777, true);

$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = $cacheDirectory;
$_SERVER['argv'][] = '--display-phpunit-deprecations';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/possibility-to-migrate-from-95-is-detected/phpunit.xml';

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../_files/delete_directory.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

delete_directory($cacheDirectory);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s
Configuration: %sphpunit.xml

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 PHPUnit test runner deprecation:

1) Your XML configuration validates against a deprecated schema. Migrate your XML configuration using "--migrate-configuration"!

OK, but there were issues!
Tests: 1, Assertions: 1, PHPUnit Deprecations: 1.
