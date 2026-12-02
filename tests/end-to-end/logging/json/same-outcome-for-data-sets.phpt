--TEST--
phpunit --log-json /path/to/logfile _files/SameOutcomeForDataSetsTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/SameOutcomeForDataSetsTest.php';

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
        "selected": 6,
        "run": 6,
        "passed": 0,
        "failed": 4,
        "errored": 0,
        "skipped": 2,
        "incomplete": 0,
        "risky": 0,
        "assertions": 4
    },
    "observations": [
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#0",
                "file": "%sSameOutcomeForDataSetsTest.php",
                "line": %d
            },
            "count": 2,
            "tests": [
                "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#0",
                "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInTheSameWayForEachDataSet#two"
            ],
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that two strings are identical.",
            "diff": "\n--- Expected\n+++ Actual\n@@ @@\n-'expected'\n+'actual'\n",
            "file": "%sSameOutcomeForDataSetsTest.php",
            "line": %d,
            "trace": [
                "%sSameOutcomeForDataSetsTest.php:%d"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInAnotherWayForEachDataSet#0",
                "file": "%sSameOutcomeForDataSetsTest.php",
                "line": %d
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that 1 is identical to 0.",
            "file": "%sSameOutcomeForDataSetsTest.php",
            "line": %d,
            "trace": [
                "%sSameOutcomeForDataSetsTest.php:%d"
            ]
        },
        {
            "kind": "failure",
            "origin": "test",
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testFailsInAnotherWayForEachDataSet#two",
                "file": "%sSameOutcomeForDataSetsTest.php",
                "line": %d
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that 2 is identical to 0.",
            "file": "%sSameOutcomeForDataSetsTest.php",
            "line": %d,
            "trace": [
                "%sSameOutcomeForDataSetsTest.php:%d"
            ]
        },
        {
            "kind": "skipped",
            "origin": "test",
            "phase": "test",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testIsSkippedInTheSameWayForEachDataSet#0",
                "file": "%sSameOutcomeForDataSetsTest.php",
                "line": %d
            },
            "count": 2,
            "tests": [
                "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testIsSkippedInTheSameWayForEachDataSet#0",
                "PHPUnit\\TestFixture\\Logging\\Json\\SameOutcomeForDataSetsTest::testIsSkippedInTheSameWayForEachDataSet#two"
            ],
            "message": "message"
        }
    ]
}
