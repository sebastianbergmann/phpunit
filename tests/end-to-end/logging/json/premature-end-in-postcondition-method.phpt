--TEST--
The phase of a test that ends the PHP process in a post-condition method is "post-condition"
--FILE--
<?php declare(strict_types=1);
use function PHPUnit\TestFixture\print_result;

$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../_files/premature-end/ExitInPostConditionMethodTest.php';

require __DIR__ . '/../../../bootstrap.php';
require __DIR__ . '/print_result.php';

// the test runner does not return: an object is destructed after the
// functions that are called when the PHP process ends were called
$printer = new class($logfile)
{
    private string $logfile;

    public function __construct(string $logfile)
    {
        $this->logfile = $logfile;
    }

    public function __destruct()
    {
        print PHP_EOL;

        print_result($this->logfile);

        unlink($this->logfile);
    }
};

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
Fatal error: Premature end of PHP process when running PHPUnit\TestFixture\PrematureEnd\ExitInPostConditionMethodTest::testOne.

{
    "schemaVersion": 1,
    "outcome": {
        "status": "ended-prematurely",
        "shellExitCode": 2,
        "time": "%s",
        "duration": %f
    },
    "tests": {
        "selected": 1,
        "run": 0,
        "passed": 0,
        "failed": 0,
        "errored": 0,
        "skipped": 0,
        "incomplete": 0,
        "risky": 0,
        "assertions": 0
    },
    "observations": [
        {
            "kind": "premature-end",
            "origin": "test",
            "phase": "post-condition",
            "failsRun": true,
            "test": {
                "id": "PHPUnit\\TestFixture\\PrematureEnd\\ExitInPostConditionMethodTest::testOne",
                "file": "%sExitInPostConditionMethodTest.php",
                "line": %d
            },
            "message": "Fatal error: Premature end of PHP process when running PHPUnit\\TestFixture\\PrematureEnd\\ExitInPostConditionMethodTest::testOne."
        }
    ]
}
