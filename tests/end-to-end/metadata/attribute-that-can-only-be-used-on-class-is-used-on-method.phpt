--TEST--
An attribute that can only be used on a class is reported with an explanation when it is used on a method
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-cache-result';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../../_files/Metadata/Attribute/tests/ClassLevelAttributeOnMethodTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
An error occurred inside PHPUnit.

Message:  Invalid attribute PHPUnit\Framework\Attributes\CoversFunction for method PHPUnit\TestFixture\Metadata\Attribute\ClassLevelAttributeOnMethodTest::testOne() in %sClassLevelAttributeOnMethodTest.php:%d
This attribute can only be used on a class, not on a method
Location: %s%eAttributeParser.php:%d

%a
