--TEST--
Code coverage is collected with Xdebug in the child process of a PHPT test when PCOV is loaded but disabled
--SKIPIF--
<?php declare(strict_types=1);
if (!extension_loaded('pcov') || !extension_loaded('xdebug')) {
    print 'skip: This test requires both PCOV and Xdebug';

    exit;
}

if (!in_array('coverage', xdebug_info('mode'), true)) {
    print 'skip: Xdebug mode must include coverage';
}
--INI--
pcov.enabled=0
xdebug.mode=coverage
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--colors=never';
$_SERVER['argv'][] = '--coverage-text';
$_SERVER['argv'][] = '--coverage-filter';
$_SERVER['argv'][] = __DIR__ . '/_files/phpt-code-coverage-pcov-is-loaded-but-disabled/src';
$_SERVER['argv'][] = \realpath(__DIR__ . '/_files/phpt-code-coverage-pcov-is-loaded-but-disabled/test.phpt');

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s with Xdebug %s

.                                                                   1 / 1 (100%)

Time: %s, Memory: %s

OK (1 test, 1 assertion)


Code Coverage Report:
  %s

 Summary:
  Classes:  100.00% (1/1)
  Methods:  100.00% (1/1)
  Lines:    100.00% (1/1)

PHPUnit\TestFixture\PhptCodeCoveragePcovIsLoadedButDisabled\Greeter
  Methods: 100.00% ( 1/ 1)   Lines: 100.00% (  1/  1)
