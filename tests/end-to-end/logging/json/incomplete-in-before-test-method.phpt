--TEST--
phpunit --log-json /path/to/logfile ../_files/MarkedIncompleteInSetUpTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../_files/MarkedIncompleteInSetUpTest.php';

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
        "shellExitCode": 0,
        "time": "%s",
        "duration": %f
    },
    "tests": {
        "selected": 2,
        "run": 2,
        "passed": 1,
        "failed": 0,
        "errored": 0,
        "skipped": 0,
        "incomplete": 1,
        "risky": 0,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "incomplete",
            "origin": "test",
            "phase": "before-test-method",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\MarkedIncompleteInSetUpTest::testOne",
                "file": "%sMarkedIncompleteInSetUpTest.php",
                "line": 23
            },
            "message": "message",
            "file": "%sMarkedIncompleteInSetUpTest.php",
            "line": 19,
            "trace": [
                "%sMarkedIncompleteInSetUpTest.php:19"
            ]
        }
    ]
}
