--TEST--
PHPT runner does not run a test whose INI section references a temporary directory with a path that contains a line break
--SKIPIF--
<?php declare(strict_types=1);
if (PHP_OS_FAMILY === 'Windows') {
    print 'skip: The TMPDIR environment variable is not used on Windows';
}
--FILE--
<?php declare(strict_types=1);
\putenv("TMPDIR=/tmp\rdirectory");

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-ini-tmp-line-break.phpt';
$_SERVER['argv'][] = __DIR__ . '/../_files/phpt-ini-env-substitution.phpt';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       %s

ES                                                                  2 / 2 (100%)

Time: %s, Memory: %s

There was 1 error:

1) %sphpt-ini-tmp-line-break.phpt
PHPUnit\Runner\Phpt\PlaceholderValueContainsLineBreakException: The value of {TMP} in the --INI-- section contains a line-break character, which is not permitted

ERRORS!
Tests: 2, Assertions: 0, Errors: 1, Skipped: 1.
