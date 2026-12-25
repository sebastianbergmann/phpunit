--TEST--
Global state is restored after a test when the copies made before and after the test cannot be serialized
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--static-backup';
$_SERVER['argv'][] = '--strict-global-state';
$_SERVER['argv'][] = __DIR__ . '/../_files/strict-global-state/tests/ObjectWhoseCopyCannotBeSerializedTest.php';

require_once __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime: %s

R.                                                                  2 / 2 (100%)

Time: %s, Memory: %s

There was 1 risky test:

1) TestFixture\StrictGlobalState\ObjectWhoseCopyCannotBeSerializedTest::testModifiesStaticProperty
This test modified global state but was not expected to do so
--- Static properties before the test
+++ Static properties after the test
@@ @@%A
-        'value' => 'original',
+        'value' => 'modified',
     ],
 ]

%s:%d

OK, but there were issues!
Tests: 2, Assertions: 2, PHPUnit Deprecations: 2, Risky: 1.
