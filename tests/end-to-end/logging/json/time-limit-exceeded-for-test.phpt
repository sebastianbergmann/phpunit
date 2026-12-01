--TEST--
phpunit --log-json /path/to/logfile --enforce-time-limit ../../event/_files/RiskyBecauseTimeLimitExceededTest.php
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) echo 'skip: Extension pcntl is required';
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = '--enforce-time-limit';
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/RiskyBecauseTimeLimitExceededTest.php';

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
        "incomplete": 0,
        "risky": 1,
        "assertions": 1
    },
    "observations": [
        {
            "kind": "time-limit-exceeded",
            "origin": "test",
            "scope": "test",
            "limit": 1,
            "failsRun": false,
            "test": {
                "id": "PHPUnit\\TestFixture\\Event\\RiskyBecauseTimeLimitExceededTest::testOne",
                "file": "%sRiskyBecauseTimeLimitExceededTest.php",
                "line": 19
            }
        }
    ]
}
