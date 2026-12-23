--TEST--
phpunit --parallel=3 --log-junit logs only the tests of the part of a test class whose worker crashed as errored
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/CrashTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($logfile);

unlink($logfile);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" file="%sCrashTest.php" tests="6" assertions="4" errors="2" failures="0" skipped="0" time="%s">
    <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest::testProvided" tests="6" assertions="4" errors="2" failures="0" skipped="0" time="%s">
      <testcase name="testProvided with data set &quot;one&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;two&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;three&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="0" time="%s">
        <error type="PHPUnit\Framework\AssertionFailedError">PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest::testProvided with data set "three"
The worker process running PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest ended unexpectedly

Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest::testProvided@three with data (3).</error>
      </testcase>
      <testcase name="testProvided with data set &quot;four&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="0" time="%s">
        <error type="PHPUnit\Framework\AssertionFailedError">PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest::testProvided with data set "four"
The worker process running PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest ended unexpectedly

Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest::testProvided@three with data (3).</error>
      </testcase>
      <testcase name="testProvided with data set &quot;five&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="1" time="%s"/>
      <testcase name="testProvided with data set &quot;six&quot;" file="%sCrashTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\CrashTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.CrashTest" assertions="1" time="%s"/>
    </testsuite>
  </testsuite>
</testsuites>
