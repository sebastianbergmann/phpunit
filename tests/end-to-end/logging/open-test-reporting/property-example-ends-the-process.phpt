--TEST--
The logfile of a test run that an example of a property ends reports the property and its test suite as aborted and has the arguments of the example in the reason
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--random-seed';
$_SERVER['argv'][] = '1234';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testExits';
$_SERVER['argv'][] = __DIR__ . '/../../property-based-testing/_files/ExampleThatEndsTheProcessTest.php';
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
Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest::testExits.

The PHP process ended while this example of the property was run:

    $value = %d;
<?xml version="1.0"?>
<e:events xmlns="https://schemas.opentest4j.org/reporting/core/0.2.0" xmlns:e="https://schemas.opentest4j.org/reporting/events/0.2.0" xmlns:php="https://schema.phpunit.de/otr/php/0.1.0" xmlns:phpunit="https://schema.phpunit.de/otr/phpunit/0.7.0">
 <infrastructure>
  <hostName>%s</hostName>
  <userName>%s</userName>
  <operatingSystem>%s</operatingSystem>
  <php:phpVersion>%s</php:phpVersion>
  <php:threadModel>%s</php:threadModel>
  <phpunit:randomSeed>1234</phpunit:randomSeed>
  <phpunit:invocation version="%s" workingDirectory="%s" time="%s">
   <phpunit:argument>--do-not-record-test-run-history</phpunit:argument>
   <phpunit:argument>--no-configuration</phpunit:argument>
   <phpunit:argument>--no-output</phpunit:argument>
   <phpunit:argument>--random-seed</phpunit:argument>
   <phpunit:argument>1234</phpunit:argument>
   <phpunit:argument>--filter</phpunit:argument>
   <phpunit:argument>testExits</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:started id="1" parentId="0" name="PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest" time="%s">
  <metadata>
   <phpunit:testDox prettifiedClassName="Example That Ends The Process (PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcess)"/>
  </metadata>
  <sources>
   <fileSource path="%sExampleThatEndsTheProcessTest.php">
    <filePosition line="%d"/>
   </fileSource>
   <phpunit:classSource className="PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest"/>
  </sources>
 </e:started>
 <e:started id="2" parentId="1" name="PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest::testExits" time="%s"/>
 <e:finished id="2" time="%s">
  <result status="ABORTED">
   <reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest::testExits.

The PHP process ended while this example of the property was run:

    $value = %d;</reason>
  </result>
 </e:finished>
 <e:finished id="1" time="%s">
  <result status="ABORTED">
   <reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest::testExits.

The PHP process ended while this example of the property was run:

    $value = %d;</reason>
  </result>
 </e:finished>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="ended-prematurely" shellExitCode="2" time="%s" duration="%s">
    <phpunit:reason>Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PropertyBasedTesting\ExampleThatEndsTheProcessTest::testExits.

The PHP process ended while this example of the property was run:

    $value = %d;</phpunit:reason>
    <phpunit:tests run="0" assertions="0" errored="0" failed="0" skipped="0" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
