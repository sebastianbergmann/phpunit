--TEST--
The compact output has a record and a receipt for a test run that is not started because the cache directory cannot be created
--FILE--
<?php declare(strict_types=1);
// a directory cannot be created below a file
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __FILE__ . DIRECTORY_SEPARATOR . 'cache';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/unit/StatusTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- NOT STARTED
  Cache directory "%snot-started-cache-directory-cannot-be-created.phpt%ecache" cannot be created

--- RECEIPT
Arguments: --no-configuration --compact --cache-directory %scache %sStatusTest.php
Working directory: %s
Started: %s
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions
