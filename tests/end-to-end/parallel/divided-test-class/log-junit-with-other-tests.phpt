--TEST--
phpunit --parallel=3 --log-junit logs the tests that follow a test class whose tests are divided among workers after those of that test class
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--parallel=3';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/DividedTest.php';
$_SERVER['argv'][] = __DIR__ . '/_files/OtherTest.php';
$_SERVER['argv'][] = __DIR__ . '/_files/test.phpt';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($logfile);

unlink($logfile);
--EXPECTF--
<?xml version="1.0" encoding="UTF-8"?>
<testsuites>
  <testsuite name="CLI Arguments" tests="8" assertions="7" errors="0" failures="1" skipped="1" time="%s">
    <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" file="%sDividedTest.php" tests="6" assertions="5" errors="0" failures="1" skipped="1" time="%s">
      <testcase name="testFirst" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
      <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest::testProvided" tests="4" assertions="4" errors="0" failures="1" skipped="0" time="%s">
        <testcase name="testProvided with data set &quot;one&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
        <testcase name="testProvided with data set &quot;two&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
        <testcase name="testProvided with data set &quot;three&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s">
          <failure type="PHPUnit\Framework\ExpectationFailedException">PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest::testProvided with data set "three"
Failed asserting that 3 is not identical to 3.

%sDividedTest.php:%d</failure>
        </testcase>
        <testcase name="testProvided with data set &quot;four&quot;" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="1" time="%s"/>
      </testsuite>
      <testcase name="testLast" file="%sDividedTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\DividedTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.DividedTest" assertions="0" time="%s">
        <skipped/>
      </testcase>
    </testsuite>
    <testsuite name="PHPUnit\TestFixture\ParallelDividedTestClass\OtherTest" file="%sOtherTest.php" tests="1" assertions="1" errors="0" failures="0" skipped="0" time="%s">
      <testcase name="testOne" file="%sOtherTest.php" line="%d" class="PHPUnit\TestFixture\ParallelDividedTestClass\OtherTest" classname="PHPUnit.TestFixture.ParallelDividedTestClass.OtherTest" assertions="1" time="%s"/>
    </testsuite>
    <testcase name="test.phpt" file="%stest.phpt" assertions="1" time="%s"/>
  </testsuite>
</testsuites>
