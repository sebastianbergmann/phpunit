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
use function class_exists;
use function max;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\Reorderable;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ProcessIsolation;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Framework\TestSuiteIterator;
use PHPUnit\Runner\Filter\Factory;
use PHPUnit\Runner\Parallel\Divisibility;
use PHPUnit\Runner\Parallel\Exclusivity;
use PHPUnit\Runner\Parallel\WorkUnit;
use PHPUnit\Runner\Phpt\TestCase as PhptTestCase;

/**
 * Estimates how long running the tests will take from the durations that
 * previous test runs recorded for them.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class DurationEstimator
{
    private readonly TestRunHistory $testRunHistory;

    /**
     * The test selection is only applied to the test suite when it is run, so
     * it is applied here as it is then.
     */
    private readonly ?Factory $filter;
    private readonly ProcessIsolation $processIsolation;
    private readonly Exclusivity $exclusivity;
    private readonly Divisibility $divisibility;

    /**
     * @var positive-int
     */
    private readonly int $numberOfWorkers;

    /**
     * @var non-negative-int
     */
    private int $numberOfKnownTests = 0;

    /**
     * @var non-negative-int
     */
    private int $numberOfTestsNotRunBefore = 0;

    /**
     * The duration of the unit of work that takes the longest: the tests of a
     * test class, or a PHPT test, are run by a single worker. The tests of a
     * test class that is attributed with #[RunTestsInParallel] are divided
     * among the workers: only its longest test has to be run by a single one.
     */
    private float $durationOfLongestUnit = 0.0;

    /**
     * The duration of the longest test of the current test class, with all of
     * its repetitions or attempts.
     */
    private float $durationOfLongestTest = 0.0;

    /**
     * Tests that are run in a separate process are not run by a worker when
     * tests are run in parallel: all tests of their test class are run in the
     * main process.
     *
     * @var non-negative-int
     */
    private int $numberOfTestsInSeparateProcesses = 0;

    /**
     * The duration of the test classes that are run in the main process.
     */
    private float $durationInMainProcess = 0.0;

    /**
     * No other test is run while the tests of a test class are run that has a
     * test that must not be run in parallel.
     *
     * @var non-negative-int
     */
    private int $numberOfExclusiveTests = 0;

    /**
     * The duration of the test classes that are run alone.
     */
    private float $durationOfExclusiveTestClasses = 0.0;

    /**
     * @param positive-int $numberOfWorkers
     */
    public function __construct(TestRunHistory $testRunHistory, ?Factory $filter, ProcessIsolation $processIsolation, Exclusivity $exclusivity, Divisibility $divisibility, int $numberOfWorkers)
    {
        $this->testRunHistory   = $testRunHistory;
        $this->filter           = $filter;
        $this->processIsolation = $processIsolation;
        $this->exclusivity      = $exclusivity;
        $this->divisibility     = $divisibility;
        $this->numberOfWorkers  = $numberOfWorkers;
    }

    /**
     * Returns null when nothing is known about any of the tests that will be
     * run.
     */
    public function estimate(TestSuite $testSuite): ?DurationEstimate
    {
        $this->numberOfKnownTests               = 0;
        $this->numberOfTestsNotRunBefore        = 0;
        $this->durationOfLongestUnit            = 0.0;
        $this->durationOfLongestTest            = 0.0;
        $this->numberOfTestsInSeparateProcesses = 0;
        $this->durationInMainProcess            = 0.0;
        $this->numberOfExclusiveTests           = 0;
        $this->durationOfExclusiveTestClasses   = 0.0;

        $duration = $this->durationOfTestSuite($testSuite);

        if ($this->numberOfKnownTests === 0) {
            return null;
        }

        // Tests cannot be distributed perfectly, and a worker has to be
        // started before it can run tests: this is how long running the tests
        // in parallel takes at least. The test classes that are run in the
        // main process are run one after another, alongside the workers.
        // Nothing is run alongside the test classes that are run alone.
        if ($this->numberOfWorkers > 1) {
            $durationOfWorkers = $duration - $this->durationInMainProcess - $this->durationOfExclusiveTestClasses;

            $duration = $this->durationOfExclusiveTestClasses + max(
                $durationOfWorkers / $this->numberOfWorkers,
                $this->durationOfLongestUnit,
                $this->durationInMainProcess,
            );
        }

        return new DurationEstimate($duration, $this->numberOfTestsNotRunBefore);
    }

    private function durationOfTestSuite(TestSuite $testSuite): float
    {
        $iterator = new TestSuiteIterator($testSuite);

        if ($this->filter !== null) {
            $iterator = $this->filter->factory($iterator, $testSuite);
        }

        if ($testSuite->isForTestClass()) {
            $this->durationOfLongestTest = 0.0;
        }

        $duration                               = 0.0;
        $durationOfHookMethods                  = 0.0;
        $numberOfKnownTestsBefore               = $this->numberOfKnownTests;
        $numberOfTestsInSeparateProcessesBefore = $this->numberOfTestsInSeparateProcesses;
        $numberOfExclusiveTestsBefore           = $this->numberOfExclusiveTests;
        $durationOfLongestUnitBefore            = $this->durationOfLongestUnit;

        foreach ($iterator as $test) {
            if ($test instanceof TestSuite) {
                $duration += $this->durationOfTestSuite($test);

                continue;
            }

            $duration += $this->durationOfTest($test);
        }

        // what is recorded for a test class is only spent when at least one
        // of its tests is run
        if ($testSuite->isForTestClass() && $this->numberOfKnownTests > $numberOfKnownTestsBefore) {
            $durationOfHookMethods = $this->testRunHistory->time(TestRunHistoryId::fromTestClass($testSuite->name()));

            $duration += $durationOfHookMethods;
        }

        // a test class that is run alone is not one of the units that the
        // workers run at the same time, and neither are the repetitions and
        // the attempts of its tests
        if ($testSuite->isForTestClass() && $this->numberOfExclusiveTests > $numberOfExclusiveTestsBefore) {
            $this->durationOfExclusiveTestClasses += $duration;
            $this->durationOfLongestUnit = $durationOfLongestUnitBefore;

            return $duration;
        }

        if ($testSuite->isForTestClass() && $this->numberOfTestsInSeparateProcesses > $numberOfTestsInSeparateProcessesBefore) {
            $this->durationInMainProcess += $duration;
        } elseif ($testSuite->isForTestClass() && $this->isDivided($testSuite)) {
            // the tests of the test class are divided among the workers, each
            // of which calls the methods that are called before the first test
            // and after the last test
            $this->durationOfLongestUnit = max($durationOfLongestUnitBefore, $this->durationOfLongestTest + $durationOfHookMethods);

            return $duration;
        }

        // the repetitions and the attempts of a PHPT test are run one after
        // another, and so are the tests of a test class
        if ($testSuite->isForTestClass() || $testSuite instanceof IterativeTestSuite) {
            $this->durationOfLongestUnit = max($this->durationOfLongestUnit, $duration);
        }

        if ($testSuite instanceof IterativeTestSuite) {
            $this->durationOfLongestTest = max($this->durationOfLongestTest, $duration);
        }

        return $duration;
    }

    private function isDivided(TestSuite $testSuite): bool
    {
        if ($this->numberOfWorkers === 1) {
            return false;
        }

        $className = $testSuite->name();

        assert(class_exists($className));

        return $this->divisibility->isRequestedFor($className);
    }

    private function durationOfTest(Test $test): float
    {
        assert($test instanceof Reorderable);

        $duration = $this->recordedDuration(TestRunHistoryId::fromReorderable($test));

        if ($this->numberOfWorkers > 1 && $test instanceof TestCase) {
            if ($this->processIsolation->isRequestedFor($test)) {
                $this->numberOfTestsInSeparateProcesses++;
            }

            if ($this->exclusivity->isRequestedFor($test)) {
                $this->numberOfExclusiveTests++;
            }
        }

        if ($test instanceof PhptTestCase) {
            $this->durationOfLongestUnit = max($this->durationOfLongestUnit, $duration);
        }

        $this->durationOfLongestTest = max($this->durationOfLongestTest, $duration);

        return $duration;
    }

    private function recordedDuration(TestRunHistoryId $id): float
    {
        $status  = $this->testRunHistory->status($id);
        $hasTime = $this->testRunHistory->hasTime($id);

        if (!$hasTime && $status->isUnknown()) {
            $this->numberOfTestsNotRunBefore++;

            return 0.0;
        }

        $this->numberOfKnownTests++;

        // A test that was skipped when it was last run is likely to be skipped
        // again. The duration that may still be recorded for it was measured
        // when it was not skipped. No duration is recorded for a test that
        // ended before it was prepared.
        if (!$hasTime || $status->isSkipped()) {
            return 0.0;
        }

        $duration = $this->testRunHistory->time($id);

        if ($duration === 0.0) {
            return WorkUnit::DURATION_OF_A_TEST_RECORDED_AS_ZERO;
        }

        return $duration;
    }
}
