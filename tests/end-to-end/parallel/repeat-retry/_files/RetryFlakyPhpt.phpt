--TEST--
PHPT that fails on the first attempt and passes on the second
--FILE--
<?php declare(strict_types=1);
$marker = getenv('PHPUNIT_TEST_MARKER');

if (@file_get_contents($marker) === false) {
    file_put_contents($marker, '1');

    print 'FAIL';
} else {
    @unlink($marker);

    print 'OK';
}
--EXPECT--
OK
