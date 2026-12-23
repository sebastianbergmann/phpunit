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

use function assert;
use PHPUnit\Framework\DataProviderTestSuite;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\TestRunHistory\TestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;

/**
 * A unit of work that bundles all of the selected tests of a single test class,
 * kept together so that the class' shared fixtures (#[BeforeClass] /
 * #[AfterClass]) and intra-class ordering are preserved when the unit is run by
 * a single worker.
 *
 * The tests of a test class that is attributed with #[RunTestsInParallel] do
 * not have to be kept together. They are divided into several units, each of
 * which is a part of the test class (see TestClassDivider).
 *
 * A member of the unit is either a single test case or a suite that must
 * travel as one atomic member: an IterativeTestSuite, which aggregates the
 * repetitions of a repeated test method or the attempts of a retried test
 * method so that its repetition and retry orchestration runs inside the
 * worker, or a DataProviderTestSuite, which aggregates the tests of a data
 * provider method so that its event envelope is emitted inside the worker.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestClassWorkUnit implements WorkUnit
{
    /**
     * @var non-negative-int
     */
    private int $index;

    /**
     * @var class-string<TestCase>
     */
    private string $className;

    /**
     * @var list<DataProviderTestSuite|IterativeTestSuite|TestCase>
     */
    private array $tests;
    private ?TestClassPart $part;

    /**
     * @param non-negative-int                                        $index
     * @param class-string<TestCase>                                  $className
     * @param list<DataProviderTestSuite|IterativeTestSuite|TestCase> $tests
     * @param ?TestClassPart                                          $part      null when the unit is the whole of the test class
     */
    public function __construct(int $index, string $className, array $tests, ?TestClassPart $part = null)
    {
        $this->index     = $index;
        $this->className = $className;
        $this->tests     = $tests;
        $this->part      = $part;
    }

    /**
     * The same unit at another position in suite order: a test class that is
     * divided takes up as many positions as it has parts, and the units that
     * follow it have to make room for them.
     *
     * @param non-negative-int $index
     */
    public function withIndex(int $index): self
    {
        return new self($index, $this->className, $this->tests, $this->part);
    }

    /**
     * @return non-negative-int
     */
    public function index(): int
    {
        return $this->index;
    }

    /**
     * @return class-string<TestCase>
     */
    public function className(): string
    {
        return $this->className;
    }

    /**
     * @return list<DataProviderTestSuite|IterativeTestSuite|TestCase>
     */
    public function tests(): array
    {
        return $this->tests;
    }

    /**
     * What makes this unit a part of a test class whose tests are divided
     * among workers, null when the unit is the whole of the test class.
     */
    public function part(): ?TestClassPart
    {
        return $this->part;
    }

    public function name(): string
    {
        return $this->className;
    }

    public function duration(TestRunHistory $testRunHistory): float
    {
        $duration = 0.0;

        foreach ($this->tests as $test) {
            $duration += $this->durationOf($test, $testRunHistory);
        }

        return $duration;
    }

    /**
     * The estimated duration of one member of the unit, with the members of an
     * aggregating suite — the tests of a data provider method, the attempts
     * of a retried test method, the repetitions of a repeated test method —
     * summed up recursively.
     *
     * What a previous run recorded for a test is the estimate whenever it is
     * available, even when it is 0.0: that is a duration of less than half a
     * millisecond, not an unknown one (see WorkUnit). For a test that has not
     * run before — a new test, a new data set, or every test of a run without
     * a result cache — the size the test declares takes its place: #[Small],
     * #[Medium], and #[Large] promise that the test stays within the time
     * limit of its size, which makes that limit the one upper bound of its
     * duration that the test itself provides. The estimate is only ever
     * compared with the estimates of the other units, so an upper bound that
     * is an order of magnitude apart per size is exactly what the cost order
     * needs: it puts the large tests first.
     *
     * A test that declares no size contributes nothing, as it did before sizes
     * were consulted here. A unit made up of such tests alone is estimated at
     * 0.0, which is what the scheduler dispatches before everything else (see
     * Scheduler).
     */
    private function durationOf(Test $test, TestRunHistory $testRunHistory): float
    {
        if ($test instanceof TestCase) {
            $id = TestRunHistoryId::fromReorderable($test);

            if (!$testRunHistory->hasTime($id)) {
                return $this->estimateFromDeclaredSizeOf($test);
            }

            $duration = $testRunHistory->time($id);

            if ($duration === 0.0) {
                return self::DURATION_OF_A_TEST_RECORDED_AS_ZERO;
            }

            return $duration;
        }

        assert($test instanceof TestSuite);

        $duration = 0.0;

        // The suite is iterated, not asked for its tests: iterating applies
        // the filter that test selection (--filter, --group, …) injected into
        // it, so that the estimate covers the tests the unit will actually run
        // and the scheduler orders the units by what they cost.
        foreach ($test as $aggregated) {
            $duration += $this->durationOf($aggregated, $testRunHistory);
        }

        return $duration;
    }

    /**
     * The time limit of the size the test declares, in seconds, and 0.0 when it
     * declares none. These are the limits PHPUnit's own defaults enforce for
     * #[Small], #[Medium], and #[Large]; they are used here as an estimate, not
     * enforced, so a configuration that raises or lowers them does not change
     * the dispatch order.
     */
    private function estimateFromDeclaredSizeOf(TestCase $test): float
    {
        $size = $test->size();

        if ($size->isSmall()) {
            return 1.0;
        }

        if ($size->isMedium()) {
            return 10.0;
        }

        if ($size->isLarge()) {
            return 60.0;
        }

        return 0.0;
    }
}
