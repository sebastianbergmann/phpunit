--TEST--
phpunit --json --log-json /path/to/logfile --details-limit 100 ../../_files/details-limit/DetailsTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = '--details-limit';
$_SERVER['argv'][] = '100';
$_SERVER['argv'][] = '--filter';
$_SERVER['argv'][] = 'testErrorsWithLongMessageAndLongStackTrace';
$_SERVER['argv'][] = __DIR__ . '/../../_files/details-limit/DetailsTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/print_result.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print_result($logfile);

unlink($logfile);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"completed","shellExitCode":2,"time":"%s","duration":%f},"tests":{"selected":1,"run":1,"passed":0,"failed":0,"errored":1,"skipped":0,"incomplete":0,"risky":0,"assertions":0},"observations":[{"kind":"error","origin":"test","phase":"test","failsRun":true,"test":{"id":"PHPUnit\\TestFixture\\DetailsLimit\\DetailsTest::testErrorsWithLongMessageAndLongStackTrace","file":"%sDetailsTest.php","line":%d},"throwable":{"class":"RuntimeException","type":"exception"},"message":"message message message message message message message message message message message message mess","file":"%sDetailsTest.php","line":%d,"trace":["%sDetailsTest.php:%d"],"truncated":{"message":400,"trace":12}}]}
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
                "id": "PHPUnit\\TestFixture\\DetailsLimit\\DetailsTest::testErrorsWithLongMessageAndLongStackTrace",
                "file": "%sDetailsTest.php",
                "line": %d
            },
            "throwable": {
                "class": "RuntimeException",
                "type": "exception"
            },
            "message": "message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message message ",
            "file": "%sDetailsTest.php",
            "line": %d,
            "trace": [
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d",
                "%sDetailsTest.php:%d"
            ]
        }
    ]
}
