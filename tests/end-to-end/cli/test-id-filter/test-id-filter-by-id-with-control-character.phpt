--TEST--
phpunit --run-test-id with the ID that --list-test-ids prints for a test that has a control character in the name of its data set
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--testdox';
$_SERVER['argv'][] = '--run-test-id';
$_SERVER['argv'][] = 'PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#control \u{001B} character';
$_SERVER['argv'][] = __DIR__ . '/../../../_files/InvalidXmlCharactersTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

Invalid Xml Characters (PHPUnit\TestFixture\InvalidXmlCharacters)
 ✔ One with data set "control \u{001B} character"

OK (1 test, 1 assertion)
