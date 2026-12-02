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

    /**
     * @var ?Closure(non-empty-string): void
     */
    private static ?Closure $report = null;

    public static function setMessage(string $message): void
    {
        self::register();

        self::$message = $message;
    }

    public static function resetMessage(): void
    {
        self::$message = '';
    }

    /**
     * From now on, and until doNotReportPrematureEnd() is called, tests are
     * executed, and the end of the PHP process is a premature end also when
     * no test is running: when a method that is called before the first or
     * after the last test of a test class is running, for instance.
     *
     * The callable is passed the message that describes the premature end.
     * It prints this message and writes what records how the test run ended.
     *
     * @param Closure(non-empty-string): void $report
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

                if (self::$report !== null) {
                    $report = self::$report;

                    // the report must not be made again should it end the process
                    self::$report = null;

                    $report($message);
                } else {
                    print $message . PHP_EOL;
                }

                exit(2);
                // @codeCoverageIgnoreEnd
            },
        );
    }
}
