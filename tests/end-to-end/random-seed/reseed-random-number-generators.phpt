--TEST--
--reseed-random-number-generators: random number generators are seeded when tests are not run in random order and --random-seed is not used
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--reseed-random-number-generators';
$_SERVER['argv'][] = __DIR__ . '/_files/RandomNumberTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s
Random Seed:   %d

setUpBeforeClass(): %d
testOne(): %d
testTwo(): %d
provider(): %d
testThree(): %d
Time: %s, Memory: %s

OK (3 tests, 3 assertions)
