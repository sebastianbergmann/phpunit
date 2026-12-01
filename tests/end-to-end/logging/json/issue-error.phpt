--TEST--
phpunit --log-json /path/to/logfile ../open-test-reporting/_files/ErrorIssueTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../open-test-reporting/_files/ErrorIssueTest.php';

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
        "selected": 1,
        "run": 1,
        "passed": 0,
        "failed": 0,
        "errored": 1,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 0
    },
    "observations": [
        {
            "kind": "error",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\OpenTestReporting\\ErrorIssueTest::testOne",
                "file": "%sErrorIssueTest.php",
                "line": 18
            },
            "throwable": {
                "class": "PHPUnit\\Runner\\ErrorException",
                "type": "triggered-error"
            },
            "message": "E_USER_ERROR was triggered",
            "file": "%sErrorIssueTest.php",
            "line": 20,
            "trace": [
                "%sErrorIssueTest.php:20"
            ]
        },
        {
            "kind": "triggered-error",
            "origin": "test",
            "failsRun": true,
            "count": 1,
            "tests": [
                "PHPUnit\\TestFixture\\OpenTestReporting\\ErrorIssueTest::testOne"
            ],
            "message": "message",
            "file": "%sErrorIssueTest.php",
            "line": 20
        },
        {
            "kind": "php-deprecation",
            "origin": "test",
            "failsRun": false,
            "triggers": [
                "unknown"
            ],
            "count": 1,
            "tests": [
                "PHPUnit\\TestFixture\\OpenTestReporting\\ErrorIssueTest::testOne"
            ],
            "message": "Passing E_USER_ERROR to trigger_error() is deprecated since 8.4, throw an exception or call exit with a string message instead",
            "file": "%sErrorIssueTest.php",
            "line": 20
        }
    ]
}
