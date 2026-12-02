<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TimeLimit;

use const SIGALRM;
use function array_key_last;
use function array_pop;
use function assert;
use function ceil;
use function function_exists;
use function getmypid;
use function hrtime;
use function pcntl_alarm;
use function pcntl_async_signals;
use function pcntl_signal;
use function sprintf;
use PHPUnit\Event\Facade;

/**
 * Enforces the wall-clock time limit for the entire test run.
 *
 * The time limit is checked before a test is started and whenever a test has
 * finished: no test is started after the time limit was exceeded.
 *
 * When the pcntl extension is available, an alarm is additionally set for the
 * point in time at which the time limit is exceeded. Code that is run on
 * behalf of a test and that is running in the test runner's process at that
 * point in time, a test, a before-first-test method, an after-last-test
 * method, or a data provider, is aborted with an exception, so that code that
 * hangs cannot keep the test run from ending. Only the code that is running
 * when the time limit is exceeded is aborted: code that is run afterwards to
 * clean up, for instance an after-last-test method, is not.
 *
 * A child process, for instance one that runs a test in isolation, is given
 * the point in time at which the time limit is exceeded as its deadline and
 * is terminated when it is still running then.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class TimeLimitHandler
{
    /**
     * How long code that is run after the time limit was exceeded, for
     * instance to clean up, may take.
     */
    private const int GRACE_PERIOD_IN_SECONDS = 2;
    private static ?self $instance            = null;
    private readonly Facade $facade;

    /**
     * @var positive-int
     */
    private readonly int $timeLimit;
    private readonly int $deadline;
    private readonly false|int $pid;
    private readonly bool $canUseAlarm;

    /**
     * What is aborted when the time limit is exceeded: the innermost code
     * that is run on behalf of a test and that is running right now.
     *
     * @var list<non-empty-string>
     */
    private array $abortableCode = [];

    /**
     * Whether it was noticed that the time limit was exceeded. From then on,
     * nothing is aborted anymore.
     */
    private bool $limitReached = false;
    private bool $exceeded     = false;

    /**
     * @param positive-int $timeLimit
     */
    public static function init(Facade $facade, int $timeLimit): void
    {
        self::$instance = new self($facade, $timeLimit);

        self::$instance->setAlarm();
    }

    /**
     * Marks the beginning of a test that is run in the same process as the
     * test runner and that is aborted when the time limit is exceeded while
     * it is running.
     */
    public static function enterTest(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->enter('This test');
    }

    /**
     * Marks the beginning of a before-first-test method or an after-last-test
     * method that is aborted when the time limit is exceeded while it is
     * running.
     */
    public static function enterHookMethod(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->enter('This method');
    }

    /**
     * Marks the beginning of a data provider that is aborted when the time
     * limit is exceeded while it is running.
     */
    public static function enterDataProvider(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->enter('This data provider');
    }

    /**
     * Marks the end of the code whose beginning was marked last.
     */
    public static function leave(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->leaveAbortableCode();
    }

    /**
     * Emits the event for an exceeded time limit, once, when the time limit
     * was exceeded.
     */
    public static function check(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->checkTimeLimit();
    }

    /**
     * Whether the time limit is exceeded before the given number of seconds
     * has passed.
     */
    public static function isExceededWithin(int $seconds): bool
    {
        if (self::$instance === null) {
            return false;
        }

        return hrtime(true) + ($seconds * 1_000_000_000) >= self::$instance->deadline;
    }

    /**
     * The point in time, as returned by hrtime(true), at which a child process
     * that is started now has to be terminated when it is still running then,
     * or null when no time limit is configured.
     *
     * This is the point in time at which the time limit is exceeded. A child
     * process that is started after that, for instance to clean up after a
     * test, is given the grace period instead.
     */
    public static function deadlineForChildProcess(): ?int
    {
        if (self::$instance === null) {
            return null;
        }

        return self::$instance->childProcessDeadline();
    }

    /**
     * The exception a test is reported with when it was aborted because the
     * time limit for the test run was exceeded.
     */
    public static function exceptionForAbortedTest(): TimeLimitExceededException
    {
        assert(self::$instance !== null);

        return self::$instance->aborted('This test');
    }

    /**
     * @param positive-int $timeLimit
     */
    private function __construct(Facade $facade, int $timeLimit)
    {
        $this->facade      = $facade;
        $this->timeLimit   = $timeLimit;
        $this->deadline    = hrtime(true) + ($timeLimit * 1_000_000_000);
        $this->pid         = getmypid();
        $this->canUseAlarm = function_exists('pcntl_alarm') && function_exists('pcntl_signal') && function_exists('pcntl_async_signals');

        $this->facade->registerSubscribers(
            new TestFinishedSubscriber($this),
        );
    }

    public function checkTimeLimit(): void
    {
        if ($this->exceeded) {
            return;
        }

        if (!$this->limitReached && hrtime(true) < $this->deadline) {
            return;
        }

        $this->limitReached = true;
        $this->exceeded     = true;

        $this->facade->emitter()->testRunnerTimeLimitExceeded($this->timeLimit);
    }

    /**
     * @param non-empty-string $code
     */
    private function enter(string $code): void
    {
        $this->abortableCode[] = $code;

        $this->setAlarm();
    }

    private function leaveAbortableCode(): void
    {
        array_pop($this->abortableCode);

        // The alarm is set again and not cancelled: the time limit can also be
        // exceeded by code that is run between two tests
        $this->setAlarm();
    }

    /**
     * The alarm has to be set whenever code that is run on behalf of a test
     * is entered or left, and not only once: such code may have replaced the
     * handler for SIGALRM or the alarm itself, as the enforcement of the time
     * limit for a single test (--enforce-time-limit) does.
     */
    private function setAlarm(): void
    {
        if (!$this->canUseAlarm || $this->limitReached) {
            return;
        }

        // @codeCoverageIgnoreStart
        $remaining = $this->deadline - hrtime(true);

        if ($remaining <= 0) {
            $this->limitReached = true;

            return;
        }

        pcntl_signal(SIGALRM, $this->handleAlarm(...));
        pcntl_async_signals(true);
        pcntl_alarm((int) ceil($remaining / 1_000_000_000));
        // @codeCoverageIgnoreEnd
    }

    /**
     * @codeCoverageIgnore
     */
    private function handleAlarm(): void
    {
        // a process that was forked from the test runner's process, for
        // instance by a test, inherits the handler but not the time limit
        if (getmypid() !== $this->pid) {
            return;
        }

        if ($this->limitReached) {
            return;
        }

        // an alarm that was not set by this class
        if (hrtime(true) < $this->deadline) {
            $this->setAlarm();

            return;
        }

        $this->limitReached = true;

        $innermost = array_key_last($this->abortableCode);

        if ($innermost === null) {
            return;
        }

        throw $this->aborted($this->abortableCode[$innermost]);
    }

    private function childProcessDeadline(): int
    {
        if (hrtime(true) < $this->deadline) {
            return $this->deadline;
        }

        return $this->deadline + (self::GRACE_PERIOD_IN_SECONDS * 1_000_000_000);
    }

    /**
     * @param non-empty-string $code
     */
    private function aborted(string $code): TimeLimitExceededException
    {
        $unit = 'seconds';

        if ($this->timeLimit === 1) {
            $unit = 'second';
        }

        return new TimeLimitExceededException(
            sprintf(
                '%s was aborted because the time limit of %d %s for the test run was exceeded',
                $code,
                $this->timeLimit,
                $unit,
            ),
        );
    }
}
