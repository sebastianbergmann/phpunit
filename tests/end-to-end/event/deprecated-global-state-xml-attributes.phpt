--TEST--
The right events are emitted in the right order when deprecated XML configuration attributes for dealing with global state are used
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/deprecated-global-state-xml-attributes';
$_SERVER['argv'][] = '--debug';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Triggered PHPUnit Deprecation (The "backupGlobals" attribute is deprecated and will be removed in PHPUnit 15.)
Test Runner Triggered PHPUnit Deprecation (The "backupStaticProperties" attribute is deprecated and will be removed in PHPUnit 15.)
Test Runner Triggered PHPUnit Deprecation (The "beStrictAboutChangesToGlobalState" attribute is deprecated and will be removed in PHPUnit 15.)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (%sphpunit.xml, 1 test)
Test Suite Started (default, 1 test)
Test Suite Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest::testOne)
Test Prepared (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest::testOne)
Test Passed (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest::testOne)
Test Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\Event\DeprecatedGlobalStateXmlAttributes\ExampleTest, 1 test)
Test Suite Finished (default, 1 test)
Test Suite Finished (%sphpunit.xml, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
