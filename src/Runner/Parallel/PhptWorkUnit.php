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

use function range;
use PHPUnit\Runner\Phpt\TestCase as PhptTestCase;
use PHPUnit\Runner\TestRunHistory\TestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;

/**
 * A unit of work for a single PHPT test, identified by the path of its .phpt
 * file. A PHPT test is not a PHPUnit\Framework\TestCase and carries no test
 * data, so the worker reconstructs it from nothing more than this file path.
 *
 * A repeated or retried PHPT test is one unit as well: its repetitions and its
 * attempts must run one after another and are orchestrated by the suite that
 * aggregates them, which the unit carries the shape of so that the runner can
 * reconstruct that suite.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class PhptWorkUnit implements WorkUnit
{
    /**
     * @var non-negative-int
     */
    private int $index;

    /**
     * @var non-empty-string
     */
    private string $file;

    /**
     * @var list<non-empty-string>
     */
    private array $conflicts;

    /**
     * @var positive-int
     */
    private int $numberOfRuns;

    /**
     * @var positive-int
     */
    private int $maxAttempts;

    /**
     * @var non-empty-list<positive-int>
     */
    private array $repetitions;

    /**
     * @param non-negative-int       $index
     * @param non-empty-string       $file
     * @param list<non-empty-string> $conflicts
     * @param positive-int           $numberOfRuns
     * @param positive-int           $maxAttempts
     * @param list<positive-int>     $repetitions
     */
    public function __construct(int $index, string $file, array $conflicts = [], int $numberOfRuns = 1, int $maxAttempts = 1, array $repetitions = [])
    {
        if ($repetitions === []) {
            $repetitions = range(1, $numberOfRuns);
        }

        $this->index        = $index;
        $this->file         = $file;
        $this->conflicts    = $conflicts;
        $this->numberOfRuns = $numberOfRuns;
        $this->maxAttempts  = $maxAttempts;
        $this->repetitions  = $repetitions;
    }

    /**
     * The same unit at another position in suite order (see
     * TestClassWorkUnit::withIndex()).
     *
     * @param non-negative-int $index
     */
    public function withIndex(int $index): self
    {
        return new self(
            $index,
            $this->file,
            $this->conflicts,
            $this->numberOfRuns,
            $this->maxAttempts,
            $this->repetitions,
        );
    }

    /**
     * How often the test is run in a row, each run reported on its own; more
     * than once when --repeat was used.
     *
     * @return positive-int
     */
    public function numberOfRuns(): int
    {
        return $this->numberOfRuns;
    }

    /**
     * The repetitions of a repeated test that are to be run: all of them,
     * unless test selection, such as with --run-test-id, picked only some.
     *
     * @return non-empty-list<positive-int>
     */
    public function repetitions(): array
    {
        return $this->repetitions;
    }

    /**
     * How often the test may be attempted before a failure is reported as its
     * result; more than once when --retry was used.
     *
     * @return positive-int
     */
    public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /**
     * @return non-negative-int
     */
    public function index(): int
    {
        return $this->index;
    }

    /**
     * @return non-empty-string
     */
    public function file(): string
    {
        return $this->file;
    }

    /**
     * The conflict keys declared by the test's --CONFLICTS-- section. While a
     * test that conflicts with key K is running, no other test that conflicts
     * with K may run. The reserved key "all" conflicts with every other test,
     * so a test that declares it runs on its own.
     *
     * @return list<non-empty-string>
     */
    public function conflicts(): array
    {
        return $this->conflicts;
    }

    /**
     * @return non-empty-string
     */
    public function name(): string
    {
        return $this->file;
    }

    public function duration(TestRunHistory $testRunHistory): float
    {
        $id = TestRunHistoryId::fromReorderable(new PhptTestCase($this->file));

        if (!$testRunHistory->hasTime($id)) {
            return 0.0;
        }

        $duration = $testRunHistory->time($id);

        if ($duration === 0.0) {
            return self::DURATION_OF_A_TEST_RECORDED_AS_ZERO;
        }

        return $duration;
    }
}
