--TEST--
A test is only considered risky for an object in global state when it modifies the object
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--globals-backup';
$_SERVER['argv'][] = '--static-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = __DIR__ . '/../_files/strict-global-state/tests/ObjectTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

.RR                                                                 3 / 3 (100%)

Time: %s, Memory: %s

There were 2 risky tests:

1) TestFixture\StrictGlobalState\ObjectTest::testModifiesObjectInStaticProperty
This test modified global state but was not expected to do so
--- Static properties before the test
+++ Static properties after the test
@@ @@%A
     'TestFixture\StrictGlobalState\Registry' => Array &%d [
-        'instance' => TestFixture\StrictGlobalState\Registry Object #%d (
-            'value' => null,
-            'self' => TestFixture\StrictGlobalState\Registry Object #%d,
+        'instance' => TestFixture\StrictGlobalState\Registry Object #%d (
+            'value' => false,
+            'self' => TestFixture\StrictGlobalState\Registry Object #%d,
         ),
     ],
 ]

%s:%d

2) TestFixture\StrictGlobalState\ObjectTest::testModifiesObjectInGlobalVariable
This test modified global state but was not expected to do so
--- Global variables before the test
+++ Global variables after the test
@@ @@%A
-    'registry' => TestFixture\StrictGlobalState\Registry Object #%d (
-        'value' => null,
-        'self' => TestFixture\StrictGlobalState\Registry Object #%d,
+    'registry' => TestFixture\StrictGlobalState\Registry Object #%d (
+        'value' => false,
+        'self' => TestFixture\StrictGlobalState\Registry Object #%d,
     ),
 ]

%s:%d

OK, but there were issues!
Tests: 3, Assertions: 4, PHPUnit Deprecations: 3, Risky: 2.
