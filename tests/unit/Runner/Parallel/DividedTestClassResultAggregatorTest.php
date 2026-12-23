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

use function in_array;
use function serialize;
use function sprintf;
use function str_replace;
use function sys_get_temp_dir;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Event;
use PHPUnit\Event\EventCollection;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Telemetry\CpuTime;
use PHPUnit\Event\Telemetry\Duration;
use PHPUnit\Event\Telemetry\GarbageCollectorStatus;
use PHPUnit\Event\Telemetry\HRTime;
use PHPUnit\Event\Telemetry\Info;
use PHPUnit\Event\Telemetry\MemoryUsage;
use PHPUnit\Event\Telemetry\Snapshot;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\TestRunner\PhpunitWarningTriggered;
use PHPUnit\Event\TestSuite\Finished as TestSuiteFinished;
use PHPUnit\Event\TestSuite\Skipped as TestSuiteSkipped;
use PHPUnit\Event\TestSuite\Started as TestSuiteStarted;
use PHPUnit\Event\TestSuite\TestSuite as TestSuiteValue;
use PHPUnit\Event\TestSuite\TestSuiteBuilder;
use PHPUnit\Event\Tracer\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\DataProviderTestSuite;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\TestRunHistory\DefaultTestRunHistory;
use PHPUnit\TestFixture\ParallelDivisibility\DividedTest;
use PHPUnit\TestRunner\TestResult\PassedTests;
use PHPUnit\TextUI\Output\Printer;
use ReflectionClass;
use RuntimeException;

/**
 * The test class whose parts are aggregated has six tests: testFirst, four
 * data sets for testProvided, and testLast. It is divided into three parts of
 * two tests each, so that testProvided has tests in all of them.
 */
#[CoversClass(ResultAggregator::class)]
#[UsesClass(TestClassDivider::class)]
#[UsesClass(TestClassPart::class)]
#[UsesClass(TestClassWorkUnit::class)]
#[UsesClass(CompletedWorkUnit::class)]
#[Small]
final class DividedTestClassResultAggregatorTest extends TestCase
{
    /**
     * What was reported, through events that were forwarded as well as through
     * the emitter.
     *
     * @var list<string>
     */
    private array $reported = [];

    public function testReportsTestSuitesOnceAndWithAllOfTheirTests(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOf($part)));
        }

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsPartsInOrderWhenTheyFinishOutOfOrder(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[2], $this->eventsOf($parts[2])));
        $aggregator->addStreamedEvents(1, $this->eventsOf($parts[1]));

        $this->assertSame([], $this->reported);

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], new EventCollection));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testDoesNotImportWhatAPartRecordedAsPassed(): void
    {
        $passedTests = new PassedTests;

        [$aggregator, $parts] = $this->aggregator(passedTests: $passedTests);

        $passedInWorker = new PassedTests;

        $passedInWorker->testClassPassed(DividedTest::class);

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0]), $passedInWorker));

        $this->assertFalse($passedTests->hasTestClassPassed(DividedTest::class));
    }

    public function testReportsTestsOfFirstPartThatCrashedInsideTestSuites(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add(CompletedWorkUnit::fromCrash($parts[0]));
        $aggregator->add($this->completed($parts[1], $this->eventsOf($parts[1])));
        $aggregator->add($this->completed($parts[2], $this->eventsOf($parts[2])));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'errored: testFirst (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'errored: testProvided#a (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsTestsOfPartThatCrashedBetweenThoseOfTheOtherParts(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add(CompletedWorkUnit::fromCrash($parts[1]));
        $aggregator->add($this->completed($parts[2], $this->eventsOf($parts[2])));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'errored: testProvided#b (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testProvided#b',
                'errored: testProvided#c (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsTestsOfLastPartThatCrashedInsideTestSuites(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], $this->eventsOf($parts[1])));
        $aggregator->add(CompletedWorkUnit::fromCrash($parts[2]));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'errored: testProvided#d (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'errored: testLast (The worker process running ' . DividedTest::class . ' ended unexpectedly)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testPartThatWasNotReportedMayBeRunAgainAfterPartThatPrecedesItWasReported(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));

        $this->assertTrue($aggregator->discardStreamedEventsFor(1));
    }

    public function testReportsFailureBeforeFirstTestOfFirstPartOnceForTheTestClass(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOfPartWhoseTestsWereNotRun($part, $this->beforeFirstTestMethodErrored())));
        }

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'before first test errored',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testDiscardsResultsOfOtherPartsWhenFailureBeforeFirstTestWasReportedForTheTestClass(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->addStreamedEvents(1, $this->eventsOf($parts[1]));
        $aggregator->add($this->completed($parts[0], $this->eventsOfPartWhoseTestsWereNotRun($parts[0], $this->beforeFirstTestMethodErrored())));
        $aggregator->add($this->completed($parts[1], new EventCollection));
        $aggregator->addStreamedEvents(2, $this->eventsOf($parts[2]), 'output', 'error output');
        $aggregator->add(CompletedWorkUnit::fromCrash($parts[2]));

        $this->expectOutputString('');

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'before first test errored',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsUnitThatFollowsTestClassForWhichFailureBeforeFirstTestWasReported(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOfPartWhoseTestsWereNotRun($part, $this->beforeFirstTestMethodErrored())));
        }

        $this->reported = [];

        $aggregator->add($this->completed(new TestClassWorkUnit(3, DividedTest::class, [new DividedTest('testFirst')]), $this->eventsOf($parts[0])));

        $this->assertContains('finished: testFirst', $this->reported);
    }

    public function testReportsSkippedTestClassWithAllOfItsTestsWhenFirstPartIsSkipped(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOfPartWhoseTestsWereNotRun($part, $this->testSuiteSkipped($part))));
        }

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'suite skipped: DividedTest (6)',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsErrorBeforeFirstTestOfAnotherPartForEachTestOfThatPart(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], $this->eventsOfPartWhoseTestsWereNotRun($parts[1], $this->beforeFirstTestMethodErrored())));
        $aggregator->add($this->completed($parts[2], $this->eventsOf($parts[2])));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'errored: testProvided#b (message)',
                'finished: testProvided#b',
                'errored: testProvided#c (message)',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsFailureBeforeFirstTestOfLastPartForEachTestOfThatPart(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], $this->eventsOf($parts[1])));
        $aggregator->add($this->completed($parts[2], $this->eventsOfPartWhoseTestsWereNotRun($parts[2], $this->beforeFirstTestMethodFailed())));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'failed: testProvided#d (message)',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'failed: testLast (message)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsEachTestOfAnotherPartThatIsSkippedAsSkipped(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], $this->eventsOf($parts[1])));
        $aggregator->add($this->completed($parts[2], $this->eventsOfPartWhoseTestsWereNotRun($parts[2], $this->testSuiteSkipped($parts[2]))));

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'skipped: testProvided#d (message)',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'skipped: testLast (message)',
                'finished: testLast',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testDoesNotReportTestsOfPartWhoseTestsWereNotRunWhenTheRunIsToStop(): void
    {
        [$aggregator, $parts] = $this->aggregator(
            function (): bool
            {
                return in_array('warning', $this->reported, true);
            },
        );

        // What the method that is called before the first test triggered before
        // it failed calls for the run to stop
        $events = new EventCollection;

        $events->add(new PhpunitWarningTriggered($this->telemetryInfo(), 'message'));

        foreach ($this->eventsOfPartWhoseTestsWereNotRun($parts[1], $this->beforeFirstTestMethodErrored()) as $event) {
            $events->add($event);
        }

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add($this->completed($parts[1], $events));
        $aggregator->closeOpenEnvelopes();

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'warning',
                'suite finished: DividedTest::testProvided (4)',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testClosesTestSuitesThatNextPartWouldHaveContinuedWhenTheRunIsToStop(): void
    {
        [$aggregator, $parts] = $this->aggregator(
            function (): bool
            {
                return in_array('finished: testProvided#b', $this->reported, true);
            },
        );

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOf($part)));
        }

        $aggregator->closeOpenEnvelopes();

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'suite finished: DividedTest::testProvided (4)',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testClosesTestSuitesWhenTheRunIsToStopDuringLastPart(): void
    {
        [$aggregator, $parts] = $this->aggregator(
            function (): bool
            {
                return in_array('finished: testProvided#d', $this->reported, true);
            },
        );

        foreach ($parts as $part) {
            $aggregator->add($this->completed($part, $this->eventsOf($part)));
        }

        $aggregator->closeOpenEnvelopes();

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'finished: testProvided#b',
                'finished: testProvided#c',
                'finished: testProvided#d',
                'suite finished: DividedTest::testProvided (4)',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    public function testReportsOnlyTheRunningTestOfPartThatWasAbortedByTheTimeLimit(): void
    {
        [$aggregator, $parts] = $this->aggregator();

        $aggregator->add($this->completed($parts[0], $this->eventsOf($parts[0])));
        $aggregator->add(CompletedWorkUnit::fromAbortionByTimeLimit($parts[1], 'time limit exceeded'));
        $aggregator->closeOpenEnvelopes();

        $this->assertSame(
            [
                'suite started: DividedTest (6)',
                'finished: testFirst',
                'suite started: DividedTest::testProvided (4)',
                'finished: testProvided#a',
                'errored: testProvided#b (time limit exceeded)',
                'finished: testProvided#b',
                'suite finished: DividedTest::testProvided (4)',
                'suite finished: DividedTest (6)',
            ],
            $this->reported,
        );
    }

    /**
     * @param ?callable(): bool $shouldStop
     *
     * @return array{ResultAggregator, array{TestClassWorkUnit, TestClassWorkUnit, TestClassWorkUnit}}
     */
    private function aggregator(?callable $shouldStop = null, ?PassedTests $passedTests = null): array
    {
        if ($shouldStop === null) {
            $shouldStop = static function (): bool
            {
                return false;
            };
        }

        if ($passedTests === null) {
            $passedTests = new PassedTests;
        }

        $facade = new Facade;

        $facade->registerTracer(
            new class($this->report(...)) implements Tracer
            {
                /**
                 * @var callable(Event): void
                 */
                private $report;

                public function __construct(callable $report)
                {
                    $this->report = $report;
                }

                public function trace(Event $event): void
                {
                    ($this->report)($event);
                }
            },
        );

        $facade->seal();

        $aggregator = new ResultAggregator(
            $facade,
            $this->emitter(),
            $passedTests,
            new CodeCoverage($this->createStub(Emitter::class)),
            $shouldStop,
            $this->createStub(Printer::class),
        );

        $parts = $this->parts();

        foreach ($parts as $part) {
            $this->assertNotNull($part->part());

            $aggregator->registerPart($part->index(), $part->part());
        }

        return [$aggregator, $parts];
    }

    private function emitter(): Emitter
    {
        $emitter = $this->createStub(Emitter::class);

        $emitter->method('testSuiteStarted')->willReturnCallback(
            function (TestSuiteValue $testSuite): void
            {
                $this->reported[] = $this->describe('suite started', $testSuite);
            },
        );

        $emitter->method('testSuiteFinished')->willReturnCallback(
            function (TestSuiteValue $testSuite): void
            {
                $this->reported[] = $this->describe('suite finished', $testSuite);
            },
        );

        $emitter->method('testErrored')->willReturnCallback(
            function (Test $test, Throwable $throwable): void
            {
                $this->reported[] = sprintf('errored: %s (%s)', $this->nameOf($test), $throwable->message());
            },
        );

        $emitter->method('testFailed')->willReturnCallback(
            function (Test $test, Throwable $throwable): void
            {
                $this->reported[] = sprintf('failed: %s (%s)', $this->nameOf($test), $throwable->message());
            },
        );

        $emitter->method('testSkipped')->willReturnCallback(
            function (Test $test, string $message): void
            {
                $this->reported[] = sprintf('skipped: %s (%s)', $this->nameOf($test), $message);
            },
        );

        $emitter->method('testFinished')->willReturnCallback(
            function (Test $test): void
            {
                $this->reported[] = 'finished: ' . $this->nameOf($test);
            },
        )->seal();

        return $emitter;
    }

    private function report(Event $event): void
    {
        if ($event instanceof TestSuiteStarted) {
            $this->reported[] = $this->describe('suite started', $event->testSuite());
        } elseif ($event instanceof TestSuiteFinished) {
            $this->reported[] = $this->describe('suite finished', $event->testSuite());
        } elseif ($event instanceof TestSuiteSkipped) {
            $this->reported[] = $this->describe('suite skipped', $event->testSuite());
        } elseif ($event instanceof BeforeFirstTestMethodErrored) {
            $this->reported[] = 'before first test errored';
        } elseif ($event instanceof PhpunitWarningTriggered) {
            $this->reported[] = 'warning';
        } elseif ($event instanceof Finished) {
            $this->reported[] = 'finished: ' . $this->nameOf($event->test());
        }
    }

    private function describe(string $what, TestSuiteValue $testSuite): string
    {
        return sprintf(
            '%s: %s (%d)',
            $what,
            str_replace('PHPUnit\TestFixture\ParallelDivisibility\\', '', $testSuite->name()),
            $testSuite->count(),
        );
    }

    private function nameOf(Test $test): string
    {
        $this->assertInstanceOf(TestMethod::class, $test);

        if (!$test->testData()->hasDataFromDataProvider()) {
            return $test->methodName();
        }

        return $test->methodName() . '#' . $test->testData()->dataFromDataProvider()->dataSetName();
    }

    /**
     * @return array{TestClassWorkUnit, TestClassWorkUnit, TestClassWorkUnit}
     */
    private function parts(): array
    {
        $emitter = $this->createStub(Emitter::class);
        $members = [];

        foreach (TestSuite::fromClassReflector(new ReflectionClass(DividedTest::class), $emitter) as $member) {
            $this->assertTrue($member instanceof TestCase || $member instanceof DataProviderTestSuite || $member instanceof IterativeTestSuite);

            $members[] = $member;
        }

        $parts = new TestClassDivider(
            new DefaultTestRunHistory(sys_get_temp_dir() . '/phpunit-divided-test-class-result-aggregator-test.cache'),
            $emitter,
            3,
        )->divide(new TestClassWorkUnit(0, DividedTest::class, $members));

        $this->assertCount(3, $parts);

        return [$parts[0], $parts[1], $parts[2]];
    }

    /**
     * The events that the worker that runs the part emits.
     */
    private function eventsOf(TestClassWorkUnit $part): EventCollection
    {
        $testSuite = $this->testSuiteOf($part);
        $events    = new EventCollection;

        $events->add(new TestSuiteStarted($this->telemetryInfo(), $testSuite));

        foreach ($part->tests() as $member) {
            if ($member instanceof TestCase) {
                $events->add(new Finished($this->telemetryInfo(), TestMethodBuilder::fromTestCase($member), 1));

                continue;
            }

            $events->add(new TestSuiteStarted($this->telemetryInfo(), TestSuiteBuilder::from($member)));

            foreach ($member as $test) {
                $this->assertInstanceOf(TestCase::class, $test);

                $events->add(new Finished($this->telemetryInfo(), TestMethodBuilder::fromTestCase($test), 1));
            }

            $events->add(new TestSuiteFinished($this->telemetryInfo(), TestSuiteBuilder::from($member)));
        }

        $events->add(new TestSuiteFinished($this->telemetryInfo(), $testSuite));

        return $events;
    }

    private function eventsOfPartWhoseTestsWereNotRun(TestClassWorkUnit $part, Event $reason): EventCollection
    {
        $events = new EventCollection;

        $events->add(new TestSuiteStarted($this->telemetryInfo(), $this->testSuiteOf($part)));
        $events->add($reason);
        $events->add(new TestSuiteFinished($this->telemetryInfo(), $this->testSuiteOf($part)));

        return $events;
    }

    private function testSuiteOf(TestClassWorkUnit $part): TestSuiteValue
    {
        $testSuite = TestSuite::forTestClass($part->className(), $this->createStub(Emitter::class));

        $testSuite->setTests($part->tests());

        return TestSuiteBuilder::from($testSuite);
    }

    private function beforeFirstTestMethodErrored(): BeforeFirstTestMethodErrored
    {
        return new BeforeFirstTestMethodErrored(
            $this->telemetryInfo(),
            DividedTest::class,
            new ClassMethod(DividedTest::class, 'setUpBeforeClass'),
            ThrowableBuilder::from(new RuntimeException('message')),
        );
    }

    private function beforeFirstTestMethodFailed(): BeforeFirstTestMethodFailed
    {
        return new BeforeFirstTestMethodFailed(
            $this->telemetryInfo(),
            DividedTest::class,
            new ClassMethod(DividedTest::class, 'setUpBeforeClass'),
            ThrowableBuilder::from(new RuntimeException('message')),
        );
    }

    private function testSuiteSkipped(TestClassWorkUnit $part): TestSuiteSkipped
    {
        return new TestSuiteSkipped($this->telemetryInfo(), $this->testSuiteOf($part), 'message');
    }

    private function completed(TestClassWorkUnit $unit, EventCollection $events, ?PassedTests $passedTests = null): CompletedWorkUnit
    {
        if ($passedTests === null) {
            $passedTests = new PassedTests;
        }

        return CompletedWorkUnit::fromEnvelope(
            $unit,
            'nonce' . serialize((object) ['codeCoverage' => null, 'events' => $events, 'passedTests' => $passedTests]),
            'nonce',
        );
    }

    private function telemetryInfo(): Info
    {
        $time    = HRTime::fromSecondsAndNanoseconds(0, 0);
        $elapsed = Duration::fromSecondsAndNanoseconds(0, 0);
        $memory  = MemoryUsage::fromBytes(0);
        $cpuTime = CpuTime::fromSecondsAndNanoseconds(0, 0);

        return new Info(
            new Snapshot(
                $time,
                $memory,
                $memory,
                new GarbageCollectorStatus(0, 0, 0, 0, 0.0, 0.0, 0.0, 0.0, false, false, false, 0),
                $cpuTime,
                $cpuTime,
                $cpuTime,
            ),
            $elapsed,
            $memory,
            $elapsed,
            $memory,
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
