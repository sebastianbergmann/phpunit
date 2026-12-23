--TEST--
PHPT fixture that sleeps and then writes a marker file, for the stop-on-failure tests
--FILE--
<?php declare(strict_types=1);
sleep(3);

file_put_contents(
    getenv('PHPUNIT_TEST_MARKER'),
    'the run was not stopped early',
);

print 'ok';
--EXPECT--
ok
