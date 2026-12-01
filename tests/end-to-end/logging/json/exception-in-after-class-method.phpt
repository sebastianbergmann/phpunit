--TEST--
phpunit --log-json /path/to/logfile ../../event/_files/ExceptionInTearDownAfterClassTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/ExceptionInTearDownAfterClassTest.php';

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
        "selected": 1,
        "run": 1,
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
            "phase": "after-last-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Event\\ExceptionInTearDownAfterClassTest::tearDownAfterClass",
            "failsRun": true,
            "testClass": "PHPUnit\\TestFixture\\Event\\ExceptionInTearDownAfterClassTest",
            "throwable": {
                "class": "Exception",
                "type": "exception"
            },
            "message": "",
            "file": "%sExceptionInTearDownAfterClassTest.php",
            "line": 19,
            "trace": [
                "%sExceptionInTearDownAfterClassTest.php:19"
            ]
        }
    ]
}
