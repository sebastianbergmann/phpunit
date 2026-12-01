--TEST--
phpunit --log-json /path/to/logfile _files/PhpErrorInTestAndInSetUpTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/_files/PhpErrorInTestAndInSetUpTest.php';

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
            "phase": "test",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\PhpErrorInTestAndInSetUpTest::testThatRaisesAnError",
                "file": "%sPhpErrorInTestAndInSetUpTest.php",
                "line": 24
            },
            "throwable": {
                "class": "DivisionByZeroError",
                "type": "error"
            },
            "message": "Division by zero",
            "file": "%sPhpErrorInTestAndInSetUpTest.php",
            "line": 26,
            "trace": [
                "%sPhpErrorInTestAndInSetUpTest.php:26"
            ]
        },
        {
            "kind": "error",
            "origin": "test",
            "phase": "before-test-method",
            "hookMethod": "PHPUnit\\TestFixture\\Logging\\Json\\PhpErrorInTestAndInSetUpTest::setUp",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\Logging\\Json\\PhpErrorInTestAndInSetUpTest::testThatIsNotReachedBecauseSetUpRaisesAnError",
                "file": "%sPhpErrorInTestAndInSetUpTest.php",
                "line": 29
            },
            "throwable": {
                "class": "DivisionByZeroError",
                "type": "error"
            },
            "message": "Division by zero",
            "file": "%sPhpErrorInTestAndInSetUpTest.php",
            "line": 20,
            "trace": [
                "%sPhpErrorInTestAndInSetUpTest.php:20"
            ]
        }
    ]
}
