--TEST--
PHPUNIT_COMPACT_OUTPUT=1 activates compact output
--ENV--
PHPUNIT_COMPACT_OUTPUT=1
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../_files/basic/SuccessTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

OK (1 test, 1 assertion)

--- RECEIPT
PHPUnit: %s
PHP: %s
Arguments: --do-not-record-test-run-history --no-configuration %s
Working directory: %s
Started: %s
Ended: %s (completed)
Duration: %s seconds
Shell exit code: 0
Tests: 1 run, 1 assertion
