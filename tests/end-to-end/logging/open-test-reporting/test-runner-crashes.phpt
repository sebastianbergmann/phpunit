--TEST--
The logfile of a test run during which the test runner crashes says that the test runner crashed
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/../../code-coverage/_files/code-coverage-driver/phpunit-class-does-not-exist.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __DIR__ . '/../../code-coverage/_files/code-coverage-driver/.phpunit.cache.class-does-not-exist.otr';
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
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../../_files/delete_directory.php';

delete_directory(__DIR__ . '/../../code-coverage/_files/code-coverage-driver/.phpunit.cache.class-does-not-exist.otr');
--EXPECTF--


An error occurred inside PHPUnit.

Message:  Configured code coverage driver class "PHPUnit\TestFixture\CodeCoverageDriver\DoesNotExist" does not exist
Location: %s

#%d %A
<?xml version="1.0"?>
<e:events xmlns="https://schemas.opentest4j.org/reporting/core/0.2.0" xmlns:e="https://schemas.opentest4j.org/reporting/events/0.2.0" xmlns:php="https://schema.phpunit.de/otr/php/0.1.0" xmlns:phpunit="https://schema.phpunit.de/otr/phpunit/0.7.0">
 <infrastructure>
  <hostName>%s</hostName>
  <userName>%s</userName>
  <operatingSystem>%s</operatingSystem>
  <php:phpVersion>%s</php:phpVersion>
  <php:threadModel>%s</php:threadModel>
  <phpunit:randomSeed>%d</phpunit:randomSeed>
  <phpunit:invocation version="%s" workingDirectory="%s" time="%s">
   <phpunit:argument>--do-not-record-test-run-history</phpunit:argument>
   <phpunit:argument>--configuration</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--cache-directory</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:configurationFile path="%sphpunit-class-does-not-exist.xml" sha256="%s"/>
   <phpunit:bootstrap path="%sautoload.php"/>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="crashed" shellExitCode="255" time="%s" duration="%s">
    <phpunit:reason>An error occurred inside PHPUnit: Configured code coverage driver class &quot;PHPUnit\TestFixture\CodeCoverageDriver\DoesNotExist&quot; does not exist</phpunit:reason>
    <phpunit:tests run="0" assertions="0" errored="0" failed="0" skipped="0" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
