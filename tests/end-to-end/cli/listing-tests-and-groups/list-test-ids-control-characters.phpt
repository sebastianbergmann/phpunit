--TEST--
phpunit --list-test-ids ../../../_files/InvalidXmlCharactersTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--list-test-ids';
$_SERVER['argv'][] = __DIR__ . '/../../../_files/InvalidXmlCharactersTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#invalid %s byte
PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#control \u{001B} character
