--TEST--
phpunit --log-json /path/to/logfile ../_files/TestInSeparateProcessEndsUnexpectedlyTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../_files/TestInSeparateProcessEndsUnexpectedlyTest.php';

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
        "passed": 1,
        "failed": 0,
        "errored": 1,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "error",
            "origin": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\TestInSeparateProcessEndsUnexpectedlyTest::testOne",
                "file": "%sTestInSeparateProcessEndsUnexpectedlyTest.php",
                "line": 18
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\AssertionFailedError",
                "type": "exception"
            },
            "message": "Test was run in child process and ended unexpectedly",
            "childProcess": {
                "exitCode": 2,
                "signal": null,
                "usableResult": false,
                "stderr": false
            }
        }
    ]
}
