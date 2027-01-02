--TEST--
PHPUnit does not inherit the identity of a worker process when it is started by a test that the worker runs
--ENV--
PHPUNIT_WORKER_ID=1
PHPUNIT_PROCESS_TOKEN=1_0123456789abcdef0123456789abcdef
--INI--
variables_order=EGPCS
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/_files/bootstrap.php';
$_SERVER['argv'][] = __DIR__ . '/_files/NoWorkerIdentityTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

..                                                                  2 / 2 (100%)

Time: %s, Memory: %s

OK (2 tests, 7 assertions)
