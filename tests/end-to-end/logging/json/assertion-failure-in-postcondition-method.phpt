--TEST--
phpunit --log-json /path/to/logfile ../../event/_files/AssertionFailureInPostConditionTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/AssertionFailureInPostConditionTest.php';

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
        "shellExitCode": 1,
        "time": "%s",
        "duration": %f
    },
    "tests": {
        "selected": 1,
        "run": 1,
        "passed": 0,
        "failed": 1,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 2
    },
    "observations": [
        {
            "kind": "failure",
            "origin": "test",
            "phase": "post-condition",
            "hookMethod": "PHPUnit\\TestFixture\\Event\\AssertionFailureInPostConditionTest::postCondition",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Event\\AssertionFailureInPostConditionTest::testOne",
                "file": "%sAssertionFailureInPostConditionTest.php",
                "line": 23
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that false is true.",
            "file": "%sAssertionFailureInPostConditionTest.php",
            "line": 20,
            "trace": [
                "%sAssertionFailureInPostConditionTest.php:20"
            ]
        }
    ]
}
