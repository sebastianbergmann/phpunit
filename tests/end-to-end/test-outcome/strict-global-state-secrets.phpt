--TEST--
Only what a test modified is reported when it modifies global state, and not the values of environment variables
--FILE--
<?php declare(strict_types=1);
$_ENV['SECRET_BEFORE']    = 'secret';
$_ENV['CHANGED']          = 'secret';
$_ENV['SECRET_AFTER']     = 'secret';
$_SERVER['SECRET_BEFORE'] = 'secret';
$_SERVER['CHANGED']       = 'secret';
$_SERVER['REMOVED']       = 'secret';
$_SERVER['SECRET_AFTER']  = 'secret';
$_GET                     = ['secret-before' => 'secret', 'changed' => 'before', 'secret-after' => 'secret'];
$configuration            = ['secret-before' => 'secret', 'changed' => 'before', 'secret-after' => 'secret'];

$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--globals-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = __DIR__ . '/../_files/strict-global-state/tests/SecretsTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

RRR                                                                 3 / 3 (100%)

Time: %s, Memory: %s

There were 3 risky tests:

1) TestFixture\StrictGlobalState\SecretsTest::testModifiesEnvironment
This test modified global state but was not expected to do so
Values are not shown because they can be secrets
* $_ENV['CHANGED'] was changed
* $_SERVER['CHANGED'] was changed
* $_SERVER['REMOVED'] was removed
* $_SERVER['ADDED'] was added

%s:%d

2) TestFixture\StrictGlobalState\SecretsTest::testModifiesElementOfGlobalVariable
This test modified global state but was not expected to do so
--- Global variables before the test
+++ Global variables after the test
@@ @@
 Array &0 [
     'configuration' => Array &1 [
-        'changed' => 'before',
+        'changed' => 'after',
     ],
 ]

%s:%d

3) TestFixture\StrictGlobalState\SecretsTest::testModifiesOtherSuperGlobalVariable
This test modified global state but was not expected to do so
--- Super-global variables before the test
+++ Super-global variables after the test
@@ @@
 Array &0 [
     '_GET' => Array &1 [
-        'changed' => 'before',
+        'changed' => 'after',
     ],
 ]

%s:%d

OK, but there were issues!
Tests: 3, Assertions: 3, PHPUnit Deprecations: 2, Risky: 3.
