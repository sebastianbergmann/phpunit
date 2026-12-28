<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Parallel;

use const FILE_APPEND;
use const PHP_OS_FAMILY;
use function assert;
use function bin2hex;
use function clearstatcache;
use function dirname;
use function file_put_contents;
use function fileperms;
use function filesize;
use function is_file;
use function is_string;
use function pack;
use function random_bytes;
use function sprintf;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function unlink;
use function unserialize;
use function usleep;
use function var_export;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Event;
use PHPUnit\Event\EventCollection;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\AfterLastTestMethodCalled;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Large;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ChildProcessResultProcessor;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TestFixture\ParallelWorker\WorkerFirstTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerHaltedTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerOutputTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerPassesAndThenDiesTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerSecondTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerStreamingTest;
use PHPUnit\TestRunner\TestResult\PassedTests;
use PHPUnit\Util\PHP\Job;
use PHPUnit\Util\PHP\JobRunner;
use PHPUnit\Util\PHP\RunningJob;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(PersistentWorker::class)]
#[UsesClass(TestClassWorkUnit::class)]
#[UsesClass(CompletedWorkUnit::class)]
#[UsesClass(JobRunner::class)]
#[UsesClass(Job::class)]
#[Large]
final class PersistentWorkerTest extends TestCase
{
    /**
     * The events streamed by the worker while the most recently run unit was
     * still running, one collection per frame, in arrival order.
     *
     * @var list<EventCollection>
     */
    private array $streamedEvents = [];

    public function testReusesOneProcessAcrossSequentiallyDispatchedUnits(): void
    {
        $worker = $this->worker();

        $worker->start();

        $first = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        // The second unit only passes if it ran in the same process as the
        // first one, which is what reusing a single worker provides.
        $second = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerSecondTest::class, [new WorkerSecondTest('testSeesTheStateLeftBehindByTheFirstTest')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($first);
        $this->assertFalse($this->failedOrErrored($first));

        $this->assertDidNotCrash($second);
        $this->assertFalse($this->failedOrErrored($second));
    }

    public function testCommunicatesThroughFilesInADirectoryThatOnlyTheCurrentUserCanAccess(): void
    {
        $worker = $this->worker();

        $worker->start();

        $directory = $this->privateString($worker, 'directory');

        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame(0o700, fileperms($directory) & 0o777);
        }

        $this->assertSame($directory, dirname($this->privateString($worker, 'commandFile')));
        $this->assertSame($directory, dirname($this->privateString($worker, 'lockFile')));

        $worker->dispatch(
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $firstResultFile = $this->privateString($worker, 'currentResultFile');

        $this->assertSame($directory, dirname($firstResultFile));
        $this->assertDidNotCrash($this->runToCompletion($worker, null));
        $this->assertFileDoesNotExist($firstResultFile);

        $worker->dispatch(
            new TestClassWorkUnit(1, WorkerSecondTest::class, [new WorkerSecondTest('testSeesTheStateLeftBehindByTheFirstTest')]),
        );

        $secondResultFile = $this->privateString($worker, 'currentResultFile');

        $this->assertSame($directory, dirname($secondResultFile));
        $this->assertNotSame($firstResultFile, $secondResultFile);
        $this->assertDidNotCrash($this->runToCompletion($worker, null));

        $worker->stop();

        $this->assertDirectoryDoesNotExist($directory);
    }

    public function testDeletesTheDirectoryOfAWorkerThatIsKilledWhileItRunsAUnit(): void
    {
        $worker = $this->worker();

        $worker->start();

        $directory = $this->privateString($worker, 'directory');

        $worker->dispatch(
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->kill();

        $this->assertDirectoryDoesNotExist($directory);
    }

    public function testSendsOnlyTheEventsThatAreRequired(): void
    {
        $worker = $this->worker([Finished::class]);

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertCount(1, $this->allEventsOf($completed));
        $this->assertContainsOnlyInstancesOf(Finished::class, $this->allEventsOf($completed));
    }

    public function testShipsOnlyTheUnitsOwnPassesInItsResultEnvelope(): void
    {
        $worker = $this->worker();

        $worker->start();

        $first = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $second = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerSecondTest::class, [new WorkerSecondTest('testSeesTheStateLeftBehindByTheFirstTest')]),
        );

        $worker->stop();

        $this->assertTrue($this->passedTestsOf($first)->hasTestMethodPassed(WorkerFirstTest::class . '::testStartsTheProcessLocalCounter'));
        $this->assertTrue($this->passedTestsOf($second)->hasTestMethodPassed(WorkerSecondTest::class . '::testSeesTheStateLeftBehindByTheFirstTest'));

        // The envelope of the second unit must not carry the passes of the
        // first one: the parent imports a unit's passes at the moment its
        // suite-order turn comes, and a worker may run units out of suite
        // order, so a pass imported ahead of its turn would let a test that
        // depends on it run where a sequential run would have skipped it.
        $this->assertFalse($this->passedTestsOf($second)->hasTestMethodPassed(WorkerFirstTest::class . '::testStartsTheProcessLocalCounter'));
    }

    public function testTransportsADataSetNameThatIsNotValidUtf8ToTheWorker(): void
    {
        $test = new WorkerFirstTest('testStartsTheProcessLocalCounter');

        // A data provider may key its data sets with any string, including
        // one that is not valid UTF-8; such a name must not break the
        // JSON-encoded worker command.
        $test->setData("\xC0binary", []);

        $worker = $this->worker();

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerFirstTest::class, [$test]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertFalse($this->failedOrErrored($completed));
    }

    #[RequiresOperatingSystem('Linux')]
    public function testRunsAUnitWhoseTestClassFileHasAPathThatIsNotValidUtf8(): void
    {
        // A file path that is not valid UTF-8 is legal on Linux. The command
        // that dispatches a unit to a worker is serialized, so such a path
        // travels to the worker like any other.
        $suffix    = bin2hex(random_bytes(4));
        $className = 'BinaryPathTest_' . $suffix;
        $file      = sys_get_temp_dir() . "/phpunit_\xC0_" . $suffix . '.php';

        file_put_contents(
            $file,
            '<?php class ' . $className . ' extends PHPUnit\Framework\TestCase { public function testThatPasses(): void { $this->assertTrue(true); } }',
        );

        require $file;

        $worker = $this->worker();

        $worker->start();

        try {
            $completed = $this->runToCompletion(
                $worker,
                new TestClassWorkUnit(0, $className, [new $className('testThatPasses')]),
            );
        } finally {
            $worker->stop();

            @unlink($file);
        }

        $this->assertDidNotCrash($completed);
        $this->assertFalse($this->failedOrErrored($completed));
    }

    public function testReportsAFailingTestThroughTheResultEnvelopeRatherThanAsACrash(): void
    {
        $worker = $this->worker();

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatFails')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertTrue($this->failedOrErrored($completed));
    }

    public function testRecognizesCompletionEvenWhenATestLeavesStrayOutputOnTheControlChannel(): void
    {
        $worker = $this->worker();

        $worker->start();

        // The test writes stray bytes to file descriptor 1 without a trailing
        // newline; the worker must still report the unit as finished and ship a
        // result envelope that is not corrupted by that output.
        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatWritesStrayOutputWithoutANewlineToTheControlChannel')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertFalse($this->failedOrErrored($completed));
    }

    public function testReportsACrashWhenTheWorkerDiesWhileRunningAUnit(): void
    {
        $worker = $this->worker();

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatKillsTheWorkerProcess')]),
        );

        $worker->stop();

        $this->assertTrue($completed->crashed());
    }

    public function testReportsTheExitCodeOfTheWorkerThatDiedWhileRunningAUnit(): void
    {
        $worker = $this->worker();

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatKillsTheWorkerProcess')]),
        );

        $worker->stop();

        // The test ends the worker process with exit(1); the worker process
        // ends with the exit code that the test runner uses for a process
        // that ended prematurely.
        $this->assertSame(2, $completed->exitCode());
        $this->assertNull($completed->signal());
    }

    public function testReportsWhatTheWorkerWroteWhileRunningTheUnitThatCrashed(): void
    {
        $worker = $this->worker();

        $worker->start();

        // What the worker wrote while it was running an earlier unit is not
        // reported along with the crash of a later one.
        $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatWritesStrayOutputWithoutANewlineToTheControlChannel')]),
        );

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerSecondTest::class, [new WorkerSecondTest('testThatKillsTheWorkerProcess')]),
        );

        $worker->stop();

        $this->assertSame(
            'Fatal error: Premature end of PHP process when running ' . WorkerSecondTest::class . '::testThatKillsTheWorkerProcess.',
            $completed->output(),
        );
    }

    public function testReportsTheEventsThatTheWorkerStreamedAfterTheStreamWasLastReadWhenItDied(): void
    {
        $worker = $this->worker();

        $worker->start();

        $worker->dispatch(
            new TestClassWorkUnit(
                0,
                WorkerPassesAndThenDiesTest::class,
                [
                    new WorkerPassesAndThenDiesTest('testThatPasses'),
                    new WorkerPassesAndThenDiesTest('testThatKillsTheWorkerProcess'),
                ],
            ),
        );

        $streamFile = $this->privateString($worker, 'currentResultFile') . '.stream';
        $job        = new ReflectionProperty(PersistentWorker::class, 'job')->getValue($worker);

        $this->assertInstanceOf(RunningJob::class, $job);

        for ($i = 0; $i < 500 && $job->isRunning(); $i++) {
            usleep(10000);
        }

        $this->assertFalse($job->isRunning());

        clearstatcache(true, $streamFile);

        $streamSize = filesize($streamFile);

        $this->assertIsInt($streamSize);
        $this->assertGreaterThan(0, $streamSize);

        // The worker streamed the events of the first test and then died. To
        // the poll, the stream looks as it would if the events had been
        // written after it was last read, just before the worker died: it is
        // not read again for having grown.
        new ReflectionProperty(PersistentWorker::class, 'currentStreamSeenBytes')->setValue($worker, $streamSize);

        $this->streamedEvents = [];

        $completed = $worker->poll(
            function (WorkUnit $unit, EventCollection $events): void
            {
                $this->streamedEvents[] = $events;
            },
        );

        $worker->stop();

        $this->assertNotNull($completed);
        $this->assertTrue($completed->crashed());
        $this->assertTrue($this->streamedEventsContainAFinishedTest());
    }

    public function testReportsAUnitAsCrashedWhenAFrameOfItsEventStreamFailsVerification(): void
    {
        $completed = $this->runWithTamperedEventStream(
            // A complete frame whose payload does not start with the nonce the
            // worker was given.
            pack('J', 23) . 'nonce-that-cannot-match',
        );

        $this->assertTrue($completed->crashed());
        $this->assertStringContainsString('tampered with', (string) $completed->message());
    }

    public function testReportsAUnitAsCrashedWhenItsEventStreamEndsInBytesThatDoNotFormACompleteFrame(): void
    {
        $completed = $this->runWithTamperedEventStream(
            // Trailing bytes that are too short to be a frame, appended after
            // the worker signalled that it will not write any further frames.
            'xxxx',
        );

        $this->assertTrue($completed->crashed());
        $this->assertStringContainsString('tampered with', (string) $completed->message());
    }

    public function testStreamsTheEventsOfAFinishedTestWhileTheUnitIsStillRunning(): void
    {
        $worker = $this->worker();

        $worker->start();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);

        // The events of the finished test arrived through the stream, not
        // through the result envelope: the envelope carries only the events
        // that were emitted after the last test finished.
        $this->assertTrue($this->streamedEventsContainAFinishedTest());
        $this->assertFalse($this->eventsContainAFinishedTest($this->eventsOf($completed)->asArray()));
    }

    public function testHandsOverWhatTheWorkerWroteWithTheEventsOfTheTestsThatFinishedAfterItAndWithTheResultOfTheUnit(): void
    {
        $worker = $this->worker();

        $worker->start();

        $worker->dispatch(
            new TestClassWorkUnit(
                0,
                WorkerOutputTest::class,
                [
                    new WorkerOutputTest('testOne'),
                    new WorkerOutputTest('testTwo'),
                ],
            ),
        );

        $output      = [];
        $errorOutput = [];

        while (true) {
            $completed = $worker->poll(
                static function (WorkUnit $unit, EventCollection $events, string $outputBeforeEvents, string $errorOutputBeforeEvents) use (&$output, &$errorOutput): void
                {
                    $output[]      = $outputBeforeEvents;
                    $errorOutput[] = $errorOutputBeforeEvents;
                },
            );

            if ($completed !== null) {
                break;
            }

            usleep(1000);
        }

        $worker->stop();

        $this->assertDidNotCrash($completed);

        // What was written before a test finished is handed over with the
        // events of that test, and what was written after the last test had
        // finished is handed over with the result of the unit. What was
        // written to the standard error is kept apart from what was written
        // to the standard output.
        $this->assertSame(["before the first test\n", ''], $output);
        $this->assertSame(["first test\n", "second test\n"], $errorOutput);
        $this->assertSame("after the last test\n", $completed->output());
        $this->assertSame("written to the standard error after the last test\n", $completed->errorOutput());
    }

    public function testDoesNotHandOverWhatTheWorkerWroteWhileItRanAnEarlierUnit(): void
    {
        $worker = $this->worker();

        $worker->start();

        $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerOutputTest::class, [new WorkerOutputTest('testOne')]),
        );

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->stop();

        $this->assertSame('', $completed->output());
        $this->assertSame('', $completed->errorOutput());
    }

    public function testDoesNotReportTheEventsOfAFinishedTestAgainWhenNothingWasStreamedSinceTheLastPoll(): void
    {
        $worker = $this->worker();

        $worker->start();

        // The first test of the unit finishes right away and its events are
        // streamed; the second one keeps the unit running while the parent
        // polls again.
        $worker->dispatch(
            new TestClassWorkUnit(
                0,
                WorkerStreamingTest::class,
                [
                    new WorkerStreamingTest('testThatFinishesRightAway'),
                    new WorkerStreamingTest('testThatSleeps'),
                ],
            ),
        );

        $collect = function (WorkUnit $unit, EventCollection $events): void
        {
            $this->streamedEvents[] = $events;
        };

        $this->streamedEvents = [];

        while ($this->streamedEvents === []) {
            $this->assertNull($worker->poll($collect));

            usleep(1000);
        }

        $streamedSoFar = $this->streamedEvents;

        // The unit is still running and has not streamed anything since the
        // previous poll, so this poll must report no events at all rather than
        // the ones it has already reported.
        $this->assertNull($worker->poll($collect));
        $this->assertSame($streamedSoFar, $this->streamedEvents);

        $worker->kill();
        $worker->stop();
    }

    public function testDoesNotDispatchAUnitWhoseTestsCannotBeDescribed(): void
    {
        $test = new WorkerFirstTest('testStartsTheProcessLocalCounter');

        // A test case whose dependency input cannot be serialized cannot be
        // described for transport, so the unit never reaches the worker.
        $test->setDependencyInput(
            [
                'WorkerFirstTest::testThatIsDependedUpon' => static function (): void
                {
                },
            ],
        );

        $worker = $this->worker();

        $worker->start();

        $thrown = null;

        try {
            $worker->dispatch(new TestClassWorkUnit(0, WorkerFirstTest::class, [$test]));
        } catch (WorkerException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertStringContainsString('cannot be run in parallel', $thrown->getMessage());

        // The worker is still idle and usable: the unit that could not be
        // described must not leave it busy waiting for a result that will
        // never arrive.
        $this->assertFalse($worker->isBusy());

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
    }

    public function testKillingAWorkerThatIsNotRunningAUnitTerminatesItAllTheSame(): void
    {
        $worker = $this->worker();

        $worker->start();

        $this->assertTrue($worker->isAlive());

        // The pool kills the workers that are busy when a run is abandoned,
        // but a worker that never received a unit has no unit files to clean
        // up and must be killed just the same.
        $worker->kill();

        $this->assertFalse($worker->isAlive());
        $this->assertFalse($worker->isBusy());

        $worker->stop();
    }

    public function testRunsUnitsAgainOnceItHasBeenRestartedAfterItsWorkerProcessDied(): void
    {
        $worker = $this->worker();

        $worker->start();

        $crashed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(0, WorkerSecondTest::class, [new WorkerSecondTest('testThatKillsTheWorkerProcess')]),
        );

        $this->assertTrue($crashed->crashed());

        $worker->restart();

        $completed = $this->runToCompletion(
            $worker,
            new TestClassWorkUnit(1, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertFalse($this->failedOrErrored($completed));
    }

    public function testAbortTerminatesTheWorkerProcessAfterHandingOverTheEventsItStreamed(): void
    {
        $worker = $this->worker();

        $worker->start();

        $unit = new TestClassWorkUnit(
            0,
            WorkerStreamingTest::class,
            [
                new WorkerStreamingTest('testThatFinishesRightAway'),
                new WorkerStreamingTest('testThatSleeps'),
            ],
        );

        $worker->dispatch($unit);

        // The first test finishes right away and its events are streamed while
        // the second test sleeps.
        $streamFile = $this->privateString($worker, 'currentResultFile') . '.stream';

        for ($i = 0; $i < 500 && !(is_file($streamFile) && filesize($streamFile) > 0); $i++) {
            usleep(10000);
        }

        $this->streamedEvents = [];

        $aborted = $worker->abort(
            function (WorkUnit $unit, EventCollection $events): void
            {
                $this->streamedEvents[] = $events;
            },
        );

        $this->assertSame($unit, $aborted);
        $this->assertTrue($this->streamedEventsContainAFinishedTest());
        $this->assertFalse($worker->isAlive());
        $this->assertFalse($worker->isBusy());

        $worker->stop();
    }

    public function testAWorkerThatIsAskedToHaltItsUnitLetsTheRunningTestFinishStartsNoFurtherTestAndRunsTheMethodsAfterTheLastTest(): void
    {
        $worker = $this->worker();

        $worker->start();

        $worker->dispatch(
            new TestClassWorkUnit(
                0,
                WorkerHaltedTest::class,
                [
                    new WorkerHaltedTest('testThatFinishesRightAway'),
                    new WorkerHaltedTest('testThatIsRunningWhenTheHaltIsRequested'),
                    new WorkerHaltedTest('testThatIsNotStartedOnceTheUnitHalts'),
                ],
            ),
        );

        $haltFile = $this->privateString($worker, 'currentResultFile') . '.halt';

        $this->streamedEvents = [];

        // The events of the first test are streamed once it has finished,
        // while the second test is running.
        while ($this->streamedEvents === []) {
            $this->assertNull(
                $worker->poll(
                    function (WorkUnit $unit, EventCollection $events): void
                    {
                        $this->streamedEvents[] = $events;
                    },
                ),
            );

            usleep(1000);
        }

        $worker->requestHalt();

        $completed = $this->runToCompletion($worker, null);

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertSame(['testThatIsRunningWhenTheHaltIsRequested'], $this->namesOfTheTestMethodsThatWereStarted($completed));
        $this->assertTrue($this->tearDownAfterClassWasCalled($completed));
        $this->assertFileDoesNotExist($haltFile);
    }

    public function testAWorkerThatIsAskedToHaltAUnitBeforeItHasStartedItRunsNoTestOfIt(): void
    {
        $worker = $this->worker();

        $worker->start();

        // The worker process is still booting when the unit is dispatched,
        // so the request to halt the unit is there before the worker process
        // gets to it.
        $worker->dispatch(
            new TestClassWorkUnit(0, WorkerHaltedTest::class, [new WorkerHaltedTest('testThatFinishesRightAway')]),
        );

        $worker->requestHalt();

        $completed = $this->runToCompletion($worker, null);

        $worker->stop();

        $this->assertDidNotCrash($completed);
        $this->assertSame([], $this->namesOfTheTestMethodsThatWereStarted($completed));
        $this->assertFalse($this->tearDownAfterClassWasCalled($completed));
    }

    public function testWorkerProcessExitsOnceThisProcessNoLongerHoldsTheLockOnItsLockFile(): void
    {
        $worker = $this->worker();

        $worker->start();

        $job = new ReflectionProperty(PersistentWorker::class, 'job')->getValue($worker);

        $this->assertInstanceOf(RunningJob::class, $job);

        // Releasing the lock is what the worker process sees when this process
        // is gone: an orphaned worker process must not wait for commands that
        // will never come.
        new ReflectionMethod(PersistentWorker::class, 'unlock')->invoke($worker);

        for ($i = 0; $i < 500 && $job->isRunning(); $i++) {
            usleep(10000);
        }

        $this->assertFalse($job->isRunning());

        $worker->kill();
    }

    /**
     * Run one unit to the point where the worker has finished it and signalled
     * completion, then append the given bytes to its event stream file before
     * the worker is polled. The stream is complete when the completion signal
     * is given, so whatever is appended afterwards cannot have been written by
     * the worker — the poll must recognize the interference.
     */
    private function runWithTamperedEventStream(string $appendedBytes): CompletedWorkUnit
    {
        $worker = $this->worker();

        $worker->start();

        $worker->dispatch(
            new TestClassWorkUnit(0, WorkerFirstTest::class, [new WorkerFirstTest('testStartsTheProcessLocalCounter')]),
        );

        $doneFile   = $this->privateString($worker, 'currentResultFile') . '.done';
        $streamFile = $this->privateString($worker, 'currentResultFile') . '.stream';

        while (!is_file($doneFile)) {
            usleep(1000);
        }

        file_put_contents($streamFile, $appendedBytes, FILE_APPEND);

        $completed = $this->runToCompletion($worker, null);

        // The worker whose event stream was interfered with must have been
        // terminated and reaped: were it still alive with its job set, the
        // pool's retry of the unit would trip over restart()'s precondition
        // that the worker has no job, or leak the process.
        $this->assertFalse($worker->isAlive());

        $worker->stop();

        return $completed;
    }

    private function privateString(PersistentWorker $worker, string $property): string
    {
        $value = new ReflectionProperty(PersistentWorker::class, $property)->getValue($worker);

        assert(is_string($value));

        return $value;
    }

    /**
     * Dispatch the given unit — the tamper tests dispatch theirs themselves
     * and pass null — and poll the worker until it reports completion.
     */
    private function runToCompletion(PersistentWorker $worker, ?TestClassWorkUnit $unit): CompletedWorkUnit
    {
        $this->streamedEvents = [];

        if ($unit !== null) {
            $worker->dispatch($unit);
        }

        while (true) {
            $completed = $worker->poll(
                function (WorkUnit $unit, EventCollection $events): void
                {
                    $this->streamedEvents[] = $events;
                },
            );

            if ($completed !== null) {
                return $completed;
            }

            usleep(1000);
        }
    }

    /**
     * A unit is reported as crashed when its worker process died and when
     * its event stream failed verification. What was recorded with the crash
     * tells the two apart when the assertion fails.
     */
    private function assertDidNotCrash(CompletedWorkUnit $completed): void
    {
        $this->assertFalse(
            $completed->crashed(),
            sprintf(
                'The unit was reported as crashed (message: %s, exit code: %s, signal: %s, output: %s)',
                var_export($completed->message(), true),
                var_export($completed->exitCode(), true),
                var_export($completed->signal(), true),
                var_export($completed->output(), true),
            ),
        );
    }

    private function failedOrErrored(CompletedWorkUnit $completed): bool
    {
        foreach ($this->allEventsOf($completed) as $event) {
            if ($event instanceof Failed || $event instanceof Errored) {
                return true;
            }
        }

        return false;
    }

    /**
     * All of the events the unit produced, in order: those streamed while it
     * was still running, followed by those carried by the result envelope.
     *
     * @return list<Event>
     */
    private function allEventsOf(CompletedWorkUnit $completed): array
    {
        $events = [];

        foreach ($this->streamedEvents as $collection) {
            foreach ($collection as $event) {
                $events[] = $event;
            }
        }

        foreach ($this->eventsOf($completed) as $event) {
            $events[] = $event;
        }

        return $events;
    }

    /**
     * @return list<non-empty-string>
     */
    private function namesOfTheTestMethodsThatWereStarted(CompletedWorkUnit $completed): array
    {
        $names = [];

        foreach ($this->allEventsOf($completed) as $event) {
            if (!$event instanceof PreparationStarted) {
                continue;
            }

            $test = $event->test();

            $this->assertInstanceOf(TestMethod::class, $test);

            $names[] = $test->methodName();
        }

        return $names;
    }

    private function tearDownAfterClassWasCalled(CompletedWorkUnit $completed): bool
    {
        foreach ($this->allEventsOf($completed) as $event) {
            if ($event instanceof AfterLastTestMethodCalled && $event->calledMethod()->methodName() === 'tearDownAfterClass') {
                return true;
            }
        }

        return false;
    }

    private function streamedEventsContainAFinishedTest(): bool
    {
        foreach ($this->streamedEvents as $collection) {
            if ($this->eventsContainAFinishedTest($collection->asArray())) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Event> $events
     */
    private function eventsContainAFinishedTest(array $events): bool
    {
        foreach ($events as $event) {
            if ($event instanceof Finished) {
                return true;
            }
        }

        return false;
    }

    private function passedTestsOf(CompletedWorkUnit $completed): PassedTests
    {
        $nonce      = (string) $completed->nonce();
        $serialized = substr($completed->serializedResult(), strlen($nonce));
        $envelope   = unserialize($serialized);

        $this->assertIsObject($envelope);
        $this->assertInstanceOf(PassedTests::class, $envelope->passedTests);

        return $envelope->passedTests;
    }

    private function eventsOf(CompletedWorkUnit $completed): EventCollection
    {
        $nonce      = (string) $completed->nonce();
        $serialized = substr($completed->serializedResult(), strlen($nonce));
        $envelope   = unserialize($serialized);

        $this->assertIsObject($envelope);
        $this->assertInstanceOf(EventCollection::class, $envelope->events);

        return $envelope->events;
    }

    /**
     * @param ?list<class-string> $requiredEvents
     */
    private function worker(?array $requiredEvents = null): PersistentWorker
    {
        $processor = new ChildProcessResultProcessor(
            new Facade,
            $this->createStub(Emitter::class),
            new PassedTests,
            new CodeCoverage($this->createStub(Emitter::class)),
        );

        return new PersistentWorker(new JobRunner($processor, $this->createStub(Emitter::class)), requiredEvents: $requiredEvents);
    }
}
