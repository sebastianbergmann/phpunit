--TEST--
A PHPT test that uses __DIR__ and __FILE__
--FILE--
<?php declare(strict_types=1);
print basename(__DIR__) . "\n";
print basename(__FILE__) . "\n";
--EXPECT--
phpt-path-with-'-quote-and-__FILE__
test.phpt
