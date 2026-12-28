--TEST--
{TMP} in the INI section is not substituted when the path of the temporary directory contains a line break
--INI--
docref_root={TMP}
--FILE--
<?php declare(strict_types=1);
print 'this test must not run';
--EXPECT--
this test must not run
