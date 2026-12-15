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

use function intdiv;
use function round;
use function sprintf;

/**
 * How long running the tests is estimated to take.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class DurationEstimate
{
    private float $seconds;

    /**
     * @var non-negative-int
     */
    private int $numberOfTestsNotRunBefore;

    /**
     * @param non-negative-int $numberOfTestsNotRunBefore
     */
    public function __construct(float $seconds, int $numberOfTestsNotRunBefore)
    {
        $this->seconds                   = $seconds;
        $this->numberOfTestsNotRunBefore = $numberOfTestsNotRunBefore;
    }

    public function seconds(): float
    {
        return $this->seconds;
    }

    /**
     * The number of tests that the estimate does not account for because
     * nothing is known about them.
     *
     * @return non-negative-int
     */
    public function numberOfTestsNotRunBefore(): int
    {
        return $this->numberOfTestsNotRunBefore;
    }

    /**
     * @return non-empty-string
     */
    public function asString(): string
    {
        if ($this->numberOfTestsNotRunBefore === 0) {
            return $this->durationAsString();
        }

        if ($this->numberOfTestsNotRunBefore === 1) {
            return $this->durationAsString() . ' (1 test has not been run before)';
        }

        return sprintf(
            '%s (%d tests have not been run before)',
            $this->durationAsString(),
            $this->numberOfTestsNotRunBefore,
        );
    }

    /**
     * The duration is rounded, and is the coarser the longer it is, so that
     * it does not look more precise than an estimate can be.
     *
     * @return non-empty-string
     */
    private function durationAsString(): string
    {
        if ($this->seconds < 1.0) {
            return 'less than a second';
        }

        $seconds = (int) round($this->seconds);

        if ($seconds < 120) {
            return 'about ' . $this->quantity($seconds, 'second');
        }

        $minutes = (int) round($this->seconds / 60);

        if ($minutes < 120) {
            return 'about ' . $this->quantity($minutes, 'minute');
        }

        $hours   = intdiv($minutes, 60);
        $minutes = $minutes % 60;

        if ($minutes === 0) {
            return 'about ' . $this->quantity($hours, 'hour');
        }

        return 'about ' . $this->quantity($hours, 'hour') . ' ' . $this->quantity($minutes, 'minute');
    }

    /**
     * @param non-empty-string $unit
     *
     * @return non-empty-string
     */
    private function quantity(int $number, string $unit): string
    {
        if ($number === 1) {
            return '1 ' . $unit;
        }

        return $number . ' ' . $unit . 's';
    }
}
