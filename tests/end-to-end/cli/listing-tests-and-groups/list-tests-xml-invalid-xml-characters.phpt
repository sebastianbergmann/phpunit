--TEST--
phpunit --no-output --list-tests-xml php://stdout ../../../_files/InvalidXmlCharactersTest.php
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--list-tests-xml';
$_SERVER['argv'][] = 'php://stdout';
$_SERVER['argv'][] = __DIR__ . '/../../../_files/InvalidXmlCharactersTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

<?xml version="1.0"?>
<testSuite xmlns="https://xml.phpunit.de/testSuite">
 <tests>
  <testClass name="PHPUnit\TestFixture\InvalidXmlCharactersTest" file="%sInvalidXmlCharactersTest.php">
   <testMethod id="PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#invalid ? byte" name="testOne"/>
   <testMethod id="PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#control  character" name="testOne"/>
  </testClass>
 </tests>
 <groups>
  <group name="group ?  name">
   <test id="PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#invalid ? byte"/>
   <test id="PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne#control  character"/>
  </group>
 </groups>
</testSuite>%A
