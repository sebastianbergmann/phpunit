--TEST--
JUnit XML log with characters that are not allowed in XML in data set names
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--do-not-record-test-run-history',
    '--no-configuration',
    '--no-output',
    '--log-junit',
    'php://stdout',
    __DIR__ . '/../../_files/InvalidXmlCharactersTest.php',
]);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="PHPUnit\TestFixture\InvalidXmlCharactersTest" file="%s" tests="2" assertions="2" errors="0" failures="0" skipped="0" time="%s">
    <testsuite name="PHPUnit\TestFixture\InvalidXmlCharactersTest::testOne" tests="2" assertions="2" errors="0" failures="0" skipped="0" time="%s">
      <testcase name="testOne with data set &quot;invalid ? byte&quot;" file="%s" line="%d" class="PHPUnit\TestFixture\InvalidXmlCharactersTest" classname="PHPUnit.TestFixture.InvalidXmlCharactersTest" assertions="1" time="%s"/>
      <testcase name="testOne with data set &quot;control \u{001B} character&quot;" file="%s" line="%d" class="PHPUnit\TestFixture\InvalidXmlCharactersTest" classname="PHPUnit.TestFixture.InvalidXmlCharactersTest" assertions="1" time="%s"/>
    </testsuite>
  </testsuite>
</testsuites>
