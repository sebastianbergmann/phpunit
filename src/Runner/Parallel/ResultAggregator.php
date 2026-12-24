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

use function array_key_last;
use function array_pop;
use function array_reverse;
use function assert;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;
use PHPUnit\Event\Code\Test as CodeTest;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\EventCollection;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\Finished as TestFinished;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Event\TestSuite\Finished as TestSuiteFinished;
use PHPUnit\Event\TestSuite\Skipped as TestSuiteSkipped;
use PHPUnit\Event\TestSuite\Started as TestSuiteStarted;
use PHPUnit\Event\TestSuite\TestSuite as TestSuiteValue;
use PHPUnit\Event\TestSuite\TestSuiteBuilder;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\DataProviderTestSuite;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ChildProcessResultEnvelope;
use PHPUnit\Framework\TestSuite as FrameworkTestSuite;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\TimeLimit\TimeLimitExceededException;
use PHPUnit\TestRunner\TestResult\PassedTests;
use PHPUnit\TextUI\Output\Printer;
use stdClass;

/**
 * Collects the results that the workers produce and replays them into the
 * parent process' event subsystem.
 *
 * Workers finish their units out of order, but every printer, logger, and
 * report assumes the suite-ordered arrival it sees in sequential mode. The
 * aggregator therefore buffers each finished unit and forwards it only once all
 * of the units that precede it in suite order have been forwarded; the result
 * is an event stream that is byte-for-byte identical to the sequential one,
 * which keeps CI diffs stable.
 *
 * A worker does not only report a unit when the whole unit has finished: while
 * the unit is still running, it streams the events of every test that finishes,
 * and those partial event streams reach the aggregator through
 * addStreamedEvents(). The events streamed by the unit that is next in suite
 * order are forwarded immediately — that unit is what the ordered output is
 * waiting for, so its progress can be shown live — while the events streamed by
 * any later unit are buffered and forwarded when their unit's turn comes. This
 * is what makes progress output appear per finished test instead of stalling
 * until an entire test class has finished, without giving up the ordering
 * guarantee.
 *
 * Forwarding a unit means replaying its collected event stream through the
 * parent dispatcher, importing the tests it recorded as passed, and merging its
 * code coverage. Because every user-facing output is a downstream subscriber of
 * these events, the parent's entire output, logging, and result subsystem works
 * unchanged.
 *
 * Some units do not run in a worker but in the main process (see
 * ParallelTestRunner): a unit that needs process isolation, or one that depends
 * on another class. Such a unit is registered with its suite index, and the
 * release sequence stops when the unit's index comes up: hasPendingUnit()
 * reports the stop, and the runner runs the unit through runPendingUnit().
 * Running it there — between the units that precede and follow it in suite order — lets its events reach the
 * dispatcher live and still in global suite order, so the ordering guarantee
 * holds for every output format, not just the ones that re-sort.
 *
 * The release sequence does not run such a unit itself because it is driven
 * by the callbacks through which the worker pool and the PHPT runner hand
 * over the units they have finished: a unit that is run from there runs
 * while the pool or the PHPT runner is in the middle of a polling round, and
 * neither can be advanced until the unit is done. Run by the runner, between
 * two polling rounds, the unit runs while both can be advanced.
 *
 * The tests of a test class that is attributed with #[RunTestsInParallel] are
 * divided into several units, the parts of the test class (see
 * TestClassDivider). Their indexes follow each other, so their results are
 * released one after the other, in the order in which a sequential run reports
 * the tests. The test suite of the test class, and those of its data provider
 * methods, are reported once, however, and not once for each of the parts that
 * have tests of them (see eventsOfPart()): a test suite that has tests in more
 * than one part stays open from one part to the next.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class ResultAggregator
{
    /**
     * The events that the aggregator itself needs to group the events of a
     * unit by test, to complete the event stream of a unit that did not
     * produce a trustworthy result, and to report the tests of a part of a
     * test class that were not run (see eventsOfPart()).
     */
    public const array REQUIRED_EVENTS = [
        BeforeFirstTestMethodErrored::class,
        BeforeFirstTestMethodFailed::class,
        TestFinished::class,
        TestSuiteFinished::class,
        TestSuiteSkipped::class,
        TestSuiteStarted::class,
    ];
    private readonly Facade $eventFacade;
    private readonly Emitter $emitter;
    private readonly PassedTests $passedTests;
    private readonly CodeCoverage $codeCoverage;

    /**
     * Whether the results collected so far call for the run to stop
     * (--stop-on-*). Once this reports true, nothing further is released:
     * the results that have not been forwarded yet are for tests that a
     * sequential run would not have run.
     *
     * @var callable(): bool
     */
    private $shouldStop;

    /**
     * @var array<non-negative-int, CompletedWorkUnit>
     */
    private array $buffer = [];

    /**
     * @var array<non-negative-int, callable():void>
     */
    private array $inProcessRunners = [];

    /**
     * The indexes of the registered in-process units that must run alone —
     * their test class is also attributed with #[DoNotRunInParallel]. The
     * runner runs such a unit only once nothing else is executing.
     *
     * @var array<non-negative-int, true>
     */
    private array $exclusiveUnits = [];

    /**
     * The events that the units which have already run in the main process —
     * the PHPT tests, run by the PHPT runner — collected, per suite index,
     * until their unit's turn in the release sequence comes.
     *
     * @var array<non-negative-int, EventCollection>
     */
    private array $collectedUnits = [];

    /**
     * The events streamed by units that are still running, held back per
     * suite index until their unit's turn in the release sequence comes. They
     * are kept in a file, not in memory: a slow unit holds back the events of
     * every unit that follows it in suite order.
     */
    private readonly EventSpool $streamedEvents;
    private readonly Printer $standardError;

    /**
     * The indexes of the units whose streamed events have been forwarded.
     * Such a unit can no longer be re-run from scratch: some of its results
     * were already reported, and running it again would report them twice.
     *
     * @var array<non-negative-int, true>
     */
    private array $forwardedStreamedEvents = [];

    /**
     * What the forwarded streamed frames of each in-flight unit have already
     * reported: the ids of the tests whose outcome was reported, and the
     * test-suite envelopes that were opened but not yet closed, outermost
     * first.
     *
     * When a unit produces no trustworthy result — its worker died, or its
     * result envelope failed verification — this is what tells the aggregator
     * which of the unit's tests still have to be reported as errored and
     * which envelopes still have to be closed, so that the event stream stays
     * complete and balanced.
     *
     * @var array<non-negative-int, array<non-empty-string, true>>
     */
    private array $forwardedReportedTests = [];

    /**
     * @var array<non-negative-int, list<TestSuiteValue>>
     */
    private array $forwardedOpenSuites = [];

    /**
     * The units that are a part of a test class whose tests are divided among
     * workers, until they have been forwarded.
     *
     * @var array<non-negative-int, TestClassPart>
     */
    private array $parts = [];

    /**
     * Whether the first part of the test class whose parts are being forwarded
     * reported the test class as a whole, because a method that is called
     * before its first test failed or skipped the test class. There is nothing
     * left to be reported for the other parts then.
     */
    private bool $testClassWasReportedAsAWhole = false;

    /**
     * The event that tells why none of the tests of a part other than the first
     * were run: a method that is called before the first test of the test class
     * failed, or skipped the test class, when it was called for that part.
     *
     * @var array<non-negative-int, BeforeFirstTestMethodErrored|BeforeFirstTestMethodFailed|TestSuiteSkipped>
     */
    private array $testsOfPartWereNotRunBecauseOf = [];

    /**
     * @var non-negative-int
     */
    private int $nextIndex = 0;

    /**
     * @param callable(): bool $shouldStop
     * @param Printer          $standardError prints what the workers wrote to their standard error
     */
    public function __construct(Facade $eventFacade, Emitter $emitter, PassedTests $passedTests, CodeCoverage $codeCoverage, callable $shouldStop, Printer $standardError)
    {
        $this->eventFacade    = $eventFacade;
        $this->emitter        = $emitter;
        $this->passedTests    = $passedTests;
        $this->codeCoverage   = $codeCoverage;
        $this->shouldStop     = $shouldStop;
        $this->standardError  = $standardError;
        $this->streamedEvents = new EventSpool;
    }

    /**
     * Register a unit that is to be run, in the main process, at the point its
     * suite index comes up in the release sequence: the release sequence stops
     * at its index, and the runner runs it through runPendingUnit().
     *
     * An exclusive unit — one whose test class is also attributed with
     * #[DoNotRunInParallel] — additionally runs alone: the runner runs it only
     * once nothing else is executing.
     *
     * @param non-negative-int $index
     * @param callable():void  $runner
     */
    public function registerInProcessUnit(int $index, callable $runner, bool $exclusive = false): void
    {
        $this->inProcessRunners[$index] = $runner;

        if ($exclusive) {
            $this->exclusiveUnits[$index] = true;
        }
    }

    /**
     * Register a unit that is a part of a test class whose tests are divided
     * among workers. The parts that follow it have the indexes that follow its
     * index.
     *
     * @param non-negative-int $index
     */
    public function registerPart(int $index, TestClassPart $part): void
    {
        $this->parts[$index] = $part;
    }

    /**
     * Register the events that a unit which has already run in the main
     * process — a PHPT test, run by the PHPT runner — collected, to be
     * forwarded when the unit's turn in the release sequence comes.
     *
     * They are forwarded in the groups that the unit's tests form, and the
     * groups that follow the one whose results call for the run to stop are
     * dropped: their tests are ones that a sequential run would not have run.
     * This is what the events a worker streams are subject to as well, frame
     * by frame, and it is why the repetitions of a repeated PHPT test that
     * follow a failed one are not reported when a --stop-on-* option applies,
     * even though the unit ran to its end before its events were released.
     *
     * The suite envelopes that the dropped groups would have closed are still
     * forwarded, so that the loggers which reconstruct the suite hierarchy
     * from these events do not see an envelope left open.
     *
     * @param non-negative-int $index
     */
    public function registerCollectedUnit(int $index, EventCollection $events): void
    {
        $this->collectedUnits[$index] = $events;
    }

    /**
     * Whether the release sequence has stopped at the index of a unit that is
     * to be run in the main process: everything that precedes the unit in
     * suite order has been forwarded, and the unit waits to be run through
     * runPendingUnit().
     *
     * While the unit runs, it is no longer pending, and the release sequence
     * does not go past it: the units that finish in the meantime are held
     * back until it is done.
     */
    public function hasPendingUnit(): bool
    {
        return isset($this->inProcessRunners[$this->nextIndex]);
    }

    /**
     * Whether the unit that the release sequence has stopped at must run
     * alone: it is run through runPendingUnit() only once nothing else is
     * executing.
     */
    public function hasPendingExclusiveUnit(): bool
    {
        return isset($this->exclusiveUnits[$this->nextIndex], $this->inProcessRunners[$this->nextIndex]);
    }

    /**
     * Run the unit that the release sequence has stopped at, then resume
     * releasing. The caller is responsible for calling this for an exclusive
     * unit only once nothing else is executing — that is what makes the
     * unit's execution exclusive.
     */
    public function runPendingUnit(): void
    {
        assert(isset($this->inProcessRunners[$this->nextIndex]));

        $runner = $this->inProcessRunners[$this->nextIndex];

        unset($this->inProcessRunners[$this->nextIndex], $this->exclusiveUnits[$this->nextIndex]);

        $runner();

        $this->nextIndex++;

        $this->release();
    }

    /**
     * Accept a finished worker unit and release every unit that has now become
     * releasable in suite order.
     */
    public function add(CompletedWorkUnit $completed): void
    {
        $this->buffer[$completed->unit()->index()] = $completed;

        $this->release();
    }

    /**
     * Accept events that a worker streamed while its unit is still running.
     *
     * The events of the unit that is next in suite order are forwarded
     * immediately: every event that precedes them has already been forwarded,
     * so showing them live cannot violate the ordering guarantee. The events
     * of any later unit are buffered and forwarded when its turn comes.
     *
     * What the worker wrote to its standard output, and to its standard
     * error, before it streamed the events, and after it streamed the
     * previous ones, is printed before the events are forwarded, to the
     * standard output and to the standard error of this process: this is
     * where a sequential run prints what a test prints while its output is
     * not buffered, or what a method that is called before the first test of
     * a test class prints, for instance.
     *
     * @param non-negative-int $index
     */
    public function addStreamedEvents(int $index, EventCollection $events, string $output = '', string $errorOutput = ''): void
    {
        // Events that arrive after the collected results have called for the
        // run to stop are buffered rather than forwarded; the release
        // sequence is frozen, so they will never be shown. Their tests are
        // ones that a sequential run would not have run.
        if ($index === $this->nextIndex && !($this->shouldStop)()) {
            $this->forwardedStreamedEvents[$index] = true;

            $this->forwardFrame($index, $events, $output, $errorOutput);

            return;
        }

        $this->streamedEvents->add($index, $events, $output, $errorOutput);
    }

    /**
     * Whether the unit at the given index may be re-run from scratch: true
     * when none of its streamed events have been forwarded yet. The events
     * that were buffered for it are discarded, so that the events of the new
     * attempt take their place. The worker pool makes this call before it
     * retries a crashed unit on a fresh worker, because the retry re-runs all
     * of the unit's tests and must not repeat any that were already reported.
     *
     * @param non-negative-int $index
     */
    public function discardStreamedEventsFor(int $index): bool
    {
        if (isset($this->forwardedStreamedEvents[$index])) {
            return false;
        }

        $this->streamedEvents->discard($index);

        return true;
    }

    /**
     * Release every unit that is releasable in suite order, up to the next
     * unit that is to be run in the main process. Called by the runner once
     * the PHPT runner has handed over the events of a PHPT test, which are
     * then forwarded as their turn comes.
     */
    public function flush(): void
    {
        $this->release();
    }

    /**
     * Close the test suite envelopes that the forwarded events of the units
     * that are still executing left open. Called when the run stops early and
     * those units are halted: their remaining events, which would have closed
     * the envelopes, are discarded, and the consumers that reconstruct the
     * suite hierarchy from paired Started/Finished events need a balanced
     * stream. The envelopes that a part of a test class left open for the next
     * part, whose results are not released anymore, are closed as well.
     */
    public function closeOpenEnvelopes(): void
    {
        foreach ($this->forwardedOpenSuites as $index => $openSuites) {
            $this->closeEnvelopes($openSuites);

            unset($this->forwardedReportedTests[$index], $this->forwardedOpenSuites[$index]);
        }
    }

    /**
     * @param list<TestSuiteValue> $openSuites outermost first
     */
    private function closeEnvelopes(array $openSuites): void
    {
        foreach (array_reverse($openSuites) as $openSuite) {
            $this->emitter->testSuiteFinished($openSuite);
        }
    }

    private function release(): void
    {
        while (true) {
            // Freeze the release sequence once the collected results call for
            // the run to stop: like the sequential runner, which checks
            // between two tests whether it should go on, the aggregator checks
            // between two releases. Returning here also leaves the streamed
            // events of the unit that is next in line unforwarded.
            if (($this->shouldStop)()) {
                return;
            }

            if (isset($this->buffer[$this->nextIndex])) {
                $this->forward($this->buffer[$this->nextIndex]);

                unset($this->buffer[$this->nextIndex]);

                $this->nextIndex++;

                continue;
            }

            if (isset($this->collectedUnits[$this->nextIndex])) {
                $events = $this->collectedUnits[$this->nextIndex];

                unset($this->collectedUnits[$this->nextIndex]);

                $this->forwardCollectedEvents($events);

                $this->nextIndex++;

                continue;
            }

            // A unit that is to be run in the main process is not run from
            // here: the release sequence stops, and the runner runs the unit
            // through runPendingUnit().
            break;
        }

        // The unit that the release sequence now waits for may have streamed
        // events while it was buffered behind its predecessors; with the
        // predecessors forwarded, those events are next in suite order and are
        // forwarded now. Events it streams from here on are forwarded live.
        $this->forwardStreamedEventsOf($this->nextIndex);
    }

    /**
     * @param non-negative-int $index
     */
    private function forwardStreamedEventsOf(int $index): void
    {
        if (!$this->streamedEvents->has($index)) {
            return;
        }

        $this->forwardedStreamedEvents[$index] = true;

        foreach ($this->streamedEvents->take($index) as [$events, $output, $errorOutput]) {
            $this->forwardFrame($index, $events, $output, $errorOutput);
        }
    }

    /**
     * Forward the events a unit collected while it ran in the main process,
     * one group of events per test of the unit, stopping at the group after
     * which the collected results call for the run to stop (see
     * registerCollectedUnit()).
     */
    private function forwardCollectedEvents(EventCollection $events): void
    {
        /** @var list<TestSuiteValue> $openSuites */
        $openSuites = [];

        foreach (self::groupedByTest($events) as $group) {
            if (($this->shouldStop)()) {
                // Everything the run would not have shown is dropped, except
                // for the events that close the envelopes that the forwarded
                // events left open.
                $closings = new EventCollection;

                foreach ($group as $event) {
                    if ($event instanceof TestSuiteFinished &&
                        $openSuites !== [] &&
                        $event->testSuite()->name() === $openSuites[array_key_last($openSuites)]->name()) {
                        array_pop($openSuites);

                        $closings->add($event);
                    }
                }

                if ($closings->isNotEmpty()) {
                    $this->eventFacade->forward($closings);
                }

                continue;
            }

            foreach ($group as $event) {
                if ($event instanceof TestSuiteStarted) {
                    $openSuites[] = $event->testSuite();
                }

                if ($event instanceof TestSuiteFinished) {
                    array_pop($openSuites);
                }
            }

            $this->eventFacade->forward($group);
        }
    }

    /**
     * Forward one streamed frame, recording what it reports: which tests it
     * reported an outcome for, and which test-suite envelopes it opened or
     * closed. Should the unit fail to produce a trustworthy result later,
     * this record is what completes its event stream (see
     * reportTestsWithoutResult()).
     *
     * Every test that is started is finished, whatever its outcome, and a
     * frame is written when a test finishes, so a test whose Test\Finished a
     * frame carries has had its outcome reported.
     *
     * @param non-negative-int $index
     */
    private function forwardFrame(int $index, EventCollection $events, string $output, string $errorOutput): void
    {
        if ($this->isCoveredByFirstPart($index)) {
            return;
        }

        // What the worker wrote before it emitted these events is printed the
        // way a sequential run prints it: as it is, to the standard output
        // what was written to the standard output, and to the standard error
        // what was written to the standard error. It is not printed once the
        // run is to stop: the tests that printed it are tests that a
        // sequential run would not have run.
        if (!($this->shouldStop)()) {
            if ($output !== '') {
                print $output;
            }

            if ($errorOutput !== '') {
                $this->standardError->print($errorOutput);
            }
        }

        if (!isset($this->forwardedReportedTests[$index])) {
            $this->forwardedReportedTests[$index] = [];
        }

        if (!isset($this->forwardedOpenSuites[$index])) {
            $this->forwardedOpenSuites[$index] = [];
        }

        // Like the sequential test runner, which checks between two tests
        // whether it should go on, the events are forwarded test by test, and
        // the remaining tests are not shown once the run is to stop.
        foreach (self::groupedByTest($events) as $group) {
            if (isset($this->parts[$index])) {
                $group = $this->eventsOfPart($index, $this->parts[$index], $group);
            }

            if (($this->shouldStop)()) {
                $this->forwardEnvelopeClosingsOf($index, $group);

                continue;
            }

            foreach ($group as $event) {
                if ($event instanceof TestFinished) {
                    $this->forwardedReportedTests[$index][$this->idOfFirstAttempt($event->test())] = true;

                    continue;
                }

                if ($event instanceof TestSuiteStarted) {
                    $this->forwardedOpenSuites[$index][] = $event->testSuite();

                    continue;
                }

                if ($event instanceof TestSuiteFinished && isset($this->forwardedOpenSuites[$index])) {
                    array_pop($this->forwardedOpenSuites[$index]);
                }
            }

            if ($group->isNotEmpty()) {
                $this->eventFacade->forward($group);
            }
        }
    }

    /**
     * The events that are forwarded for the given events of a part of a test
     * class.
     *
     * The worker that runs the part knows nothing of the other parts: it emits
     * the events that start and finish the test suite of the test class, and
     * those of its data provider methods, and these test suites have only the
     * tests of the part. Such a test suite is reported once, with all of its
     * tests: it is started by the first part that has tests of it, and
     * finished by the last.
     *
     * The methods that are called before the first test of the test class are
     * called for each part. When one of them fails, or skips the test class,
     * for the first part, then this is reported the way it is reported in a
     * sequential run: once, for all tests of the test class. When this happens
     * for another part, the tests of the parts before it have already been
     * reported, and only the tests of that part are affected. It is then
     * reported for each of these tests (see reportTestsOfPart()), as the event
     * stands for all tests of the test class.
     *
     * @param non-negative-int $index
     */
    private function eventsOfPart(int $index, TestClassPart $part, EventCollection $events): EventCollection
    {
        $openSuites = [];

        if (isset($this->forwardedOpenSuites[$index])) {
            foreach ($this->forwardedOpenSuites[$index] as $openSuite) {
                $openSuites[] = $openSuite->name();
            }
        }

        $result = new EventCollection;

        foreach ($events as $event) {
            if ($event instanceof TestSuiteStarted && $part->hasTestSuite($event->testSuite()->name())) {
                $name = $event->testSuite()->name();

                if (!in_array($name, $openSuites, true)) {
                    $openSuites[] = $name;

                    $result->add(new TestSuiteStarted($event->telemetryInfo(), $part->testSuite($name)));
                }

                continue;
            }

            if ($event instanceof TestSuiteFinished && $part->hasTestSuite($event->testSuite()->name())) {
                $name = $event->testSuite()->name();

                // The tests of the part are yet to be reported, and the test
                // suites are finished after that
                if (isset($this->testsOfPartWereNotRunBecauseOf[$index])) {
                    continue;
                }

                if (!$part->isContinuedByNextPart($name)) {
                    array_pop($openSuites);

                    $result->add(new TestSuiteFinished($event->telemetryInfo(), $part->testSuite($name)));
                }

                continue;
            }

            if ($event instanceof BeforeFirstTestMethodErrored ||
                $event instanceof BeforeFirstTestMethodFailed ||
                $event instanceof TestSuiteSkipped) {
                if (!$part->isFirst()) {
                    $this->testsOfPartWereNotRunBecauseOf[$index] = $event;

                    continue;
                }

                $this->testClassWasReportedAsAWhole = true;

                if ($event instanceof TestSuiteSkipped) {
                    $event = new TestSuiteSkipped(
                        $event->telemetryInfo(),
                        $part->testSuite($event->testSuite()->name()),
                        $event->message(),
                    );
                }
            }

            $result->add($event);
        }

        return $result;
    }

    /**
     * Whether the unit is a part of a test class for which the first part of
     * that test class has already reported everything there is to report.
     *
     * @param non-negative-int $index
     */
    private function isCoveredByFirstPart(int $index): bool
    {
        if (!$this->testClassWasReportedAsAWhole) {
            return false;
        }

        return isset($this->parts[$index]) && !$this->parts[$index]->isFirst();
    }

    /**
     * Conclude a part of a test class once everything there is to report for
     * it has been forwarded: the test suites that the next part continues are
     * handed over to it, and the others are finished, unless the events of the
     * part have already done that.
     *
     * @param non-negative-int $index
     */
    private function finishPart(int $index, TestClassPart $part): void
    {
        $openSuites = [];

        if (isset($this->forwardedOpenSuites[$index])) {
            $openSuites = $this->forwardedOpenSuites[$index];
        }

        unset(
            $this->parts[$index],
            $this->testsOfPartWereNotRunBecauseOf[$index],
            $this->forwardedReportedTests[$index],
            $this->forwardedOpenSuites[$index],
        );

        if (!$this->testClassWasReportedAsAWhole) {
            while ($openSuites !== [] && !$part->isContinuedByNextPart($openSuites[array_key_last($openSuites)]->name())) {
                $this->emitter->testSuiteFinished(array_pop($openSuites));
            }
        } else {
            $this->closeEnvelopes($openSuites);

            $openSuites = [];
        }

        if ($part->isLast()) {
            assert($openSuites === []);

            $this->testClassWasReportedAsAWhole = false;

            return;
        }

        if ($openSuites !== []) {
            $this->forwardedOpenSuites[$index + 1] = $openSuites;
        }
    }

    /**
     * Forward, from the given events of a unit whose remaining tests are not
     * shown because the run is to stop, the events that close the test suite
     * envelopes that the forwarded events of the unit opened, so that the
     * event stream stays balanced. An envelope that was opened by an event
     * that was not forwarded is not closed.
     *
     * @param non-negative-int $index
     */
    private function forwardEnvelopeClosingsOf(int $index, EventCollection $events): void
    {
        $openSuites = [];

        if (isset($this->forwardedOpenSuites[$index])) {
            $openSuites = $this->forwardedOpenSuites[$index];
        }

        $closings = new EventCollection;

        foreach ($events as $event) {
            if (!$event instanceof TestSuiteFinished || $openSuites === []) {
                continue;
            }

            if ($event->testSuite()->name() !== $openSuites[array_key_last($openSuites)]->name()) {
                continue;
            }

            array_pop($openSuites);

            $closings->add($event);
        }

        $this->forwardedOpenSuites[$index] = $openSuites;

        if ($closings->isNotEmpty()) {
            $this->eventFacade->forward($closings);
        }
    }

    private function forward(CompletedWorkUnit $completed): void
    {
        $index = $completed->unit()->index();
        $part  = null;

        if (isset($this->parts[$index])) {
            $part = $this->parts[$index];
        }

        if (!$this->isCoveredByFirstPart($index)) {
            $this->forwardResult($completed, $part);
        } else {
            $this->streamedEvents->discard($index);
        }

        if ($part !== null) {
            $this->finishPart($index, $part);

            return;
        }

        unset($this->forwardedReportedTests[$index], $this->forwardedOpenSuites[$index]);
    }

    private function forwardResult(CompletedWorkUnit $completed, ?TestClassPart $part): void
    {
        // Whatever the outcome of the unit, the events it streamed while it
        // was running precede that outcome in suite order — for a crashed
        // unit, they are the tests that did complete before the worker died.
        $this->forwardStreamedEventsOf($completed->unit()->index());

        if ($completed->abortedByTimeLimit()) {
            $message = $completed->message();

            assert($message !== null && $message !== '');

            $this->reportTestsWithoutResult($completed, $message, true);

            return;
        }

        if ($completed->crashed()) {
            $message = $completed->message();

            if ($message === null || $message === '') {
                $message = sprintf(
                    'The worker process running %s ended unexpectedly',
                    $completed->unit()->name(),
                );
            }

            if ($completed->output() !== '') {
                $message .= "\n\n" . $completed->output();
            }

            $this->reportTestsWithoutResult($completed, $message);

            return;
        }

        $serializedResult = ChildProcessResultEnvelope::verifyAndStripNonce(
            $completed->serializedResult(),
            $completed->nonce(),
        );

        if ($serializedResult === null) {
            $message = sprintf(
                'The result of the worker process running %s was tampered with or written by an unexpected process',
                $completed->unit()->name(),
            );

            $this->reportTestsWithoutResult($completed, $message);

            return;
        }

        $childResult = ChildProcessResultEnvelope::decode($serializedResult);

        if ($childResult === null) {
            $message = sprintf(
                'The worker process running %s ended unexpectedly',
                $completed->unit()->name(),
            );

            $this->reportTestsWithoutResult($completed, $message);

            return;
        }

        // The worker could not rebuild the unit — a data provider failed in
        // the worker process, or did not provide a data set that the parent
        // process selected — and ran none of its tests.
        if (isset($childResult->failure) && is_string($childResult->failure) && $childResult->failure !== '') {
            $this->reportTestsWithoutResult($completed, $childResult->failure);

            return;
        }

        assert($childResult->events instanceof EventCollection);
        assert($childResult->passedTests instanceof PassedTests);

        // The events that the unit emitted after its last test finished arrive
        // with its result, and so do the events of its tests when they could
        // not be streamed (see the worker template). They are forwarded test
        // by test, like the streamed events, after what the worker wrote
        // once the last test of the unit had finished.
        $this->forwardFrame($completed->unit()->index(), $childResult->events, $completed->output(), $completed->errorOutput());

        // A worker that ran a part of a test class knows the outcome of only some
        // of the data sets of a data provider, so what it recorded as passed
        // does not hold for the test class as a whole. It is not needed either:
        // the tests that depend on a test of the test class were run by the
        // same worker, and that the test class has passed is recorded when the
        // event that finishes its test suite is forwarded.
        if ($part === null) {
            $this->passedTests->import($childResult->passedTests);
        }

        ChildProcessResultEnvelope::mergeCodeCoverage($childResult, $this->codeCoverage);

        $this->recordTestImpactData($childResult);

        if (isset($this->testsOfPartWereNotRunBecauseOf[$completed->unit()->index()])) {
            $this->reportTestsOfPart(
                $completed->unit(),
                $this->testsOfPartWereNotRunBecauseOf[$completed->unit()->index()],
            );
        }
    }

    /**
     * What the tests of a unit executed was recorded in the worker process
     * that ran them, together with what that process executed outside of the
     * tests it ran, and arrives with the result of the unit. The code
     * coverage that is merged does not carry it: it is per test, whereas what
     * is merged is what the code coverage report is made of.
     */
    private function recordTestImpactData(stdClass $childResult): void
    {
        if (!isset($childResult->testImpactData) || !is_array($childResult->testImpactData)) {
            return; // @codeCoverageIgnore
        }

        $tests                  = [];
        $executedOutsideOfTests = [];

        if (isset($childResult->testImpactData['tests']) && is_array($childResult->testImpactData['tests'])) {
            $tests = $childResult->testImpactData['tests'];
        }

        if (isset($childResult->testImpactData['executedOutsideOfTests']) && is_array($childResult->testImpactData['executedOutsideOfTests'])) {
            $executedOutsideOfTests = $childResult->testImpactData['executedOutsideOfTests'];
        }

        foreach ($tests as $recordedTest => $recorded) {
            if (!is_string($recordedTest) || $recordedTest === '' ||
                !is_array($recorded) ||
                !isset($recorded['className'], $recorded['methodName'], $recorded['files']) ||
                !is_string($recorded['className']) || $recorded['className'] === '' ||
                !is_string($recorded['methodName']) || $recorded['methodName'] === '' ||
                !is_array($recorded['files'])) {
                continue; // @codeCoverageIgnore
            }

            $this->codeCoverage->recordTestImpactDataOfTestRunInWorker(
                $recorded['className'],
                $recorded['methodName'],
                $recordedTest,
                $this->files($recorded['files']),
            );
        }

        $this->codeCoverage->recordExecutedOutsideOfTestsInWorker($this->files($executedOutsideOfTests));
    }

    /**
     * @param array<mixed> $files
     *
     * @return list<non-empty-string>
     */
    private function files(array $files): array
    {
        $result = [];

        foreach ($files as $file) {
            if (!is_string($file) || $file === '') {
                continue; // @codeCoverageIgnore
            }

            $result[] = $file;
        }

        return $result;
    }

    /**
     * Report every test of a unit whose result will never arrive, because the
     * worker running it died, its result envelope failed verification, or the
     * worker could not rebuild the unit from its description.
     *
     * The tests that were already reported through the unit's forwarded
     * streamed frames keep the results that were shown for them; every other
     * test of the unit is reported as errored, the way the sequential runner
     * reports a test whose child process ended unexpectedly. Without this,
     * the unit's remaining tests would silently disappear from the results:
     * loggers, the testdox report, and the counts in the summary would all
     * miss them.
     *
     * The test-suite envelopes that the forwarded frames left open — at
     * least the class-level envelope, when any frame was forwarded — are
     * closed, so that consumers that reconstruct the suite hierarchy from
     * paired Started/Finished events (JUnit XML, TeamCity) see a balanced
     * stream. When nothing was forwarded, the class-level envelope is
     * emitted here, around the errored tests, as it would have been by the
     * unit itself.
     *
     * @param non-empty-string $message
     */
    private function reportTestsWithoutResult(CompletedWorkUnit $completed, string $message, bool $abortedByTimeLimit = false): void
    {
        $unit  = $completed->unit();
        $index = $unit->index();

        if (!$unit instanceof TestClassWorkUnit) {
            // @codeCoverageIgnoreStart
            return;
            // @codeCoverageIgnoreEnd
        }

        // The run is to stop: the tests of the unit whose results did not arrive
        // would not have been run by the sequential test runner, and are not
        // reported. Only the envelopes that the forwarded events left open are
        // closed.
        if (($this->shouldStop)()) {
            if (isset($this->forwardedOpenSuites[$index])) {
                $this->closeEnvelopes($this->forwardedOpenSuites[$index]);

                $this->forwardedOpenSuites[$index] = [];
            }

            return;
        }

        if ($abortedByTimeLimit) {
            $throwable = ThrowableBuilder::from(new TimeLimitExceededException($message));
        } else {
            $throwable = ThrowableBuilder::from(new AssertionFailedError($message));
        }

        $this->openTestClassEnvelopeOf($unit);

        $members  = $this->membersWithUnreportedTestsOf($unit);
        $anyStubs = false;

        foreach ($members as $member) {
            if ($member['stubs'] !== []) {
                $anyStubs = true;

                break;
            }
        }

        // Every test of the unit was already reported through its streamed
        // frames, but the worker failed after its last test had finished: in
        // a method such as tearDownAfterClass(), for instance. A sequential
        // run would have been aborted by such a failure. As there is no test
        // left to report it for, it is reported as a test runner warning, so
        // that it is shown and fails the test run.
        if (!$anyStubs && !$abortedByTimeLimit) {
            $this->emitter->childProcessErrored(ChildProcessReason::ParallelWorker, $message, $completed->exitCode(), $completed->signal());
            $this->emitter->testRunnerTriggeredPhpunitWarning($message);
        }

        // A unit that was abandoned because the time limit for the test run
        // was exceeded reports the test that was running as aborted, as the
        // sequential test runner reports the test that it aborts: that is the
        // first test whose result did not arrive. Its other tests would not
        // have been run by the sequential test runner and are not reported.
        $abortedTestIsReported = false;

        foreach ($members as $member) {
            $stubs = $member['stubs'];

            if ($abortedByTimeLimit && $stubs !== []) {
                if ($abortedTestIsReported) {
                    $stubs = [];
                } else {
                    $stubs = [$stubs[0]];

                    $abortedTestIsReported = true;
                }
            }

            $this->openEnvelopeOfMember($unit, $member['test'], $stubs);

            // A test whose result never arrived is reported with the same
            // events that the sequential runner emits for a test whose child
            // process ended unexpectedly: the test is started, reported as
            // errored, and finished.
            foreach ($stubs as $testMethod) {
                $this->emitter->testPreparationStarted($testMethod);

                if (!$abortedByTimeLimit) {
                    $this->emitter->childProcessErrored(ChildProcessReason::ParallelWorker, $message, $completed->exitCode(), $completed->signal());
                }

                $this->emitter->testErrored($testMethod, $throwable);
                $this->emitter->testFinished($testMethod, 0);
            }

            $this->closeEnvelopesOfMember($unit, $member['test']);
        }

        $this->closeEnvelopesOf($unit);
    }

    /**
     * Report every test of a part of a test class for which a method that is
     * called before the first test of the test class failed, or skipped the
     * test class. The part of the test class that precedes it has already
     * reported its tests, so this cannot be reported for the test class as a
     * whole (see eventsOfPart()).
     */
    private function reportTestsOfPart(WorkUnit $unit, BeforeFirstTestMethodErrored|BeforeFirstTestMethodFailed|TestSuiteSkipped $reason): void
    {
        assert($unit instanceof TestClassWorkUnit);

        if (($this->shouldStop)()) {
            return;
        }

        foreach ($this->membersWithUnreportedTestsOf($unit) as $member) {
            $this->openEnvelopeOfMember($unit, $member['test'], $member['stubs']);

            foreach ($member['stubs'] as $testMethod) {
                $this->emitter->testPreparationStarted($testMethod);

                if ($reason instanceof TestSuiteSkipped) {
                    /** @var non-empty-string $skipMessage */
                    $skipMessage = $reason->message();

                    $this->emitter->testSkipped($testMethod, $skipMessage);
                } elseif ($reason instanceof BeforeFirstTestMethodFailed) {
                    $this->emitter->testFailed($testMethod, $reason->throwable(), null);
                } else {
                    $this->emitter->testErrored($testMethod, $reason->throwable());
                }

                $this->emitter->testFinished($testMethod, 0);
            }

            $this->closeEnvelopesOfMember($unit, $member['test']);
        }
    }

    /**
     * The members of the unit, each with those of its tests that were not
     * already reported through the unit's forwarded streamed frames.
     *
     * @return list<array{test: DataProviderTestSuite|IterativeTestSuite|TestCase, stubs: list<TestMethod>}>
     */
    private function membersWithUnreportedTestsOf(TestClassWorkUnit $unit): array
    {
        $reported = [];

        if (isset($this->forwardedReportedTests[$unit->index()])) {
            $reported = $this->forwardedReportedTests[$unit->index()];
        }

        $members = [];

        foreach ($unit->tests() as $test) {
            $stubs = [];

            $this->collectUnreportedLeavesOf($test, $reported, $stubs);

            $members[] = ['test' => $test, 'stubs' => $stubs];
        }

        return $members;
    }

    /**
     * Open the envelope of the unit's test class, unless the forwarded frames
     * of the unit, or the part of the test class that precedes it, have
     * already done that.
     */
    private function openTestClassEnvelopeOf(TestClassWorkUnit $unit): void
    {
        if (isset($this->forwardedOpenSuites[$unit->index()]) && $this->forwardedOpenSuites[$unit->index()] !== []) {
            return;
        }

        if ($unit->part() !== null) {
            $classSuite = $unit->part()->testSuite($unit->className());
        } else {
            $suite = FrameworkTestSuite::forTestClass($unit->className(), Facade::emitter());

            foreach ($unit->tests() as $test) {
                $suite->addTest($test);
            }

            $classSuite = TestSuiteBuilder::from($suite);
        }

        $this->emitter->testSuiteStarted($classSuite);

        $this->forwardedOpenSuites[$unit->index()] = [$classSuite];
    }

    /**
     * Open the envelope of a data provider method before those of its tests
     * are reported that are in the given part of a test class, unless it is
     * already open. The parts that follow may have tests of the same data
     * provider method.
     *
     * The tests of a unit that is the whole of a test class are reported
     * without this envelope when their worker did not get to run any of them.
     *
     * @param list<TestMethod> $stubs
     */
    private function openEnvelopeOfMember(TestClassWorkUnit $unit, DataProviderTestSuite|IterativeTestSuite|TestCase $member, array $stubs): void
    {
        if ($unit->part() === null || !$member instanceof DataProviderTestSuite || $stubs === []) {
            return;
        }

        assert(isset($this->forwardedOpenSuites[$unit->index()]));

        if (count($this->forwardedOpenSuites[$unit->index()]) > 1) {
            return;
        }

        $testSuite = $unit->part()->testSuite($member->name());

        $this->emitter->testSuiteStarted($testSuite);

        $this->forwardedOpenSuites[$unit->index()][] = $testSuite;
    }

    /**
     * Close the envelopes of a member of the unit once the last of its tests
     * has been reported.
     *
     * The member whose envelopes the streamed frames left open is the one that
     * was executing when the results stopped coming. Its envelopes are closed
     * right after its remaining tests have been reported, so that the tests of
     * the members that follow it are not nested inside them. The envelope of a
     * data provider method that has tests in the next part of the test class
     * is left open.
     */
    private function closeEnvelopesOfMember(TestClassWorkUnit $unit, DataProviderTestSuite|IterativeTestSuite|TestCase $member): void
    {
        assert(isset($this->forwardedOpenSuites[$unit->index()]));

        $openSuites = $this->forwardedOpenSuites[$unit->index()];

        if (count($openSuites) < 2 || $member instanceof TestCase || $member->name() !== $openSuites[1]->name()) {
            return;
        }

        while (count($openSuites) > 1) {
            $openSuite = $openSuites[array_key_last($openSuites)];

            if ($unit->part() !== null && $unit->part()->isContinuedByNextPart($openSuite->name())) {
                break;
            }

            $this->emitter->testSuiteFinished($openSuite);

            array_pop($openSuites);
        }

        $this->forwardedOpenSuites[$unit->index()] = $openSuites;
    }

    /**
     * Close the envelopes of the unit that are still open, unless the unit is a
     * part of a test class: which envelopes are closed then depends on the
     * parts that follow (see finishPart()).
     */
    private function closeEnvelopesOf(TestClassWorkUnit $unit): void
    {
        if ($unit->part() !== null) {
            return;
        }

        assert(isset($this->forwardedOpenSuites[$unit->index()]));

        $this->closeEnvelopes($this->forwardedOpenSuites[$unit->index()]);

        $this->forwardedOpenSuites[$unit->index()] = [];
    }

    /**
     * Collect the value objects of every test case of the given unit member
     * whose outcome was not already reported. A member is a single test case
     * or a suite (the tests of a data provider method, the repetitions of a
     * repeated test method, the first attempt of a retried test method) whose
     * test cases are visited recursively.
     *
     * @param array<non-empty-string, true> $reported
     * @param list<TestMethod>              $stubs
     */
    private function collectUnreportedLeavesOf(Test $test, array $reported, array &$stubs): void
    {
        if ($test instanceof TestCase) {
            $testMethod = TestMethodBuilder::fromTestCase($test);

            if (isset($reported[$this->idOfFirstAttempt($testMethod)])) {
                return;
            }

            $stubs[] = $testMethod;

            return;
        }

        assert($test instanceof FrameworkTestSuite);

        // The suite is iterated, not asked for its tests: iterating applies
        // the filter that test selection (--filter, --group, …) injected into
        // it, so that a test the selection excluded — a test the worker was
        // never asked to run — is not reported as a test the worker failed to
        // run.
        foreach ($test as $member) {
            $this->collectUnreportedLeavesOf($member, $reported, $stubs);
        }
    }

    /**
     * The id of a test, disregarding which attempt of a retried test it is.
     * The parent process knows a retried test by its first attempt, whereas
     * the outcome of a retried test is reported for the attempt that ran
     * last.
     *
     * @return non-empty-string
     */
    private function idOfFirstAttempt(CodeTest $test): string
    {
        if (!$test instanceof TestMethod || $test->attempt() === 1) {
            return $test->id();
        }

        return new TestMethod(
            $test->className(),
            $test->methodName(),
            $test->file(),
            $test->line(),
            $test->testDox(),
            $test->metadata(),
            $test->testData(),
            $test->repetition(),
            $test->totalRepetitions(),
        )->id();
    }

    /**
     * The given events, grouped by the test they report: every test that is
     * started is finished, so a group ends with Test\Finished. The events that
     * follow the last test form a group of their own.
     *
     * @return list<EventCollection>
     */
    private static function groupedByTest(EventCollection $events): array
    {
        $groups = [];
        $group  = new EventCollection;

        foreach ($events as $event) {
            $group->add($event);

            if ($event instanceof TestFinished) {
                $groups[] = $group;
                $group    = new EventCollection;
            }
        }

        if ($group->isNotEmpty()) {
            $groups[] = $group;
        }

        return $groups;
    }
}
