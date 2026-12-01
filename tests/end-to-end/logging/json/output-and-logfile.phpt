--TEST--
phpunit --json --log-json /path/to/logfile ../../event/_files/SuccessTest.php
--FILE--
<?php declare(strict_types=1);
$logfile = tempnam(sys_get_temp_dir(), __FILE__);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = '--log-json';
$_SERVER['argv'][] = $logfile;
$_SERVER['argv'][] = __DIR__ . '/../../event/_files/SuccessTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);

print file_get_contents($logfile);

unlink($logfile);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"completed","shellExitCode":0,%s},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[]}
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"completed","shellExitCode":0,%s},"tests":{"selected":1,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[]}
