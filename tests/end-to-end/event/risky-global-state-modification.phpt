--TEST--
The right events are emitted in the right order for a test that is considered risky because it modified global state
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--globals-backup';
$_SERVER['argv'][] = '--static-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/RiskyBecauseGlobalStateModificationTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Triggered PHPUnit Deprecation (The "--globals-backup" CLI option is deprecated and will be removed in PHPUnit 15.)
Test Runner Triggered PHPUnit Deprecation (The "--static-backup" CLI option is deprecated and will be removed in PHPUnit 15.)
Test Runner Triggered PHPUnit Deprecation (The "--strict-global-state" CLI option is deprecated and will be removed in PHPUnit 15.)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest, 1 test)
Test Preparation Started (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest::testOne)
Test Prepared (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest::testOne)
Test Passed (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest::testOne)
Test Considered Risky (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest::testOne)
This test modified global state but was not expected to do so
--- Global variables before the test
+++ Global variables after the test
%A
+    'variable' => 'value',
%A
Test Finished (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest::testOne)
Test Suite Finished (PHPUnit\TestFixture\Event\RiskyBecauseGlobalStateModificationTest, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 0)
