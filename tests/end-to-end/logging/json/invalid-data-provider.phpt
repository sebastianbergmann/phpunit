--TEST--
phpunit --log-json /path/to/logfile ../../_files/data-provider/EmptyDatasetTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../_files/data-provider/EmptyDatasetTest.php';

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
        "selected": 0,
        "run": 0,
        "passed": 0,
        "failed": 0,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 0
    },
    "observations": [
        {
            "kind": "no-tests",
            "origin": "test-runner",
            "failsRun": false
        },
        {
            "kind": "phpunit-error",
            "origin": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\DataProvider\\EmptyDatasetTest::testOne",
                "file": "%sEmptyDatasetTest.php",
                "line": 23
            },
            "message": "The data provider specified for PHPUnit\\TestFixture\\DataProvider\\EmptyDatasetTest::testOne is invalid\nEmpty data set provided by data provider\n"
        },
        {
            "kind": "phpunit-warning",
            "origin": "test-runner",
            "failsRun": true,
            "message": "No tests found in class \"PHPUnit\\TestFixture\\DataProvider\\EmptyDatasetTest\"."
        }
    ]
}
