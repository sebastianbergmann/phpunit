--TEST--
phpunit --parallel=2 --log-junit logs an error in setUpBeforeClass() that only occurs for one part of a test class for each test of that part
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--parallel=2';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/ErrorBeforeFirstTestOfLastPartTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($logfile);

unlink($logfile);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest" file="%sErrorBeforeFirstTestOfLastPartTest.php" tests="4" assertions="2" errors="2" failures="0" skipped="0" time="%s">
    <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest::testProvided" tests="3" assertions="2" errors="1" failures="0" skipped="0" time="%s">
      <testcase name="testProvided with data set &quot;one&quot;" file="%sErrorBeforeFirstTestOfLastPartTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.ErrorBeforeFirstTestOfLastPartTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;two&quot;" file="%sErrorBeforeFirstTestOfLastPartTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.ErrorBeforeFirstTestOfLastPartTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;three&quot;" file="%sErrorBeforeFirstTestOfLastPartTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.ErrorBeforeFirstTestOfLastPartTest" assertions="0" time="%s">
        <error type="RuntimeException">PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest::testProvided with data set "three"
RuntimeException: message

%sErrorBeforeFirstTestOfLastPartTest.php:%d</error>
      </testcase>
    </testsuite>
    <testcase name="testLast" file="%sErrorBeforeFirstTestOfLastPartTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.ErrorBeforeFirstTestOfLastPartTest" assertions="0" time="%s">
      <error type="RuntimeException">PHPUnit\TestFixture\ParallelDividedTestClass\ErrorBeforeFirstTestOfLastPartTest::testLast
RuntimeException: message

%sErrorBeforeFirstTestOfLastPartTest.php:%d</error>
    </testcase>
  </testsuite>
</testsuites>
