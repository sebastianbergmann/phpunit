--TEST--
{ENV:...} in the INI section is not substituted when the value of the environment variable contains a line break
--INI--
docref_root={ENV:PHPT_INI_ENV_LINE_BREAK}
--FILE--
<?php declare(strict_types=1);
print 'this test must not run';
--EXPECT--
this test must not run
