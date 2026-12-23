<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestRunHistory;

use const DIRECTORY_SEPARATOR;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use Exception;
use PHPUnit\Event\AbstractEventTestCase;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\Counterexample;
use PHPUnit\Event\Code\OtherFalsification;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Telemetry\CpuTime;
use PHPUnit\Event\Telemetry\Duration;
use PHPUnit\Event\Telemetry\GarbageCollectorStatus;
use PHPUnit\Event\Telemetry\HRTime;
use PHPUnit\Event\Telemetry\Info;
use PHPUnit\Event\Telemetry\MemoryUsage;
use PHPUnit\Event\Telemetry\Snapshot;
use PHPUnit\Event\Test\AfterLastTestMethodCalled;
use PHPUnit\Event\Test\AfterLastTestMethodFinished;
use PHPUnit\Event\Test\BeforeFirstTestMethodCalled;
use PHPUnit\Event\Test\BeforeFirstTestMethodFinished;
use PHPUnit\Event\Test\ConsideredRisky;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PropertyFalsified;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\FileCannotBeWrittenException;

#[CoversClass(TestRunHistoryHandler::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/test-run-history')]
final class TestRunHistoryHandlerTest extends AbstractEventTestCase
{
    public function testMarkedIncompleteRecordsIncompleteStatus(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test  = $this->testValueObject();
        $event = new MarkedIncomplete(
            $this->telemetryInfo(),
            $test,
            ThrowableBuilder::from(new Exception('not yet implemented')),
        );

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();
        $handler->testMarkedIncomplete($event);

        $id = TestRunHistoryId::fromTest($test);

        $this->assertTrue($cache->status($id)->isIncomplete());
    }

    public function testConsideredRiskyRecordsRiskyStatus(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test  = $this->testValueObject();
        $event = new ConsideredRisky(
            $this->telemetryInfo(),
            $test,
            'This test did not perform any assertions',
        );

        $handler->testConsideredRisky($event);

        $id = TestRunHistoryId::fromTest($test);

        $this->assertTrue($cache->status($id)->isRisky());
    }

    public function testSkippedRecordsSkippedStatusAndTime(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();

        $event = new Skipped(
            $this->telemetryInfo(),
            $test,
            'skipped for now',
        );

        $handler->testSkipped($event);

        $id = TestRunHistoryId::fromTest($test);

        $this->assertTrue($cache->status($id)->isSkipped());
    }

    public function testPassedRemovesStatusFromPreviousRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setStatus($id, TestStatus::failure('failed in previous run'));

        $handler->testPassed(new Passed($this->telemetryInfo(), $test));

        $this->assertTrue($cache->status($id)->isUnknown());
    }

    public function testPropertyFalsifiedRemembersTheChoiceSequenceOfTheMinimalCounterexample(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testPropertyFalsified(
            new PropertyFalsified($this->telemetryInfo(), $test, 1234, 2, 3, 1, false, false, new Counterexample([0, 11], ['a' => '0', 'b' => '11'], null, [], []), [], 0, 0),
        );

        $this->assertSame([[0, 11]], $cache->counterexamples(TestRunHistoryId::fromTest($test)));
    }

    public function testPropertyFalsifiedRemembersTheChoiceSequencesOfTheCounterexamplesOfTheOtherWaysInWhichThePropertyWasFalsifiedAfterTheOneOfTheMinimalCounterexample(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testPropertyFalsified(
            new PropertyFalsified(
                $this->telemetryInfo(),
                $test,
                1234,
                2,
                3,
                1,
                false,
                false,
                new Counterexample([0, 11], ['a' => '0', 'b' => '11'], null, [], []),
                [new OtherFalsification('RuntimeException at FooTest.php:12', new Counterexample([3, 4], ['a' => '3', 'b' => '4'], null, [], [])), new OtherFalsification('LogicException at FooTest.php:15', new Counterexample([5], ['a' => '5', 'b' => '0'], null, [], []))],
                0,
                0,
            ),
        );

        $this->assertSame([[0, 11], [3, 4], [5]], $cache->counterexamples(TestRunHistoryId::fromTest($test)));
    }

    public function testPropertyFalsifiedByAnExplicitExampleKeepsTheCounterexampleThatWasRememberedForTheProperty(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setCounterexamples($id, [[0, 11]]);

        $handler->testPropertyFalsified(
            new PropertyFalsified($this->telemetryInfo(), $test, 1234, 0, 0, 0, false, false, new Counterexample([], ['a' => '1', 'b' => '2'], 'one and two', [], []), [], 0, 0),
        );

        $this->assertSame([[0, 11]], $cache->counterexamples($id));
    }

    public function testPassedForgetsTheCounterexampleThatWasRememberedForAProperty(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setCounterexamples($id, [[0, 11]]);

        $handler->testPassed(new Passed($this->telemetryInfo(), $test));

        $this->assertSame([], $cache->counterexamples($id));
    }

    public function testPassedDoesNotForgetCounterexamplesForATestForWhichNoneWereRemembered(): void
    {
        $testRunHistory = $this->createMock(TestRunHistory::class);

        $testRunHistory->method('counterexamples')->willReturn([]);
        $testRunHistory->expects($this->never())->method('removeCounterexamples');

        $handler = new TestRunHistoryHandler($testRunHistory, new Facade, $this->createStub(Emitter::class), false);

        $handler->testPassed(new Passed($this->telemetryInfo(), $this->testValueObject()));
    }

    public function testPassedDoesNotRemoveStatusRecordedInCurrentRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $test,
                ThrowableBuilder::from(new Exception('failed repetition')),
                null,
            ),
        );

        $handler->testPassed(new Passed($this->telemetryInfo(), $test));

        $this->assertTrue($cache->status(TestRunHistoryId::fromTest($test))->isFailure());
    }

    public function testStatusFromCurrentRunReplacesStatusFromPreviousRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setStatus($id, TestStatus::failure('failed in previous run'));

        $handler->testConsideredRisky(
            new ConsideredRisky(
                $this->telemetryInfo(),
                $test,
                'This test did not perform any assertions',
            ),
        );

        $this->assertTrue($cache->status($id)->isRisky());
    }

    public function testLessImportantStatusDoesNotReplaceStatusRecordedInCurrentRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $test,
                ThrowableBuilder::from(new Exception('assertion failed')),
                null,
            ),
        );

        $handler->testConsideredRisky(
            new ConsideredRisky(
                $this->telemetryInfo(),
                $test,
                'This test printed unexpected output',
            ),
        );

        $this->assertTrue($cache->status(TestRunHistoryId::fromTest($test))->isFailure());
    }

    public function testMoreImportantStatusReplacesStatusRecordedInCurrentRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testConsideredRisky(
            new ConsideredRisky(
                $this->telemetryInfo(),
                $test,
                'This test did not perform any assertions',
            ),
        );

        $handler->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $test,
                ThrowableBuilder::from(new Exception('assertion failed')),
                null,
            ),
        );

        $this->assertTrue($cache->status(TestRunHistoryId::fromTest($test))->isFailure());
    }

    public function testPersistsWithPruningWhenPruningIsEnabled(): void
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-prune-' . uniqid() . '.cache';

        $staleId = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testGone');

        $seed = new DefaultTestRunHistory($file);
        $seed->setStatus($staleId, TestStatus::failure('failed before it was deleted'));
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();

        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), true);

        $test = $this->testValueObject();

        $handler->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $test,
                ThrowableBuilder::from(new Exception('assertion failed')),
                null,
            ),
        );
        $handler->testRunnerExecutionFinished();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($staleId)->isUnknown());
        $this->assertTrue($loaded->status(TestRunHistoryId::fromTest($test))->isFailure());

        @unlink($file);
    }

    public function testDoesNotPruneWhenExecutionWasAborted(): void
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-prune-' . uniqid() . '.cache';

        $staleId = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testNotReached');

        $seed = new DefaultTestRunHistory($file);
        $seed->setStatus($staleId, TestStatus::failure('failed in previous run'));
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();

        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), true);

        $test = $this->testValueObject();

        $handler->testFailed(
            new Failed(
                $this->telemetryInfo(),
                $test,
                ThrowableBuilder::from(new Exception('assertion failed')),
                null,
            ),
        );
        $handler->testRunnerExecutionAborted();
        $handler->testRunnerExecutionFinished();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($staleId)->isFailure());
        $this->assertTrue($loaded->status(TestRunHistoryId::fromTest($test))->isFailure());

        @unlink($file);
    }

    public function testExecutionFinishedPersistsTestRunHistory(): void
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-persist-' . uniqid() . '.cache';

        @unlink($file);

        $cache   = new DefaultTestRunHistory($file);
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testConsideredRisky(
            new ConsideredRisky(
                $this->telemetryInfo(),
                $test,
                'This test did not perform any assertions',
            ),
        );

        $this->assertFileDoesNotExist($file);

        $handler->testRunnerExecutionFinished();

        $this->assertFileExists($file);

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status(TestRunHistoryId::fromTest($test))->isRisky());

        @unlink($file);
    }

    public function testSkippedWithoutPreparedDoesNotRecordDuration(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test  = $this->testValueObject();
        $event = new Skipped(
            $this->telemetryInfo(),
            $test,
            'skipped without prepare',
        );

        $handler->testSkipped($event);

        $id = TestRunHistoryId::fromTest($test);

        $this->assertTrue($cache->status($id)->isSkipped());
        $this->assertSame(0.0, $cache->time($id));
    }

    public function testTestRunHistoryThatCannotBeWrittenTriggersTestRunnerWarning(): void
    {
        $testRunHistory = $this->createStub(TestRunHistory::class);

        $testRunHistory
            ->method('persist')
            ->willThrowException(new FileCannotBeWrittenException('/path/to/test-run-history'));

        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('The test run history could not be recorded: File "/path/to/test-run-history" cannot be written')
            ->seal();

        $handler = new TestRunHistoryHandler($testRunHistory, new Facade, $emitter, false);

        $handler->testRunnerExecutionFinished();
    }

    public function testPrunedTestRunHistoryThatCannotBeWrittenTriggersTestRunnerWarning(): void
    {
        $testRunHistory = $this->createStub(TestRunHistory::class);

        $testRunHistory
            ->method('persistAndPrune')
            ->willThrowException(new DirectoryDoesNotExistException('/path/to'));

        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('The test run history could not be recorded: Directory "/path/to" does not exist and could not be created')
            ->seal();

        $handler = new TestRunHistoryHandler($testRunHistory, new Facade, $emitter, true);

        $handler->testRunnerExecutionFinished();
    }

    public function testSkippedDoesNotOverwriteTimeFromPreviousRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setTime($id, 5.0);

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();
        $handler->testSkipped(new Skipped($this->telemetryInfo(), $test, 'not applicable'));
        $handler->testFinished(new Finished($this->telemetryInfo(), $test, 0));

        $this->assertSame(5.0, $cache->time($id));
    }

    public function testFinishedRecordsTimeWhenTestWasNotSkipped(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setTime($id, 5.0);

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();
        $handler->testFinished(new Finished($this->telemetryInfo(), $test, 1));

        $this->assertLessThan(5.0, $cache->time($id));
    }

    public function testFinishedRecordsTimeForTestRunAfterSkippedTest(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();
        $handler->testSkipped(new Skipped($this->telemetryInfo(), $test, 'not applicable'));
        $handler->testFinished(new Finished($this->telemetryInfo(), $test, 0));

        $cache->setTime($id, 5.0);

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testPrepared();
        $handler->testFinished(new Finished($this->telemetryInfo(), $test, 1));

        $this->assertLessThan(5.0, $cache->time($id));
    }

    public function testFinishedWithoutPreparedDoesNotOverwriteTimeFromPreviousRun(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();
        $id   = TestRunHistoryId::fromTest($test);

        $cache->setTime($id, 5.0);

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfo(), $test));
        $handler->testErrored(new Errored($this->telemetryInfo(), $test, ThrowableBuilder::from(new Exception('message'))));
        $handler->testFinished(new Finished($this->telemetryInfo(), $test, 1));

        $this->assertSame(5.0, $cache->time($id));
    }

    public function testTimeOfTestIncludesPreparationOfTest(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $test = $this->testValueObject();

        $handler->testPreparationStarted(new PreparationStarted($this->telemetryInfoAt(10), $test));
        $handler->testPrepared();
        $handler->testFinished(new Finished($this->telemetryInfoAt(13), $test, 1));

        $this->assertSame(3.0, $cache->time(TestRunHistoryId::fromTest($test)));
    }

    public function testRecordsTimeSpentInMethodsBeforeFirstTestAndAfterLastTestForTestClass(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $first  = new ClassMethod(self::class, 'first');
        $second = new ClassMethod(self::class, 'second');

        $handler->beforeFirstTestMethodCalled(new BeforeFirstTestMethodCalled($this->telemetryInfoAt(10), self::class, $first));
        $handler->beforeFirstTestMethodCalled(new BeforeFirstTestMethodCalled($this->telemetryInfoAt(11), self::class, $second));
        $handler->beforeFirstTestMethodFinished(new BeforeFirstTestMethodFinished($this->telemetryInfoAt(13), self::class, $first, $second));

        $this->assertSame(3.0, $cache->time(TestRunHistoryId::fromTestClass(self::class)));

        $handler->afterLastTestMethodCalled(new AfterLastTestMethodCalled($this->telemetryInfoAt(20), self::class, $first));
        $handler->afterLastTestMethodFinished(new AfterLastTestMethodFinished($this->telemetryInfoAt(22), self::class, $first));

        $this->assertSame(5.0, $cache->time(TestRunHistoryId::fromTestClass(self::class)));
    }

    public function testDoesNotAddUpTimeSpentInMethodsBeforeFirstTestAndAfterLastTestOfTestClassThatIsRunMoreThanOnce(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $method = new ClassMethod(self::class, 'method');

        $handler->afterLastTestMethodCalled(new AfterLastTestMethodCalled($this->telemetryInfoAt(10), self::class, $method));
        $handler->afterLastTestMethodFinished(new AfterLastTestMethodFinished($this->telemetryInfoAt(13), self::class, $method));
        $handler->afterLastTestMethodCalled(new AfterLastTestMethodCalled($this->telemetryInfoAt(20), self::class, $method));
        $handler->afterLastTestMethodFinished(new AfterLastTestMethodFinished($this->telemetryInfoAt(22), self::class, $method));

        $this->assertSame(2.0, $cache->time(TestRunHistoryId::fromTestClass(self::class)));
    }

    public function testDoesNotAddUpTimeSpentInMethodsBeforeFirstTestOfTestClassWithoutMethodsAfterLastTestThatIsRunMoreThanOnce(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $method = new ClassMethod(self::class, 'method');

        $handler->beforeFirstTestMethodCalled(new BeforeFirstTestMethodCalled($this->telemetryInfoAt(10), self::class, $method));
        $handler->beforeFirstTestMethodFinished(new BeforeFirstTestMethodFinished($this->telemetryInfoAt(13), self::class, $method));
        $handler->beforeFirstTestMethodCalled(new BeforeFirstTestMethodCalled($this->telemetryInfoAt(20), self::class, $method));
        $handler->beforeFirstTestMethodFinished(new BeforeFirstTestMethodFinished($this->telemetryInfoAt(22), self::class, $method));

        $this->assertSame(2.0, $cache->time(TestRunHistoryId::fromTestClass(self::class)));
    }

    public function testDoesNotAttributeTimeSpentInMethodsBeforeFirstTestToAnotherTestClass(): void
    {
        $cache   = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-handler-test.cache');
        $handler = new TestRunHistoryHandler($cache, new Facade, $this->createStub(Emitter::class), false);

        $method        = new ClassMethod(self::class, 'method');
        $anotherMethod = new ClassMethod(SubscriberTest::class, 'method');

        $handler->beforeFirstTestMethodCalled(new BeforeFirstTestMethodCalled($this->telemetryInfoAt(10), self::class, $method));
        $handler->beforeFirstTestMethodFinished(new BeforeFirstTestMethodFinished($this->telemetryInfoAt(13), self::class, $method));
        $handler->afterLastTestMethodCalled(new AfterLastTestMethodCalled($this->telemetryInfoAt(20), SubscriberTest::class, $anotherMethod));
        $handler->afterLastTestMethodFinished(new AfterLastTestMethodFinished($this->telemetryInfoAt(22), SubscriberTest::class, $anotherMethod));

        $this->assertSame(3.0, $cache->time(TestRunHistoryId::fromTestClass(self::class)));
        $this->assertSame(2.0, $cache->time(TestRunHistoryId::fromTestClass(SubscriberTest::class)));
    }

    /**
     * @param non-negative-int $seconds
     */
    private function telemetryInfoAt(int $seconds): Info
    {
        $cpuTime = CpuTime::fromSecondsAndNanoseconds(0, 0);

        return new Info(
            new Snapshot(
                HRTime::fromSecondsAndNanoseconds($seconds, 0),
                MemoryUsage::fromBytes(1000),
                MemoryUsage::fromBytes(2000),
                new GarbageCollectorStatus(0, 0, 0, 0, 0.0, 0.0, 0.0, 0.0, false, false, false, 0),
                $cpuTime,
                $cpuTime,
                $cpuTime,
            ),
            Duration::fromSecondsAndNanoseconds(0, 0),
            MemoryUsage::fromBytes(0),
            Duration::fromSecondsAndNanoseconds(0, 0),
            MemoryUsage::fromBytes(0),
            $cpuTime,
            $cpuTime,
            $cpuTime,
            $cpuTime,
            $cpuTime,
            $cpuTime,
            0,
        );
    }
}
