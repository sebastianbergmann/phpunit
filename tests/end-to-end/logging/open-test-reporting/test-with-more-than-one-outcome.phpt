--TEST--
phpunit --log-otr /path/to/logfile ../_files/TestWithMoreThanOneOutcomeTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-otr';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../_files/TestWithMoreThanOneOutcomeTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/validate_and_print.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

validate_and_print($logfile);

unlink($logfile);
--EXPECTF--
<?xml version="1.0"?>
<e:events xmlns="https://schemas.opentest4j.org/reporting/core/0.2.0" xmlns:e="https://schemas.opentest4j.org/reporting/events/0.2.0" xmlns:php="https://schema.phpunit.de/otr/php/0.1.0" xmlns:phpunit="https://schema.phpunit.de/otr/phpunit/0.6.0">
 <infrastructure>
  <hostName>%s</hostName>
  <userName>%s</userName>
  <operatingSystem>%s</operatingSystem>
  <php:phpVersion>%s</php:phpVersion>
  <php:threadModel>%s</php:threadModel>
  <phpunit:randomSeed>%d</phpunit:randomSeed>
  <phpunit:invocation version="%s" workingDirectory="%s" time="%s">
   <phpunit:argument>--do-not-record-test-run-history</phpunit:argument>
   <phpunit:argument>--no-configuration</phpunit:argument>
   <phpunit:argument>--no-output</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:started id="1" parentId="0" name="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" time="%s">
  <metadata>
   <phpunit:testDox prettifiedClassName="Test With More Than One Outcome (PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcome)"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:classSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest"/>
  </sources>
 </e:started>
 <e:started id="2" parentId="1" name="testExceptionAndAssertionFailureInTearDown" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Exception and assertion failure in tear down"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testExceptionAndAssertionFailureInTearDown"/>
  </sources>
 </e:started>
 <e:finished id="2" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
   <phpunit:assertions count="%d"/>
  </attachments>
  <result status="ERRORED">
   <reason>exception in test</reason>
   <phpunit:throwable type="Exception" assertionError="false"><![CDATA[Exception: exception in test

%sTestWithMoreThanOneOutcomeTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:started id="3" parentId="1" name="testSkippedAndExceptionInTearDown" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Skipped and exception in tear down"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testSkippedAndExceptionInTearDown"/>
  </sources>
 </e:started>
 <e:finished id="3" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
   <phpunit:assertions count="%d"/>
  </attachments>
  <result status="ERRORED">
   <reason>exception in tearDown()</reason>
   <phpunit:throwable type="Exception" assertionError="false"><![CDATA[Exception: exception in tearDown()

%sTestWithMoreThanOneOutcomeTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:started id="4" parentId="1" name="testAssertionFailureAndAssertionFailureInTearDown" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Assertion failure and assertion failure in tear down"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testAssertionFailureAndAssertionFailureInTearDown"/>
  </sources>
 </e:started>
 <e:finished id="4" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
   <phpunit:assertions count="%d"/>
  </attachments>
  <result status="FAILED">
   <reason>assertion failure in test</reason>
   <phpunit:throwable type="PHPUnit\Framework\AssertionFailedError" assertionError="true"><![CDATA[assertion failure in test

%sTestWithMoreThanOneOutcomeTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:started id="5" parentId="1" name="testExceptionInSetUpAndAssertionFailureInTearDown" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Exception in set up and assertion failure in tear down"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testExceptionInSetUpAndAssertionFailureInTearDown"/>
  </sources>
 </e:started>
 <e:finished id="5" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
  </attachments>
  <result status="ERRORED">
   <reason>exception in setUp()</reason>
   <phpunit:throwable type="Exception" assertionError="false"><![CDATA[Exception: exception in setUp()

%sTestWithMoreThanOneOutcomeTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:started id="6" parentId="1" name="testSkippedInSetUpAndExceptionInTearDown" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Skipped in set up and exception in tear down"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testSkippedInSetUpAndExceptionInTearDown"/>
  </sources>
 </e:started>
 <e:finished id="6" time="%s">
  <result status="ERRORED">
   <reason>exception in tearDown()</reason>
   <phpunit:throwable type="Exception" assertionError="false"><![CDATA[Exception: exception in tearDown()

%sTestWithMoreThanOneOutcomeTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:started id="7" parentId="1" name="testSuccessful" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Successful"/>
  </metadata>
  <sources>
   <fileSource path="%sTestWithMoreThanOneOutcomeTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Logging\TestWithMoreThanOneOutcomeTest" methodName="testSuccessful"/>
  </sources>
 </e:started>
 <e:finished id="7" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
   <phpunit:assertions count="%d"/>
  </attachments>
  <result status="SUCCESSFUL"/>
 </e:finished>
 <e:finished id="1" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%f" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%f" systemCpuTime="%f" cpuTime="%f"/>
  </attachments>
 </e:finished>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="completed" shellExitCode="2" time="%s" duration="%s">
    <phpunit:tests run="7" assertions="4" errored="4" failed="1" skipped="2" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
