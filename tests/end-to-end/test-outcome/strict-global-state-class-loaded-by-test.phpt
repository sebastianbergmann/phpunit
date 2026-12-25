--TEST--
A test is only considered risky for loading a class when it modifies a static property of the class
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--static-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = __DIR__ . '/../_files/strict-global-state/tests/ClassLoadedByTestTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

..R                                                                 3 / 3 (100%)

Time: %s, Memory: %s

There was 1 risky test:

1) TestFixture\StrictGlobalState\ClassLoadedByTestTest::testLoadsAndModifiesClass
This test modified global state but was not expected to do so
--- Static properties before the test
+++ Static properties after the test
@@ @@%A
+    'TestFixture\StrictGlobalState\ModifiedClass' => Array &%d [
+        'modified' => 'modified',
+        'withoutDefault' => 'initialized',
+    ],
 ]

%s:%d

OK, but there were issues!
Tests: 3, Assertions: 3, PHPUnit Deprecations: 2, Risky: 1.
