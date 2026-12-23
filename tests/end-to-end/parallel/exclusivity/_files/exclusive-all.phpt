--TEST--
PHPT fixture that conflicts with every other test, for the exclusivity test
--CONFLICTS--
all
--FILE--
<?php declare(strict_types=1);
$start = microtime(true);

usleep(100000);

file_put_contents(
    getenv('PHPUNIT_TEST_INTERVALS') . '.phpt',
    $start . ' ' . microtime(true),
);

print 'ok';
--EXPECT--
ok
