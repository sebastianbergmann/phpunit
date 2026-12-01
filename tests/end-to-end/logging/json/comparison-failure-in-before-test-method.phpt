--TEST--
phpunit --log-json /path/to/logfile ../open-test-reporting/_files/ComparisonFailureInBeforeTestMethodTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../open-test-reporting/_files/ComparisonFailureInBeforeTestMethodTest.php';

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
            "hookMethod": "PHPUnit\\TestFixture\\OpenTestReporting\\ComparisonFailureInBeforeTestMethodTest::setUp",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\OpenTestReporting\\ComparisonFailureInBeforeTestMethodTest::testOne",
                "file": "%sComparisonFailureInBeforeTestMethodTest.php",
                "line": 21
            },
            "throwable": {
                "class": "PHPUnit\\Framework\\ExpectationFailedException",
                "type": "assertion"
            },
            "message": "Failed asserting that two arrays are identical.",
            "file": "%sComparisonFailureInBeforeTestMethodTest.php",
            "line": 18,
            "trace": [
                "%sComparisonFailureInBeforeTestMethodTest.php:18"
            ],
            "diff": "\n--- Expected\n+++ Actual\n@@ @@\n Array &0 [\n     0 => 'a',\n-    1 => 'b',\n+    1 => 'x',\n     2 => 'c',\n ]\n"
        }
    ]
}
