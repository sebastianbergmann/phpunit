--TEST--
phpunit --log-json /path/to/logfile _files/inherited-hook-method/tests
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/inherited-hook-method/tests';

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
        "selected": 2,
        "run": 2,
        "passed": 0,
        "failed": 0,
        "errored": 2,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 0
    },
    "observations": [
        {
            "kind": "error",
            "origin": "test",
            "phase": "before-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\Json\\InheritedHookMethod\\TestCaseWithSetUpThatRaisesException::setUp",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\InheritedHookMethod\\FirstTest::testOne",
                "file": "%sFirstTest.php",
                "line": 16
            },
            "count": 2,
            "tests": [
                "PHPUnit\\TestFixture\\Logging\\Json\\InheritedHookMethod\\FirstTest::testOne",
                "PHPUnit\\TestFixture\\Logging\\Json\\InheritedHookMethod\\SecondTest::testOne"
            ],
            "throwable": {
                "class": "RuntimeException",
                "type": "exception"
            },
            "message": "message",
            "file": "%sTestCaseWithSetUpThatRaisesException.php",
            "line": 19,
            "trace": [
                "%sTestCaseWithSetUpThatRaisesException.php:19"
            ]
        }
    ]
}
