--TEST--
PHPT fixture whose FILE section is still running when the PhptRunner is asked to halt, and whose FILE and CLEAN sections write a marker file
--FILE--
<?php declare(strict_types=1);
usleep(300000);

file_put_contents(getenv('PHPUNIT_TEST_PHPT_MARKER'), "FILE\n", FILE_APPEND);

print 'ok';
--CLEAN--
<?php declare(strict_types=1);
file_put_contents(getenv('PHPUNIT_TEST_PHPT_MARKER'), "CLEAN\n", FILE_APPEND);
--EXPECT--
ok
