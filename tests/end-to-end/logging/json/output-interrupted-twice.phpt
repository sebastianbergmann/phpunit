--TEST--
phpunit --json ../../_files/stop-on-fail-on/InterruptTwiceTest.php
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcntl')) {
    echo 'skip: Extension pcntl is required';
} elseif (!extension_loaded('posix')) {
    echo 'skip: Extension posix is required';
}
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--json';
$_SERVER['argv'][] = __DIR__ . '/../../_files/stop-on-fail-on/InterruptTwiceTest.php';

require __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
{"schemaVersion":1,"invocation":%s,"outcome":{"status":"interrupted","shellExitCode":130,"time":"%s","duration":%f},"tests":{"selected":3,"run":1,"passed":1,"failed":0,"errored":0,"skipped":0,"incomplete":0,"risky":0,"assertions":1},"observations":[]}
