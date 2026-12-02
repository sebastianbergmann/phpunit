--TEST--
PHPT test that takes two seconds
--FILE--
<?php declare(strict_types=1);
sleep(2);

print 'done';
--EXPECT--
done
