--TEST--
Test runner emits warning when --testdox-text is used with a socket that cannot be opened
--FILE--
<?php declare(strict_types=1);
// a port that nothing listens on
$server  = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($server, false);

fclose($server);

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--testdox-text';
$_SERVER['argv'][] = 'socket://' . $address;
$_SERVER['argv'][] = __DIR__ . '/../../_files/basic/SuccessTest.php';

require_once __DIR__ . '/../../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

There was 1 PHPUnit test runner warning:

1) Cannot log test results in TestDox plain text format to "socket://127.0.0.1:%d": Cannot open socket 127.0.0.1:%d

OK, but there were issues!
Tests: 1, Assertions: 1, PHPUnit Warnings: 1.
