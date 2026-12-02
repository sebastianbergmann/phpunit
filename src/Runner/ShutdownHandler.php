<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use const PHP_EOL;
use function getmypid;
use function register_shutdown_function;
use function rtrim;
use function str_repeat;
use Closure;
use PHPUnit\Event\Code\Test;
use PHPUnit\Runner\Receipt\Status;
use Throwable;

/**
 * Takes care of a PHP process that ends although the test runner did not end
 * it: because a test calls exit(), for instance, or because PHP raises an
 * error that ends the process.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class ShutdownHandler
{
    private const int RESERVED_MEMORY_IN_BYTES = 1048576;
    private static bool $registered            = false;
    private static string $message             = '';
    private static ?Test $test                 = null;

    /**
     * @var ?Closure(Status, non-empty-string, ?Throwable, ?Test, ?Closure(bool): iterable<string>): bool
     */
    private static ?Closure $report = null;

    /**
     * @var ?Closure(bool): iterable<string>
     */
    private static ?Closure $details = null;

    /**
     * @param ?Closure(bool): iterable<string> $details returns what describes the end of the PHP process in detail, which is only worked out when the PHP process ends prematurely, in parts, and is passed whether code of the project may be called to work it out: when it is printed after the message, each part is printed, after an empty line, before the next one is worked out, so that it is printed even when working out the next one ends the process
     * @param ?Test                            $test    the test that is running, when the message is about one: the events of a property are only emitted once it has been checked, so this is the only thing that names it when the PHP process ends while it is checked
     */
    public static function setMessage(string $message, ?Closure $details = null, ?Test $test = null): void
    {
        self::register();

        self::$message = $message;
        self::$details = $details;
        self::$test    = $test;
    }

    public static function resetMessage(): void
    {
        self::$message = '';
        self::$details = null;
        self::$test    = null;
    }

    /**
     * From now on, and until doNotReportPrematureEnd() is called, tests are
     * executed, and the end of the PHP process is a premature end also when
     * no test is running: when a method that is called before the first or
     * after the last test of a test class is running, for instance.
     *
     * The callable is passed how the test run ended, the message that
     * describes this, the throwable that made the test runner crash, if
     * that is how the test run ended, the test that was running, if the
     * message is about one, and what describes the end of the PHP process in
     * detail, if there is such a description. It prints the message and
     * writes what records how the test run ended.
     *
     * It returns whether the details are part of what it printed, or must
     * not be printed at all. When they are not, they are printed after the
     * callable has returned: something that is printed after the message may
     * be worked out by code of the project, which can end the PHP process as
     * well, while what the callable prints and writes must be complete.
     *
     * @param Closure(Status, non-empty-string, ?Throwable, ?Test, ?Closure(bool): iterable<string>): bool $report
     */
    public static function reportPrematureEndUsing(Closure $report): void
    {
        self::register();

        self::$report = $report;
    }

    /**
     * Must be called before the test runner ends the PHP process while tests
     * are executed, and when the tests have been executed.
     */
    public static function doNotReportPrematureEnd(): void
    {
        self::$report  = null;
        self::$message = '';
    }

    /**
     * Reports a test run that does not reach its end for a reason that the
     * test runner knows, because it is about to end the PHP process itself:
     * it crashed, or a second signal ended the test run at once.
     *
     * Nothing is reported by this class when the PHP process ends after that.
     *
     * @param non-empty-string $message
     *
     * @return bool false when there is nothing to report with: the test run has not begun, or it has reached its end
     */
    public static function report(Status $status, string $message, ?Throwable $throwable): bool
    {
        $report = self::$report;

        self::doNotReportPrematureEnd();

        if ($report === null) {
            return false;
        }

        $report($status, $message, $throwable, null, null);

        return true;
    }

    private static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        $pid              = getmypid();

        // memory that is given back when the PHP process ends, so that there
        // is memory to report the premature end with when the process ends
        // because the memory limit was exhausted
        $reservedMemory = str_repeat('x', self::RESERVED_MEMORY_IN_BYTES);

        register_shutdown_function(
            static function () use ($pid, &$reservedMemory): void
            {
                // This runs during PHP's shutdown sequence, after code coverage
                // data has been collected; it is covered by end-to-end tests
                // @codeCoverageIgnoreStart
                $reservedMemory = '';

                $message = rtrim(self::$message);

                if ($message === '' && self::$report !== null) {
                    $message = 'Fatal error: Premature end of PHP process.';
                }

                if ($message === '' || $pid !== getmypid()) {
                    return;
                }

                $detailsMustBePrinted = true;

                if (self::$report !== null) {
                    $report = self::$report;

                    // the report must not be made again should it end the process
                    self::$report = null;

                    if ($report(Status::EndedPrematurely, $message, null, self::$test, self::$details)) {
                        $detailsMustBePrinted = false;
                    }
                } else {
                    print $message . PHP_EOL;
                }

                if (self::$details !== null && $detailsMustBePrinted) {
                    try {
                        foreach ((self::$details)(true) as $details) {
                            $details = rtrim($details);

                            if ($details !== '') {
                                print "\n" . $details . "\n";
                            }
                        }
                    } catch (Throwable) {
                        // the details that were worked out before have been
                        // printed
                    }
                }

                exit(2);
                // @codeCoverageIgnoreEnd
            },
        );
    }
}
