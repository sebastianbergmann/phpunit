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

use function assert;
use function round;
use function sprintf;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Event;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Telemetry\HRTime;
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
use PHPUnit\Framework\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Runner\Exception;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class TestRunHistoryHandler
{
    private readonly TestRunHistory $testRunHistory;
    private readonly Emitter $emitter;
    private bool $pruneOnPersist;
    private ?HRTime $time         = null;
    private bool $testWasPrepared = false;
    private bool $testWasSkipped  = false;

    /**
     * The test class whose before-first-test methods or after-last-test
     * methods were called last, null when the latter have finished.
     *
     * @var ?class-string<TestCase>
     */
    private ?string $testClass = null;

    /**
     * When the first of the before-first-test methods, or the first of the
     * after-last-test methods, was called, null when they have finished.
     */
    private ?HRTime $timeOfHookMethods = null;

    /**
     * The time that was spent in the before-first-test methods and in the
     * after-last-test methods of the test class so far, in seconds.
     */
    private float $durationOfHookMethods = 0.0;

    /**
     * A status loaded from a previous run must always be replaced by the
     * current run's first result for a test; after that, only a more
     * important status may replace it, and a pass must not clear a defect
     * recorded by an earlier repetition of the same test.
     *
     * @var array<string, TestStatus>
     */
    private array $statusesRecordedInThisRun = [];

    public function __construct(TestRunHistory $testRunHistory, Facade $facade, Emitter $emitter, bool $pruneOnPersist)
    {
        $this->testRunHistory = $testRunHistory;
        $this->emitter        = $emitter;
        $this->pruneOnPersist = $pruneOnPersist;

        $this->registerSubscribers($facade);
    }

    /**
     * The test run history is persisted when the test runner has finished
     * executing the test suite, and not when the outermost test suite
     * finishes: when tests are run in parallel, the events of each unit of
     * work are replayed as a self-contained test suite, so an outermost test
     * suite finishes once per unit; persisting the history that often would
     * be prohibitively expensive.
     */
    public function testRunnerExecutionFinished(): void
    {
        try {
            if ($this->pruneOnPersist) {
                $this->testRunHistory->persistAndPrune();
            } else {
                $this->testRunHistory->persist();
            }
        } catch (Exception $e) {
            // the tests were run: that their result cannot be recorded for
            // the next test run must not keep it from being reported
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'The test run history could not be recorded: %s',
                    $e->getMessage(),
                ),
            );
        }
    }

    public function testRunnerExecutionAborted(): void
    {
        // An aborted run did not execute every test that exists, so pruning
        // would drop the entries of tests that were never reached
        $this->pruneOnPersist = false;
    }

    public function beforeFirstTestMethodCalled(BeforeFirstTestMethodCalled $event): void
    {
        // the tests of the test class are run again in this test run when the
        // before-first-test methods of the test class that were called before
        // have already finished
        if ($this->timeOfHookMethods === null) {
            $this->testClass = null;
        }

        $this->hookMethodCalled($event->testClassName(), $event);
    }

    /**
     * @throws \PHPUnit\Event\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    public function beforeFirstTestMethodFinished(BeforeFirstTestMethodFinished $event): void
    {
        $this->hookMethodsFinished($event->testClassName(), $event);
    }

    public function afterLastTestMethodCalled(AfterLastTestMethodCalled $event): void
    {
        $this->hookMethodCalled($event->testClassName(), $event);
    }

    /**
     * @throws \PHPUnit\Event\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    public function afterLastTestMethodFinished(AfterLastTestMethodFinished $event): void
    {
        $this->hookMethodsFinished($event->testClassName(), $event);

        // the tests of the test class may be run again in this test run, when
        // the test class belongs to more than one test suite, for instance
        $this->testClass = null;
    }

    /**
     * The duration of a test is measured from here, and not from when the test
     * was prepared, so that it includes what preparing the test costs: the
     * before-test methods and, for a test that is run in a separate process,
     * starting that process and the before-first-test methods called in it.
     */
    public function testPreparationStarted(PreparationStarted $event): void
    {
        $this->time            = $event->telemetryInfo()->time();
        $this->testWasPrepared = false;
        $this->testWasSkipped  = false;
    }

    public function testPrepared(): void
    {
        $this->testWasPrepared = true;
    }

    public function testMarkedIncomplete(MarkedIncomplete $event): void
    {
        $this->recordStatus(
            TestRunHistoryId::fromTest($event->test()),
            TestStatus::incomplete($event->throwable()->message()),
        );
    }

    public function testConsideredRisky(ConsideredRisky $event): void
    {
        $this->recordStatus(
            TestRunHistoryId::fromTest($event->test()),
            TestStatus::risky($event->message()),
        );
    }

    public function testErrored(Errored $event): void
    {
        $this->recordStatus(
            TestRunHistoryId::fromTest($event->test()),
            TestStatus::error($event->throwable()->message()),
        );
    }

    public function testFailed(Failed $event): void
    {
        $this->recordStatus(
            TestRunHistoryId::fromTest($event->test()),
            TestStatus::failure($event->throwable()->message()),
        );
    }

    public function testPassed(Passed $event): void
    {
        $id = TestRunHistoryId::fromTest($event->test());

        // a property that holds no longer needs the counterexamples that were
        // remembered for it, which it was checked for first
        if ($this->testRunHistory->counterexamples($id) !== []) {
            $this->testRunHistory->removeCounterexamples($id);
        }

        if (isset($this->statusesRecordedInThisRun[$id->asString()])) {
            return;
        }

        $this->testRunHistory->remove($id);
    }

    public function testPropertyFalsified(PropertyFalsified $event): void
    {
        // the explicit examples of a property are checked for every time it
        // is checked, before the counterexamples that are remembered for it,
        // which are kept because they have not been checked for
        if ($event->counterexample()->explicitExample() !== null) {
            return;
        }

        // the minimal counterexample is remembered first, followed by the
        // counterexamples of the other ways in which the property was
        // falsified
        $choiceSequences = [$event->counterexample()->choiceSequence()];

        foreach ($event->otherFalsifications() as $otherFalsification) {
            $choiceSequences[] = $otherFalsification->counterexample()->choiceSequence();
        }

        $this->testRunHistory->setCounterexamples(
            TestRunHistoryId::fromTest($event->test()),
            $choiceSequences,
        );
    }

    public function testSkipped(Skipped $event): void
    {
        $this->recordStatus(
            TestRunHistoryId::fromTest($event->test()),
            TestStatus::skipped($event->message()),
        );

        $this->testWasSkipped = true;
    }

    /**
     * @throws \PHPUnit\Event\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    public function testFinished(Finished $event): void
    {
        // The duration of a skipped test measures the time to reach the skip,
        // not the cost of running the test, and a test that was not prepared
        // has no duration at all; neither must replace a duration that was
        // measured when the test actually ran
        if ($this->testWasPrepared && !$this->testWasSkipped && $this->time !== null) {
            $this->testRunHistory->setTime(TestRunHistoryId::fromTest($event->test()), $this->duration($event));
        }

        $this->time            = null;
        $this->testWasPrepared = false;
        $this->testWasSkipped  = false;
    }

    /**
     * An event is emitted for each before-first-test method and for each
     * after-last-test method that is called, but only one when all of them
     * have finished.
     *
     * @param class-string<TestCase> $testClass
     */
    private function hookMethodCalled(string $testClass, Event $event): void
    {
        if ($this->testClass !== $testClass) {
            $this->testClass             = $testClass;
            $this->timeOfHookMethods     = null;
            $this->durationOfHookMethods = 0.0;
        }

        if ($this->timeOfHookMethods === null) {
            $this->timeOfHookMethods = $event->telemetryInfo()->time();
        }
    }

    /**
     * The time that is spent in the before-first-test methods and in the
     * after-last-test methods of a test class is not part of the duration of
     * any of its tests; it is recorded for the test class.
     *
     * @param class-string<TestCase> $testClass
     *
     * @throws \PHPUnit\Event\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    private function hookMethodsFinished(string $testClass, Event $event): void
    {
        assert($this->testClass === $testClass);
        assert($this->timeOfHookMethods !== null);

        $this->durationOfHookMethods += $event->telemetryInfo()->time()->duration($this->timeOfHookMethods)->asFloat();
        $this->timeOfHookMethods = null;

        $this->testRunHistory->setTime(
            TestRunHistoryId::fromTestClass($testClass),
            round($this->durationOfHookMethods, 3),
        );
    }

    private function recordStatus(TestRunHistoryId $id, TestStatus $status): void
    {
        $key = $id->asString();

        if (isset($this->statusesRecordedInThisRun[$key]) &&
            !$status->isMoreImportantThan($this->statusesRecordedInThisRun[$key])) {
            return;
        }

        $this->statusesRecordedInThisRun[$key] = $status;

        $this->testRunHistory->setStatus($id, $status);
    }

    /**
     * @throws \PHPUnit\Event\InvalidArgumentException
     * @throws InvalidArgumentException
     */
    private function duration(Event $event): float
    {
        assert($this->time !== null);

        return round($event->telemetryInfo()->time()->duration($this->time)->asFloat(), 3);
    }

    private function registerSubscribers(Facade $facade): void
    {
        $facade->registerSubscribers(
            new TestRunnerExecutionFinishedSubscriber($this),
            new BeforeFirstTestMethodCalledSubscriber($this),
            new BeforeFirstTestMethodFinishedSubscriber($this),
            new TestPreparationStartedSubscriber($this),
            new TestPreparedSubscriber($this),
            new TestMarkedIncompleteSubscriber($this),
            new TestConsideredRiskySubscriber($this),
            new TestErroredSubscriber($this),
            new TestFailedSubscriber($this),
            new TestPassedSubscriber($this),
            new TestPropertyFalsifiedSubscriber($this),
            new TestSkippedSubscriber($this),
            new TestFinishedSubscriber($this),
            new AfterLastTestMethodCalledSubscriber($this),
            new AfterLastTestMethodFinishedSubscriber($this),
            new TestRunnerExecutionAbortedSubscriber($this),
        );
    }
}
