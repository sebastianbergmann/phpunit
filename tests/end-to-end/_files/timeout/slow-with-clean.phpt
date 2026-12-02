--TEST--
PHPT test that takes two seconds and has a CLEAN section that is run in a separate process
--INI--
precision=14
--FILE--
<?php declare(strict_types=1);
sleep(2);

print 'done';
--EXPECT--
done
--CLEAN--
<?php declare(strict_types=1);
print 'cleaned';
