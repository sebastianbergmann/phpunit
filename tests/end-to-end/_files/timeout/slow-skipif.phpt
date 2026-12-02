--TEST--
PHPT test with a SKIPIF section that takes two seconds and is run in a separate process
--INI--
precision=14
--SKIPIF--
<?php declare(strict_types=1);
sleep(2);
--FILE--
<?php declare(strict_types=1);
print 'done';
--EXPECT--
done
