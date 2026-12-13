--TEST--
The right events are emitted in the right order for tests that depend on a test that returns a value that cannot be cloned
--FILE--
<?php declare(strict_types=1);
$_SERVER['argv'][] = '--do-not-record-test-run-history';
$_SERVER['argv'][] = '--no-configuration';
$_SERVER['argv'][] = '--debug';
$_SERVER['argv'][] = __DIR__ . '/_files/DependencyInputCannotBeClonedTest.php';

require __DIR__ . '/../../bootstrap.php';

(new PHPUnit\TextUI\Application)->run($_SERVER['argv']);
--EXPECTF--
PHPUnit Started (PHPUnit %s using %s)
Test Runner Configured
Event Facade Sealed
Test Suite Loaded (8 tests)
Test Runner Started
Test Suite Sorted
Test Runner Execution Started (8 tests)
Test Suite Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest, 8 tests)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testOne)
Test Prepared (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testOne)
Test Passed (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testOne)
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testOne)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testTwo)
Test Errored (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testTwo)
This test depends on "PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testOne" but the value returned by that test could not be cloned: Object of class PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned is not cloneable
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testTwo)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testThree)
Test Prepared (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testThree)
Test Passed (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testThree)
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testThree)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFour)
Test Errored (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFour)
This test depends on "PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testThree" but the value returned by that test could not be cloned: Object of class PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned is not cloneable
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFour)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive)
Test Prepared (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive)
Test Passed (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive)
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSix)
Test Errored (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSix)
This test depends on "PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive" but the value returned by that test could not be cloned: message from __clone()
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSix)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSeven)
Test Errored (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSeven)
This test depends on "PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testFive" but the value returned by that test could not be cloned: message from __clone()
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testSeven)
Test Preparation Started (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testEight)
Test Prepared (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testEight)
Test Passed (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testEight)
Test Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest::testEight)
Test Suite Finished (PHPUnit\TestFixture\Event\DependencyInputCannotBeClonedTest, 8 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)
