--TEST--
phpunit --parallel=3 --stop-on-failure --log-junit logs the tests of a divided test class up to the one that failed
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = '--stop-on-failure';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/DividedTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($logfile);

unlink($logfile);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" file="%sDividedTest.php" tests="4" assertions="4" errors="0" failures="1" skipped="0" time="%s">
    <testcase name="testFirst" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
    <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest::testProvided" tests="3" assertions="3" errors="0" failures="1" skipped="0" time="%s">
      <testcase name="testProvided with data set &quot;one&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;two&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;three&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s">
        <failure type="PHPUnit\Framework\ExpectationFailedException">PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest::testProvided with data set "three"
Failed asserting that 3 is not identical to 3.

%sDividedTest.php:%d</failure>
      </testcase>
    </testsuite>
  </testsuite>
</testsuites>
