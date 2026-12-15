--TEST--
--random-seed: a test gets the same random numbers when it is run in process isolation
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--process-isolation';
$_SERVER['argv'][] = __DIR__ . '/_files/RandomNumberTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s
Random Seed:   1234

setUpBeforeClass(): 1533087481
testOne(): 1950182409
setUpBeforeClass(): 1533087481
testTwo(): 1357705171
setUpBeforeClass(): 1533087481
provider(): 721635432
testThree(): 297750517
Time: %s, Memory: %s

OK (3 tests, 3 assertions)
