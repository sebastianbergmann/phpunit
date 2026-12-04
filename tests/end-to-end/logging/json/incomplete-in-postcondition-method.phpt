--TEST--
The phase of a test that is marked incomplete in a post-condition method is "post-condition"
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/MarkedIncompleteInPostConditionTest.php';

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
        "selected": 1,
        "run": 1,
        "passed": 0,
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
            "phase": "post-condition",
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\MarkedIncompleteInPostConditionTest::testOne",
                "file": "%sMarkedIncompleteInPostConditionTest.php",
                "line": %d
            },
            "message": "message",
            "file": "%sMarkedIncompleteInPostConditionTest.php",
            "line": %d,
            "trace": [
                "%sMarkedIncompleteInPostConditionTest.php:%d"
            ]
        }
    ]
}
