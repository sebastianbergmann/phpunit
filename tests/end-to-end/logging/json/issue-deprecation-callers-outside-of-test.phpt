--TEST--
The result of the test run in JSON format lists the location from which deprecated code was called while a test file was loaded
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--configuration';
$_SERVER['argv'][] = __DIR__ . '/_files/callers-of-deprecated-code/phpunit.xml';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/callers-of-deprecated-code/CallsDeprecatedCodeWhenFileIsLoadedTest.php';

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
            "kind": "deprecation",
            "origin": "test-runner",
            "failsRun": false,
            "triggers": [
                "indirect"
            ],
            "message": "deprecatedMethod() is deprecated",
            "file": "vendor%sLibrary.php",
            "line": 11,
            "callers": [
                {
                    "file": "CallsDeprecatedCodeWhenFileIsLoadedTest.php",
                    "line": 14,
                    "count": 1
                }
            ]
        }
    ]
}
