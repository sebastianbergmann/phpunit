--TEST--
phpunit --log-json /path/to/logfile --fail-on-risky ../open-test-reporting/_files/RiskyIssueTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = '--fail-on-risky';
$_SERVER['argv'][] = __DIR__ . '/../open-test-reporting/_files/RiskyIssueTest.php';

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
        "passed": 1,
        "failed": 0,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 1,
        "assertions": 0
    },
    "observations": [
        {
            "kind": "risky",
            "origin": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\OpenTestReporting\\RiskyIssueTest::testOne",
                "file": "%sRiskyIssueTest.php",
                "line": 16
            },
            "message": "This test did not perform any assertions"
        }
    ]
}
