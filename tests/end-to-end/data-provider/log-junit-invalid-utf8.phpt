--TEST--
JUnit XML log with an invalid UTF-8 byte in a data set name
--FILE--
<?php declare(strict_types=1);
require_once __DIR__ . '/../../bootstrap.php';

mb_substitute_character(0xFFFD);

(new PHPUnit\TextUI\Application)->run([
    $_SERVER['argv'][0],
    '--do-not-record-test-run-history',
    '--no-configuration',
    '--no-output',
    '--log-junit',
    'php://stdout',
    __DIR__ . '/../../_files/InvalidUtf8DataSetNameTest.php',
]);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="PHPUnit\TestFixture\InvalidUtf8DataSetNameTest" file="%s" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="%s">
    <testsuite name="PHPUnit\TestFixture\InvalidUtf8DataSetNameTest::testInput" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="%s">
      <testcase name="testInput with data set &quot;café &amp; �&quot;" file="%s" line="%d" class="PHPUnit\TestFixture\InvalidUtf8DataSetNameTest" classname="PHPUnit.TestFixture.InvalidUtf8DataSetNameTest" assertions="1" time="%s"/>
    </testsuite>
  </testsuite>
</testsuites>
