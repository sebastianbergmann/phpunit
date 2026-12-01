<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event\Test;

use function sprintf;
use PHPUnit\Event\Code;
use PHPUnit\Event\Event;
use PHPUnit\Event\Telemetry;

/**
 * A test was aborted because it ran for longer than its time limit.
 *
 * The test is also considered risky: this event exists so that the reason
 * can be recognized without interpreting the message of that event.
 *
 * @immutable
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TimeLimitExceeded implements Event
{
    private Telemetry\Info $telemetryInfo;
    private Code\Test $test;

    /**
     * @var positive-int
     */
    private int $timeLimit;

    /**
     * @param positive-int $timeLimit
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function __construct(Telemetry\Info $telemetryInfo, Code\Test $test, int $timeLimit)
    {
        $this->telemetryInfo = $telemetryInfo;
        $this->test          = $test;
        $this->timeLimit     = $timeLimit;
    }

    public function telemetryInfo(): Telemetry\Info
    {
        return $this->telemetryInfo;
    }

    public function test(): Code\Test
    {
        return $this->test;
    }

    /**
     * The time limit for the test in seconds.
     *
     * @return positive-int
     */
    public function timeLimit(): int
    {
        return $this->timeLimit;
    }

    /**
     * @return non-empty-string
     */
    public function asString(): string
    {
        $unit = 'seconds';

        if ($this->timeLimit === 1) {
            $unit = 'second';
        }

        return sprintf(
            'Test Exceeded Time Limit (%s, %d %s)',
            $this->test->id(),
            $this->timeLimit,
            $unit,
        );
    }
}
