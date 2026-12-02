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

use const PHP_EOL;
use const SIGALRM;
use function array_key_last;
use function array_pop;
use function assert;
use function ceil;
use function function_exists;
use function getmypid;
use function hrtime;
use function ob_end_clean;
use function ob_get_level;
use function pcntl_alarm;
use function pcntl_async_signals;
use function pcntl_signal;
use function sprintf;
use function trim;
use Closure;
use PHPUnit\Event\EventsAreNotBeingCollectedException;
use PHPUnit\Event\Facade;
use PHPUnit\Runner\ShutdownHandler;
use PHPUnit\Util\Filter;
use Throwable;

/**
 * Enforces the wall-clock time limit for the entire test run.
 *
 * The time limit is checked before a test is started and whenever a test has
 * finished: no test is started after the time limit was exceeded.
 *
 * An alarm is additionally set for the point in time at which the time limit
 * is exceeded. This requires the pcntl extension: a time limit for the test
 * run can only be configured when canBeEnforced() returns true. Code that is run on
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
 * Code that is not aborted, or that does not let itself be aborted because it
 * catches the exception, must not keep the test run from ending either: when
 * the execution of the tests has not ended when the grace period that follows
 * the exceeded time limit is over, the test run is stopped right where it is.
 *
 * All of this requires that the test runner's process executes PHP code. A
 * watchdog process takes care of the cases in which it does not.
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

    private const int SHELL_EXIT_CODE = 124;
    private static ?self $instance    = null;
    private readonly Facade $facade;

    /**
     * @var positive-int
     */
    private readonly int $timeLimit;
    private readonly int $deadline;
    private readonly false|int $pid;

    /**
     * What is aborted when the time limit is exceeded: the innermost code
     * that is run on behalf of a test and that is running right now. A test
     * comes with a callable that reports it when the test run is stopped
     * while the test is running. An example of a property is also aborted,
     * once, when it is run after the time limit was exceeded.
     *
     * @var list<array{0: non-empty-string, 1: ?Closure(TimeLimitExceededException): void, 2: bool}>
     */
    private array $abortableCode = [];

    /**
     * Whether it was noticed that the time limit was exceeded. From then on,
     * nothing is aborted anymore.
     */
    private bool $limitReached = false;
    private bool $exceeded     = false;

    /**
     * The point in time, as returned by hrtime(true), at which the test run
     * is stopped when the execution of the tests has not ended by then.
     */
    private int $pointOfNoReturn = 0;
    private bool $ended          = false;

    /**
     * @var ?Closure(non-empty-string): never
     */
    private ?Closure $stop      = null;
    private ?Watchdog $watchdog = null;

    /**
     * Whether code that is running when the time limit is exceeded can be
     * aborted, which requires functions of the pcntl extension. Without
     * them, a test that hangs would keep the test run from ending when its
     * time limit is exceeded: such a time limit is not a limit.
     */
    public static function canBeEnforced(): bool
    {
        return function_exists('pcntl_alarm') &&
               function_exists('pcntl_signal') &&
               function_exists('pcntl_async_signals');
    }

    /**
     * Must only be called when canBeEnforced() returns true.
     *
     * @param positive-int $timeLimit
     */
    public static function init(Facade $facade, int $timeLimit): void
    {
        self::$instance = new self($facade, $timeLimit);

        self::$instance->watchdog = Watchdog::start($timeLimit, self::GRACE_PERIOD_IN_SECONDS);

        self::$instance->setAlarm();
    }

    /**
     * Whether a time limit for the test run is configured.
     */
    public static function isActive(): bool
    {
        return self::$instance !== null;
    }

    /**
     * Marks the beginning of a test that is run in the same process as the
     * test runner and that is aborted when the time limit is exceeded while
     * it is running.
     *
     * The callable, when there is one, is called when the test run is stopped
     * while the test is running, because it did not end after the time limit
     * was exceeded. It is passed the exception to report the test with.
     *
     * @param ?Closure(TimeLimitExceededException): void $reportWhenTestRunIsStopped
     */
    public static function enterTest(?Closure $reportWhenTestRunIsStopped = null): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->enter('This test', $reportWhenTestRunIsStopped, false);
    }

    /**
     * Marks the beginning of an example of a property that is run in the same
     * process as the test runner and that is aborted when the time limit is
     * exceeded while it is running.
     *
     * Unlike code that is run to clean up, an example is also aborted when it
     * is run after the time limit was exceeded: the counterexample of a
     * property that was falsified before the time limit was exceeded is
     * replayed after that so that the property can be reported with it.
     */
    public static function enterExampleOfProperty(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->enter('This test', null, true);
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

        self::$instance->enter('This method', null, false);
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

        self::$instance->enter('This data provider', null, false);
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
     * Configures how the test run is stopped when it does not end by itself
     * after the time limit was exceeded. The callable is passed the reason
     * why the test run is stopped and has to end the process.
     *
     * @param Closure(non-empty-string): never $stop
     */
    public static function stopTestRunUsing(Closure $stop): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->stop = $stop;
    }

    /**
     * Marks the end of what the time limit applies to: bootstrapping, loading
     * the tests, and running them. What the test runner does after that, for
     * instance generating a code coverage report, is not stopped.
     */
    public static function executionOfTestsHasEnded(): void
    {
        if (self::$instance === null) {
            return;
        }

        self::$instance->end();
    }

    /**
     * Emits the event for an exceeded time limit, once, when the time limit
     * was exceeded. The time limit can no longer be exceeded once the
     * execution of the tests has ended.
     */
    public static function check(): void
    {
        if (self::$instance === null || self::$instance->ended) {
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
     * Whether the deadline of the test run has passed.
     *
     * This is needed by code that runs tests while their events are collected
     * rather than dispatched, such as the examples of a property, because the
     * deadline is otherwise only checked when a test has finished.
     */
    public static function deadlineReached(): bool
    {
        if (self::$instance === null) {
            return false;
        }

        return self::$instance->limitReached || hrtime(true) >= self::$instance->deadline;
    }

    /**
     * Whether a time limit is configured for the test run and its deadline
     * has passed.
     *
     * The parallel test runner checks this while it waits for its worker
     * processes, rather than only when a test finishes: the tests that a
     * worker process runs are not stopped by the alarm of this process, and
     * their results arrive in suite order, if at all.
     */
    public static function deadlineHasPassed(): bool
    {
        if (self::$instance === null) {
            return false;
        }

        return hrtime(true) >= self::$instance->deadline;
    }

    /**
     * Emits the event that tells the test runner that the time limit for the
     * test run was exceeded, unless it has already been emitted.
     */
    public static function timeLimitExceeded(): void
    {
        self::$instance?->exceed();
    }

    /**
     * The message that a test is aborted with when the time limit for the
     * test run is exceeded while the test runs.
     *
     * @return non-empty-string
     */
    public static function messageForAbortedTest(): string
    {
        assert(self::$instance !== null);

        return self::$instance->messageForAborted('This test');
    }

    /**
     * @param positive-int $timeLimit
     */
    private function __construct(Facade $facade, int $timeLimit)
    {
        $this->facade    = $facade;
        $this->timeLimit = $timeLimit;
        $this->deadline  = hrtime(true) + ($timeLimit * 1_000_000_000);
        $this->pid       = getmypid();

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

        $this->exceed();
    }

    private function exceed(): void
    {
        if ($this->exceeded) {
            return;
        }

        $this->exceeded = true;

        $this->limitWasReached();

        $this->facade->emitter()->testRunnerTimeLimitExceeded($this->timeLimit);
    }

    /**
     * @param non-empty-string                           $code
     * @param ?Closure(TimeLimitExceededException): void $reportWhenTestRunIsStopped
     */
    private function enter(string $code, ?Closure $reportWhenTestRunIsStopped, bool $abortWhenRunAfterTimeLimitWasExceeded): void
    {
        $this->abortableCode[] = [$code, $reportWhenTestRunIsStopped, $abortWhenRunAfterTimeLimitWasExceeded];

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
        if ($this->ended) {
            return;
        }

        // @codeCoverageIgnoreStart
        if (!$this->limitReached && hrtime(true) >= $this->deadline) {
            $this->limitWasReached();

            return;
        }

        $pointInTime = $this->deadline;

        if ($this->limitReached) {
            $pointInTime = $this->pointOfNoReturn;
        }

        $seconds = (int) ceil(($pointInTime - hrtime(true)) / 1_000_000_000);

        if ($seconds < 1) {
            $seconds = 1;
        }

        // an example of a property that is run after the time limit was
        // exceeded is aborted as soon as that is possible
        if ($this->limitReached && $this->exampleOfPropertyIsRunning()) {
            $seconds = 1;
        }

        pcntl_signal(SIGALRM, $this->handleAlarm(...));
        pcntl_async_signals(true);
        pcntl_alarm($seconds);
        // @codeCoverageIgnoreEnd
    }

    /**
     * From now on, nothing is aborted anymore and the grace period begins.
     */
    private function limitWasReached(): void
    {
        if ($this->limitReached) {
            return;
        }

        $this->limitReached    = true;
        $this->pointOfNoReturn = hrtime(true) + (self::GRACE_PERIOD_IN_SECONDS * 1_000_000_000);

        if ($this->watchdog !== null) {
            $this->watchdog->testRunnerNoticedThatTimeLimitWasExceeded();
        }

        $this->setAlarm();
    }

    private function end(): void
    {
        $this->ended = true;

        if ($this->watchdog !== null) {
            $this->watchdog->stop();
        }

        // @codeCoverageIgnoreStart
        pcntl_alarm(0);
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

        if ($this->ended) {
            return;
        }

        if ($this->limitReached) {
            if (hrtime(true) >= $this->pointOfNoReturn) {
                $this->stopTestRun();
            }

            $innermost = array_key_last($this->abortableCode);

            if ($innermost === null || !$this->abortableCode[$innermost][2]) {
                $this->setAlarm();

                return;
            }

            $code = $this->abortableCode[$innermost][0];

            // an example of a property that does not let itself be aborted
            // is not aborted again: the test run is stopped when it does
            // not end
            $this->abortableCode[$innermost][2] = false;

            $this->setAlarm();

            throw $this->aborted($code);
        }

        // an alarm that was not set by this class
        if (hrtime(true) < $this->deadline) {
            $this->setAlarm();

            return;
        }

        $this->limitWasReached();

        $innermost = array_key_last($this->abortableCode);

        if ($innermost === null) {
            return;
        }

        $this->abortableCode[$innermost][2] = false;

        throw $this->aborted($this->abortableCode[$innermost][0]);
    }

    /**
     * Whether the innermost code that is running right now is an example of
     * a property that has not been aborted yet.
     */
    private function exampleOfPropertyIsRunning(): bool
    {
        $innermost = array_key_last($this->abortableCode);

        if ($innermost === null) {
            return false;
        }

        return $this->abortableCode[$innermost][2];
    }

    /**
     * @codeCoverageIgnore
     */
    private function stopTestRun(): never
    {
        $this->end();

        // a test run that is stopped is not a test run that ended prematurely
        ShutdownHandler::doNotReportPrematureEnd();

        // output that the code that is stopped has printed must not be
        // flushed after the result of the test run when the process ends
        $level = ob_get_level();

        while ($level > 0) {
            @ob_end_clean();

            $previousLevel = $level;
            $level         = ob_get_level();

            if ($level >= $previousLevel) {
                break;
            }
        }

        // the events of code that is stopped while its events are collected
        // and not dispatched, those of an example of a property, are discarded:
        // the events that report that the test run was stopped have to be
        // dispatched
        try {
            $this->facade->stopCollectingEvents();
        } catch (EventsAreNotBeingCollectedException) {
            // events are dispatched
        }

        $message = $this->reasonForStoppingTestRun($this->reportTestThatIsRunning());

        try {
            $this->checkTimeLimit();

            if ($this->stop !== null) {
                ($this->stop)($message);
            }
        } catch (Throwable) {
            // the process is ended below
        }

        print $message . PHP_EOL;

        exit(self::SHELL_EXIT_CODE);
    }

    /**
     * Reports the test that is running, when there is one that can be
     * reported, with where it was when the test run was stopped.
     *
     * @codeCoverageIgnore
     */
    private function reportTestThatIsRunning(): bool
    {
        $reported = false;

        foreach ($this->abortableCode as $abortableCode) {
            if ($abortableCode[1] === null) {
                continue;
            }

            try {
                $abortableCode[1]($this->aborted($abortableCode[0]));

                $reported = true;
            } catch (Throwable) {
                // the test run is stopped no matter what
            }
        }

        return $reported;
    }

    /**
     * @codeCoverageIgnore
     *
     * @return non-empty-string
     */
    private function reasonForStoppingTestRun(bool $testWasReported): string
    {
        $unitForTimeLimit = 'seconds';

        if ($this->timeLimit === 1) {
            $unitForTimeLimit = 'second';
        }

        $message = sprintf(
            'The test run did not end within %d seconds after the time limit of %d %s for the test run was exceeded and was stopped',
            self::GRACE_PERIOD_IN_SECONDS,
            $this->timeLimit,
            $unitForTimeLimit,
        );

        // the test that was running is reported with where it was
        if ($testWasReported) {
            return $message;
        }

        $stackTrace = trim(
            Filter::stackTraceFromThrowableAsString(
                new TimeLimitExceededException($message),
            ),
        );

        if ($stackTrace === '') {
            return $message;
        }

        return $message . ' while this code was running:' . "\n\n" . $stackTrace;
    }

    private function childProcessDeadline(): int
    {
        if (hrtime(true) < $this->deadline) {
            return $this->deadline;
        }

        $this->limitWasReached();

        return $this->pointOfNoReturn;
    }

    /**
     * @param non-empty-string $code
     */
    private function aborted(string $code): TimeLimitExceededException
    {
        return new TimeLimitExceededException($this->messageForAborted($code));
    }

    /**
     * @param non-empty-string $code
     *
     * @return non-empty-string
     */
    private function messageForAborted(string $code): string
    {
        $unit = 'seconds';

        if ($this->timeLimit === 1) {
            $unit = 'second';
        }

        return sprintf(
            '%s was aborted because the time limit of %d %s for the test run was exceeded',
            $code,
            $this->timeLimit,
            $unit,
        );
    }
}
