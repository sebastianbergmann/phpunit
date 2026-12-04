--TEST--
The logfile of a test run that is stopped because it did not end after its time limit was exceeded reports the test suites that were not finished as aborted
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/TestThatDoesNotLetItselfBeAbortedTest.php';
$_SERVER['argv'][] = '--log-otr';
$_SERVER['argv'][] = $logfile;

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/validate_and_print.php';

// the test runner does not return: an object is destructed after the
// functions that are called when the PHP process ends were called
$printer = new class($logfile)
{
    private string $logfile;

    public function __construct(string $logfile)
    {
        $this->logfile = $logfile;
    }

    public function __destruct()
    {
        validate_and_print($this->logfile);

        unlink($this->logfile);
    }
};

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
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
   <phpunit:argument>--timeout</phpunit:argument>
   <phpunit:argument>1</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:started id="1" parentId="0" name="PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest" time="%s">
  <metadata>
   <phpunit:testDox prettifiedClassName="Test That Does Not Let Itself Be Aborted (PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAborted)"/>
  </metadata>
  <sources>
   <fileSource path="%sTestThatDoesNotLetItselfBeAbortedTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:classSource className="PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest"/>
  </sources>
 </e:started>
 <e:started id="2" parentId="1" name="testOne" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="One"/>
  </metadata>
  <sources>
   <fileSource path="%sTestThatDoesNotLetItselfBeAbortedTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest" methodName="testOne"/>
  </sources>
 </e:started>
 <e:finished id="2" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%s" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%s" systemCpuTime="%s" cpuTime="%s"/>
   <phpunit:assertions count="1"/>
  </attachments>
  <result status="SUCCESSFUL"/>
 </e:finished>
 <e:started id="3" parentId="1" name="testTwo" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="Two"/>
  </metadata>
  <sources>
   <fileSource path="%sTestThatDoesNotLetItselfBeAbortedTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\Timeout\TestThatDoesNotLetItselfBeAbortedTest" methodName="testTwo"/>
  </sources>
 </e:started>
 <e:finished id="3" time="%s">
  <attachments>
   <phpunit:resourceUsage time="%s" memoryUsage="%d" peakMemoryUsage="%d" userCpuTime="%s" systemCpuTime="%s" cpuTime="%s"/>
   <phpunit:assertions count="0"/>
  </attachments>
  <result status="ERRORED">
   <reason>This test was aborted because the time limit of 1 second for the test run was exceeded</reason>
   <phpunit:throwable type="PHPUnit\Runner\TimeLimit\TimeLimitExceededException" assertionError="false"><![CDATA[PHPUnit\Runner\TimeLimit\TimeLimitExceededException: This test was aborted because the time limit of 1 second for the test run was exceeded

%sTestThatDoesNotLetItselfBeAbortedTest.php:%d
]]></phpunit:throwable>
  </result>
 </e:finished>
 <e:finished id="1" time="%s">
  <result status="ABORTED">
   <reason>The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped</reason>
  </result>
 </e:finished>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="time-limit-exceeded" shellExitCode="124" time="%s" duration="%s">
    <phpunit:reason>The test run did not end within 2 seconds after the time limit of 1 second for the test run was exceeded and was stopped</phpunit:reason>
    <phpunit:tests run="2" assertions="1" errored="1" failed="0" skipped="0" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="1"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
