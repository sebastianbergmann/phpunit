--TEST--
phpunit --log-json /path/to/logfile --fail-on-warning --do-not-fail-on-phpunit-warning --log-junit /not/a/directory/junit.xml ../open-test-reporting/_files/PhpWarningIssueTest.php
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = '--fail-on-warning';
$_SERVER['argv'][] = '--do-not-fail-on-phpunit-warning';
$_SERVER['argv'][] = '--log-junit';
$_SERVER['argv'][] = __FILE__ . '/junit.xml';
$_SERVER['argv'][] = __DIR__ . '/../open-test-reporting/_files/PhpWarningIssueTest.php';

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
        "risky": 0,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "php-warning",
            "origin": "test",
            "failsRun": true,
            "count": 1,
            "tests": [
                "PHPUnit\\TestFixture\\OpenTestReporting\\PhpWarningIssueTest::testOne"
            ],
            "message": "file_get_contents(%S): Failed to open stream: No such file or directory",
            "file": "%sPhpWarningIssueTest.php",
            "line": 19
        },
        {
            "kind": "phpunit-warning",
            "origin": "test-runner",
            "failsRun": false,
            "message": "Cannot log test results in JUnit XML format to \"%s\": Directory \"%s\" does not exist and could not be created"
        }
    ]
}
