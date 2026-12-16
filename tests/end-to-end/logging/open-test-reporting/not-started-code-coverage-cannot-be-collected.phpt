--TEST--
The logfile of a test run that is not started because code coverage cannot be collected says why
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\validate_and_print;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/../../code-coverage/_files/code-coverage-driver/phpunit-with-no-required-constructor-arguments.xml';
$_SERVER['argv'][] = '--cache-directory';
$_SERVER['argv'][] = __DIR__ . '/../../code-coverage/_files/code-coverage-driver/.phpunit.cache.with-no-required-constructor-arguments.otr';
$_SERVER['argv'][] = '--branch-coverage';
$_SERVER['argv'][] = '--log-otr';
$_SERVER['argv'][] = $logfile;

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/validate_and_print.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

validate_and_print($logfile);

unlink($logfile);
--CLEAN--
<?php declare(strict_types=1);
require __DIR__ . '/../../../_files/delete_directory.php';

delete_directory(__DIR__ . '/../../code-coverage/_files/code-coverage-driver/.phpunit.cache.with-no-required-constructor-arguments.otr');
--EXPECTF--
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
   <phpunit:argument>--no-output</phpunit:argument>
   <phpunit:argument>--configuration</phpunit:argument>
   <phpunit:argument>%sphpunit-with-no-required-constructor-arguments.xml</phpunit:argument>
   <phpunit:argument>--cache-directory</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:argument>--branch-coverage</phpunit:argument>
   <phpunit:argument>--log-otr</phpunit:argument>
   <phpunit:argument>%s</phpunit:argument>
   <phpunit:configurationFile path="%sphpunit-with-no-required-constructor-arguments.xml" sha256="%s"/>
   <phpunit:bootstrap path="%sautoload.php"/>
  </phpunit:invocation>
 </infrastructure>
 <e:started id="0" name="PHPUnit" time="%s"/>
 <e:finished id="0" time="%s">
  <attachments>
   <phpunit:outcome status="not-started" shellExitCode="1" time="%s" duration="0.000">
    <phpunit:reason>CustomDriver 1.0.0 does not support branch coverage</phpunit:reason>
    <phpunit:tests run="0" assertions="0" errored="0" failed="0" skipped="0" incomplete="0" risky="0"/>
    <phpunit:issuesTriggeredByTests errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="0"/>
    <phpunit:issuesTriggeredByTestRunner errors="0" deprecations="0" notices="0" warnings="0" phpunitErrors="0" phpunitDeprecations="0" phpunitNotices="0" phpunitWarnings="1"/>
   </phpunit:outcome>
  </attachments>
 </e:finished>
</e:events>
