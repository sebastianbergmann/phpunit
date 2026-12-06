--TEST--
PHPT test that requires an extension that is not loaded
--EXTENSIONS--
this_extension_does_not_exist
--FILE--
<?php declare(strict_types=1);
print 'This should not run';
--EXPECT--
This should not run
