--TEST--
PHPT runner does not run a test whose INI section references an environment variable that contains a line break
--FILE--
<?php declare(strict_types=1);
\putenv("PHPT_INI_ENV_LINE_BREAK=value\ndocref_ext=value-of-another-setting");

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-ini-env-line-break.phpt';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (1 test)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (1 test)
Test Suite Started (%s%ephpt-ini-env-line-break.phpt, 1 test)
Test Preparation Started (%s%ephpt-ini-env-line-break.phpt)
Test Prepared (%s%ephpt-ini-env-line-break.phpt)
Test Errored (%s%ephpt-ini-env-line-break.phpt)
The value of {ENV:PHPT_INI_ENV_LINE_BREAK} in the --INI-- section contains a line-break character, which is not permitted
Test Finished (%s%ephpt-ini-env-line-break.phpt)
Test Suite Finished (%s%ephpt-ini-env-line-break.phpt, 1 test)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)
