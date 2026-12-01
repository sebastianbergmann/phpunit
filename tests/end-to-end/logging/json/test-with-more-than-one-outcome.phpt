--TEST--
phpunit --log-json /path/to/logfile ../_files/TestWithMoreThanOneOutcomeTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../_files/TestWithMoreThanOneOutcomeTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/print_result.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print_result($logfile);

unlink($logfile);
--EXPECTF--
{
    "schemaVersion": 1,
    "outcome": {
        "status": "completed",
        "shellExitCode": 2,
        "time": "%s",
        "duration": %f
    },
    "tests": {
        "selected": 6,
        "run": 7,
        "passed": 1,
        "failed": 1,
        "errored": 4,
        "skipped": 2,
        "incomplete": 0,
        "risky": 0,
        "assertions": 4
    },
    "observations": [
        {
            "kind": "error",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testExceptionAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 42
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in test",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 44,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:44"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "after-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::tearDown",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testExceptionAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 42
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\AssertionFailedError",
                "type": "assertion"
            },
            "message": "assertion failure in tearDown()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 39,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:39"
            ]
        },
        {
            "kind": "skipped",
            "origin": "test",
            "phase": "test",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testSkippedAndExceptionInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 47
            },
            "message": "skipped in test"
        },
        {
            "kind": "error",
            "origin": "test",
            "phase": "after-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::tearDown",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testSkippedAndExceptionInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 47
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in tearDown()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 36,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:36"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testAssertionFailureAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 52
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\AssertionFailedError",
                "type": "assertion"
            },
            "message": "assertion failure in test",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 54,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:54"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "after-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::tearDown",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testAssertionFailureAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 52
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\AssertionFailedError",
                "type": "assertion"
            },
            "message": "assertion failure in tearDown()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 39,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:39"
            ]
        },
        {
            "kind": "error",
            "origin": "test",
            "phase": "before-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::setUp",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testExceptionInSetUpAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 57
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in setUp()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 20,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:20"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "after-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::tearDown",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testExceptionInSetUpAndAssertionFailureInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 57
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\AssertionFailedError",
                "type": "assertion"
            },
            "message": "assertion failure in tearDown()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 39,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:39"
            ]
        },
        {
            "kind": "skipped",
            "origin": "test",
            "phase": "before-test-method",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testSkippedInSetUpAndExceptionInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 62
            },
            "message": "skipped in setUp()"
        },
        {
            "kind": "error",
            "origin": "test",
            "phase": "after-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::tearDown",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestWithMoreThanOneOutcomeTest::testSkippedInSetUpAndExceptionInTearDown",
                "file": "%sTestWithMoreThanOneOutcomeTest.php",
                "line": 62
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in tearDown()",
            "file": "%sTestWithMoreThanOneOutcomeTest.php",
            "line": 36,
            "trace": [
                "%sTestWithMoreThanOneOutcomeTest.php:36"
            ]
        }
    ]
}
