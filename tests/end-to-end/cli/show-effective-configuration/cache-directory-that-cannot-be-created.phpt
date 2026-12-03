--TEST--
phpunit --show-effective-configuration shows that a test run is not started when the cache directory cannot be created
--FILE--
<?php declare(strict_types=1);
// a directory cannot be created below a file
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __FILE__ . DIRECTORY_SEPARATOR . 'cache';
$_SERVER['argv'][] = '--show-effective-configuration';

require_once __DIR__ . '/../../../bootstrap.php';

chdir(__DIR__);

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Working directory: %s

Executes:
  Bootstrap scripts: (none)
  Extensions: (none)
  PHP configuration settings: (none)
  Include paths: (none)
  Test files: 0

Writes:
  Cache directory: cache-directory-that-cannot-be-created.phpt%ecache (cannot be created, a test run is not started)
  Test run history: cache-directory-that-cannot-be-created.phpt%ecache%etest-run-history

Settings:
%A
