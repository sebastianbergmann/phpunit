--TEST--
phpunit --log-json /path/to/logfile --timeout 1 ../../_files/timeout/SlowTest.php
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = '--timeout';
$_SERVER['argv'][] = '1';
$_SERVER['argv'][] = __DIR__ . '/../../_files/timeout/SlowTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/print_result.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print_result($logfile);

unlink($logfile);
--EXPECTF--
{
    "schemaVersion": 1,
    "outcome": {
        "status": "time-limit-exceeded",
        "shellExitCode": 124,
        "time": "%s",
        "duration": %f
    },
    "tests": {
        "selected": 2,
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
                "id": "PHPUnit\\TestFixture\\Timeout\\SlowTest::testOne",
                "file": "%sSlowTest.php",
                "line": 17
            },
            "throwable": {
                "class": "PHPUnit\\Runner\\TimeLimit\\TimeLimitExceededException",
                "type": "exception"
            },
            "message": "This test was aborted because the time limit of 1 second for the test run was exceeded",
            "file": "%sSlowTest.php",
            "line": 19,
            "trace": [
                "%sSlowTest.php:19"
            ]
        },
        {
            "kind": "time-limit-exceeded",
            "origin": "test-runner",
            "scope": "test-run",
            "limit": 1,
            "failsRun": true
        }
    ]
}
