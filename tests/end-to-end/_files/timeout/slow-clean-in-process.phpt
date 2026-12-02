--TEST--
PHPT test with a CLEAN section that takes two seconds and is not run in a separate process
--FILE--
<?php declare(strict_types=1);
print 'done';
--EXPECT--
done
--CLEAN--
<?php declare(strict_types=1);
sleep(2);

print 'Fatal error: the CLEAN section was not aborted';
