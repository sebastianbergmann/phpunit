--TEST--
phpunit --log-json /path/to/logfile _files/ChildProcessEndsAbnormallyAfterTestTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/ChildProcessEndsAbnormallyAfterTestTest.php';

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
        "selected": 3,
        "run": 3,
        "passed": 2,
        "failed": 1,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 3
    },
    "observations": [
        {
            "kind": "child-process-ended-abnormally",
            "origin": "test",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\ChildProcessEndsAbnormallyAfterTestTest::testThatPassesInChildProcessThatThenEndsWithExitCodeThatSignalsFailure",
                "file": "%sChildProcessEndsAbnormallyAfterTestTest.php",
                "line": 19
            },
            "childProcess": {
                "exitCode": 3,
                "signal": null,
                "usableResult": true,
                "stderr": false
            }
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\ChildProcessEndsAbnormallyAfterTestTest::testThatFailsInChildProcessThatThenEndsWithExitCodeThatSignalsFailure",
                "file": "%sChildProcessEndsAbnormallyAfterTestTest.php",
                "line": 32
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that false is true.",
            "file": "%sChildProcessEndsAbnormallyAfterTestTest.php",
            "line": 41,
            "trace": [
                "%sChildProcessEndsAbnormallyAfterTestTest.php:41"
            ],
            "childProcess": {
                "exitCode": 3,
                "signal": null,
                "usableResult": true,
                "stderr": false
            }
        }
    ]
}
