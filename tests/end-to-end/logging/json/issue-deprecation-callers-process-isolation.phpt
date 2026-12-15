--TEST--
The result of the test run in JSON format lists the locations from which deprecated code was called when tests are run in separate processes
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/callers-of-deprecated-code/phpunit.xml';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--process-isolation';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/print_result.php';

chdir(__DIR__ . '/_files/callers-of-deprecated-code');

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
        "selected": 4,
        "run": 4,
        "passed": 4,
        "failed": 0,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 5
    },
    "observations": [
        {
            "kind": "deprecation",
            "origin": "test",
            "failsRun": false,
            "triggers": [
                "direct"
            ],
            "count": 4,
            "tests": [
                "PHPUnit\\TestFixture\\Logging\\Json\\CallersOfDeprecatedCode\\CallersOfDeprecatedCodeTest::testFirstCaller",
                "PHPUnit\\TestFixture\\Logging\\Json\\CallersOfDeprecatedCode\\CallersOfDeprecatedCodeTest::testFirstCallerAgainAndSecondCaller",
                "PHPUnit\\TestFixture\\Logging\\Json\\CallersOfDeprecatedCode\\CallersOfDeprecatedCodeTest::testCallsDeprecatedCodeItself"
            ],
            "message": "deprecatedMethod() is deprecated",
            "file": "vendor%sLibrary.php",
            "line": 11,
            "callers": [
                {
                    "file": "src%sFirstCaller.php",
                    "line": 16,
                    "count": 2
                },
                {
                    "file": "src%sSecondCaller.php",
                    "line": 16,
                    "count": 1
                },
                {
                    "file": "tests%sCallersOfDeprecatedCodeTest.php",
                    "line": 31,
                    "count": 1
                }
            ]
        },
        {
            "kind": "deprecation",
            "origin": "test",
            "failsRun": false,
            "triggers": [
                "self"
            ],
            "count": 1,
            "tests": [
                "PHPUnit\\TestFixture\\Logging\\Json\\CallersOfDeprecatedCode\\CallersOfDeprecatedCodeTest::testTriggersDeprecationItself"
            ],
            "message": "triggered in test method",
            "file": "tests%sCallersOfDeprecatedCodeTest.php",
            "line": 36
        }
    ]
}
