--TEST--
The cache for static analysis is not warmed when the cache directory cannot be created
--FILE--
<?php declare(strict_types=1);
// a directory cannot be created below a file
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __FILE__ . DIRECTORY_SEPARATOR . 'cache';
$_SERVER['argv'][] = '--coverage-filter';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files';
$_SERVER['argv'][] = '--warm-coverage-cache';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cache directory "%s" cannot be created
