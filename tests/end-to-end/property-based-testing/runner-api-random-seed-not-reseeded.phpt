--TEST--
The API for running examples of properties one at a time has no random seed when a random execution order is configured and random number generators are not reseeded
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) {
    print 'skip: Extension pcntl is required';
}
--FILE--
<?php declare(strict_types=1);
use PHPUnit\Runner\PropertyBased\PropertyRunner;

require __DIR__ . '/../../bootstrap.php';

chdir(__DIR__ . '/_files/runner-api-random-seed');

var_dump(PropertyRunner::boot('random-order-do-not-reseed.xml')->randomSeed());
--EXPECT--
NULL
