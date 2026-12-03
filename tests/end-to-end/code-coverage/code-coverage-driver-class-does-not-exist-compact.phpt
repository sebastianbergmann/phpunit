--TEST--
The compact output has a receipt when the test runner crashes
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--compact';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/code-coverage-driver/phpunit-class-does-not-exist.xml';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../_files/delete_directory.php';

delete_directory(__DIR__ . '/_files/code-coverage-driver/.phpunit.cache.class-does-not-exist');
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

--- CRASHED
  An error occurred inside PHPUnit.

  Message:  Configured code coverage driver class "PHPUnit\TestFixture\CodeCoverageDriver\DoesNotExist" does not exist
  Location: %s

  #%d %A

--- RECEIPT
Arguments: --do-not-record-test-run-history --compact --configuration %s
Working directory: %s
Configuration: %sphpunit-class-does-not-exist.xml (SHA-256: %s)
Bootstrap: %sautoload.php
Started: %s
Ended: %s (crashed)
Duration: 0.000 seconds
Shell exit code: 255
Tests: 0 run, 0 assertions
