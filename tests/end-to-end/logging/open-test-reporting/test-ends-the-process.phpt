--TEST--
The logfile of a test run that a test ends reports the test and its test suite as aborted and says that the test run ended prematurely
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testThatEndsThePhpProcess';
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/ExitAfterOtherTestsTest.php';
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
outputFatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatEndsThePhpProcess.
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
   <phpunit:argument>--filter</phpunit:argument>
   <phpunit:argument>testThatEndsThePhpProcess</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:started id="1" parentId="0" name="PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest" time="%s">
  <metadata>
   <phpunit:testDox prettifiedClassName="Exit After Other Tests (PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTests)"/>
  </metadata>
  <sources>
   <fileSource path="%sExitAfterOtherTestsTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:classSource className="PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest"/>
  </sources>
 </e:started>
 <e:started id="2" parentId="1" name="testThatEndsThePhpProcess" time="%s">
  <metadata>
   <phpunit:testDox prettifiedMethodName="That ends the php process"/>
  </metadata>
  <sources>
   <fileSource path="%sExitAfterOtherTestsTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:methodSource className="PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest" methodName="testThatEndsThePhpProcess"/>
  </sources>
 </e:started>
 <e:finished id="2" time="%s">
  <result status="ABORTED">
   <reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatEndsThePhpProcess.</reason>
  </result>
 </e:finished>
 <e:finished id="1" time="%s">
  <result status="ABORTED">
   <reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatEndsThePhpProcess.</reason>
  </result>
 </e:finished>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="ended-prematurely" shellExitCode="2" time="%s" duration="%s">
    <phpunit:reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitAfterOtherTestsTest::testThatEndsThePhpProcess.</phpunit:reason>
    <phpunit:tests run="0" assertions="0" errored="0" failed="0" skipped="0" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
