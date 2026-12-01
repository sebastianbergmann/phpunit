--TEST--
phpunit --log-json /path/to/logfile ../_files/SkippedBecauseDependencyFailedTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../_files/SkippedBecauseDependencyFailedTest.php';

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
        "passed": 1,
        "failed": 1,
        "errored": 0,
        "skipped": 1,
        "incomplete": 0,
        "risky": 0,
        "assertions": 2
    },
    "observations": [
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\SkippedBecauseDependencyFailedTest::testOne",
                "file": "%sSkippedBecauseDependencyFailedTest.php",
                "line": 17
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that false is true.",
            "file": "%sSkippedBecauseDependencyFailedTest.php",
            "line": 19,
            "trace": [
                "%sSkippedBecauseDependencyFailedTest.php:19"
            ]
        },
        {
            "kind": "skipped",
            "origin": "test",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\SkippedBecauseDependencyFailedTest::testTwo",
                "file": "%sSkippedBecauseDependencyFailedTest.php",
                "line": 23
            },
            "message": "This test depends on \"PHPUnit\\TestFixture\\Logging\\SkippedBecauseDependencyFailedTest::testOne\" to pass"
        }
    ]
}
