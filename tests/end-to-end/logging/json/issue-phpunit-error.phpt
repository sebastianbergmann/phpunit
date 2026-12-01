--TEST--
phpunit --log-json /path/to/logfile ../open-test-reporting/_files/PhpunitErrorIssueTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../open-test-reporting/_files/PhpunitErrorIssueTest.php';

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
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "phpunit-error",
            "origin": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\OpenTestReporting\\PhpunitErrorIssueTest::testOne",
                "file": "%sPhpunitErrorIssueTest.php",
                "line": 17
            },
            "message": "message"
        }
    ]
}
