--TEST--
phpunit --log-json /path/to/logfile _files/ExceptionInPreConditionAndPostConditionTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/ExceptionInPreConditionAndPostConditionTest.php';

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
        "selected": 2,
        "run": 2,
        "passed": 0,
        "failed": 0,
        "errored": 2,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "error",
            "origin": "test",
            "phase": "pre-condition",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\Json\\ExceptionInPreConditionAndPostConditionTest::preCondition",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\ExceptionInPreConditionAndPostConditionTest::testThatIsNotReachedBecausePreConditionRaisesAnException",
                "file": "%sExceptionInPreConditionAndPostConditionTest.php",
                "line": 19
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in pre-condition",
            "file": "%sExceptionInPreConditionAndPostConditionTest.php",
            "line": 33,
            "trace": [
                "%sExceptionInPreConditionAndPostConditionTest.php:33"
            ]
        },
        {
            "kind": "error",
            "origin": "test",
            "phase": "post-condition",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\Json\\ExceptionInPreConditionAndPostConditionTest::postCondition",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\ExceptionInPreConditionAndPostConditionTest::testThatPassesBeforePostConditionRaisesAnException",
                "file": "%sExceptionInPreConditionAndPostConditionTest.php",
                "line": 24
            },
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "exception in post-condition",
            "file": "%sExceptionInPreConditionAndPostConditionTest.php",
            "line": 41,
            "trace": [
                "%sExceptionInPreConditionAndPostConditionTest.php:41"
            ]
        }
    ]
}
