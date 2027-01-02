--TEST--
All sections of a PHPT test use the same PHPUNIT_PROCESS_TOKEN when --SKIPIF-- and --CLEAN-- are run in child processes
--INI--
user_agent={ENV:PHPUNIT_PROCESS_TOKEN}
--SKIPIF--
<?php declare(strict_types=1);
if (file_put_contents(sys_get_temp_dir() . '/' . getenv('PREFIX_FOR_TEMPORARY_FILES') . getenv('PHPUNIT_PROCESS_TOKEN'), '') === false) {
    print 'skip: File cannot be written';
}
--FILE--
<?php declare(strict_types=1);
$token = getenv('PHPUNIT_PROCESS_TOKEN');

var_dump(preg_match('/^phpt_[0-9a-f]{32}$/', $token));
var_dump(is_file(sys_get_temp_dir() . '/' . getenv('PREFIX_FOR_TEMPORARY_FILES') . $token));
var_dump(ini_get('user_agent') === $token);
--CLEAN--
<?php declare(strict_types=1);
unlink(sys_get_temp_dir() . '/' . getenv('PREFIX_FOR_TEMPORARY_FILES') . getenv('PHPUNIT_PROCESS_TOKEN'));
--EXPECT--
int(1)
bool(true)
bool(true)
