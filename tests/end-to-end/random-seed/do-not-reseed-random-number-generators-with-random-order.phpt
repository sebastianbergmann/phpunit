--TEST--
--do-not-reseed-random-number-generators: running tests in random order has no effect on random number generators that are used by tests
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-progress';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = __DIR__ . '/_files/seeded-by-bootstrap.php';
$_SERVER['argv'][] = '--order-by';
$_SERVER['argv'][] = 'random';
$_SERVER['argv'][] = '--do-not-reseed-random-number-generators';
$_SERVER['argv'][] = __DIR__ . '/_files/RandomNumberSequenceTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s
Random Seed:   %d

804318771
1710563033
2041643438
Time: %s, Memory: %s

OK (3 tests, 3 assertions)
