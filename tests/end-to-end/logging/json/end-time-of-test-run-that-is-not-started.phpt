--TEST--
The result in JSON format and the Open Test Reporting XML logfile of a test run that is not started record the same end time
--FILE--
<?php declare(strict_types=1);
$jsonLogfile = tempnam(sys_get_temp_dir(), __FILE__);
$otrLogfile  = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--no-output';
$_SERVER['argv'][] = '--bootstrap';
$_SERVER['argv'][] = 'does-not-exist.php';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $jsonLogfile;
$_SERVER['argv'][] = '--log-otr';
$_SERVER['argv'][] = $otrLogfile;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

// the test runner does not return: an object is destructed after the
// functions that are called when the PHP process ends were called
$printer = new class($jsonLogfile, $otrLogfile)
{
    private string $jsonLogfile;
    private string $otrLogfile;

    public function __construct(string $jsonLogfile, string $otrLogfile)
    {
        $this->jsonLogfile = $jsonLogfile;
        $this->otrLogfile  = $otrLogfile;
    }

    public function __destruct()
    {
        $document = json_decode(file_get_contents($this->jsonLogfile), true);

        preg_match('/<phpunit:outcome status="not-started" shellExitCode="2" time="([^"]+)"/', file_get_contents($this->otrLogfile), $matches);

        var_dump($document['outcome']['status']);
        var_dump(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $document['outcome']['time']));
        var_dump($document['outcome']['time'] === $matches[1]);

        unlink($this->jsonLogfile);
        unlink($this->otrLogfile);
    }
};

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Cannot open bootstrap script "does-not-exist.php"
string(11) "not-started"
int(1)
bool(true)
