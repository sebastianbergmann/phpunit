--TEST--
phpunit --log-json /path/to/logfile ../../event/_files/AssertionFailureInSetUpTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/AssertionFailureInSetUpTest.php';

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
        "assertions": 1
    },
    "observations": [
        {
            "kind": "failure",
            "origin": "test",
            "phase": "before-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Event\\AssertionFailureInSetUpTest::beforeTest",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Event\\AssertionFailureInSetUpTest::testOne",
                "file": "%sAssertionFailureInSetUpTest.php",
                "line": 23
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that false is true.",
            "file": "%sAssertionFailureInSetUpTest.php",
            "line": 20,
            "trace": [
                "%sAssertionFailureInSetUpTest.php:20"
            ]
        }
    ]
}
