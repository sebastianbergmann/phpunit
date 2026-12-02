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

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use const PHP_SAPI;
use function fclose;
use function function_exists;
use function fwrite;
use function getmypid;
use function is_resource;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function register_shutdown_function;
use function sprintf;

/**
 * A process that watches over the test runner's process and makes sure that
 * the time limit for the test run is a limit the test runner cannot exceed
 * for long, no matter what the test runner's process is doing.
 *
 * The test runner's process cannot do this for itself. It notices that the
 * time limit was exceeded when it is sent a signal, and the handler for that
 * signal is only called between two instructions of PHP code. It is not
 * called while the process waits for something that is not PHP code to end:
 * a process that was started using exec() or that is waited for using
 * proc_close(), for instance. It is not called at all when the pcntl
 * extension is not available.
 *
 * The watchdog therefore does two things:
 *
 * - When the test runner's process has not noticed that the time limit was
 *   exceeded one second after that was the case, the processes that the
 *   test runner's process started, and the processes started by those, are
 *   terminated. What the test runner's process waits for then ends, and it
 *   notices that the time limit was exceeded.
 *
 * - When the test runner's process still exists after the time that it is
 *   given to end the test run by itself, it is terminated, together with
 *   the processes that it started. Such a test run has no result.
 *
 * The watchdog is only available where processes can be found and terminated
 * using means that do not depend on the operating system's flavour: not on
 * Windows.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @codeCoverageIgnore
 */
final class Watchdog
{
    /**
     * The code of the watchdog process. It is passed to the PHP binary using
     * the -r option, and not using the standard input, because the standard
     * input is how the watchdog process notices that the test runner's
     * process no longer exists. It is not kept in a file of its own because
     * such a file cannot be executed when PHPUnit is used from a PHAR.
     *
     * The arguments are the ID of the test runner's process, the number of
     * seconds after which the processes started by the test runner's process
     * are terminated, the number of seconds after which the test runner's
     * process is terminated, and the message that is printed in that case.
     */
    private const string CODE = <<<'EOT'
$testRunner = (int) $argv[1];
$unblockAt  = hrtime(true) + (int) ((float) $argv[2] * 1_000_000_000);
$killAt     = hrtime(true) + (int) ((float) $argv[3] * 1_000_000_000);
$message    = $argv[4];
$noticed    = false;
$unblocked  = false;

if (!function_exists('posix_getppid') || !function_exists('posix_kill')) {
    exit(0);
}

$descendants = static function () use ($testRunner): array
{
    $parents = [];

    if (is_dir('/proc/self')) {
        foreach (glob('/proc/[0-9]*/stat') as $file) {
            $stat = @file_get_contents($file);

            if ($stat === false) {
                continue;
            }

            // the name of the command is enclosed in parentheses and may itself contain parentheses and spaces
            $end = strrpos($stat, ')');

            if ($end === false) {
                continue;
            }

            $fields = explode(' ', trim(substr($stat, $end + 1)));

            if (!isset($fields[1])) {
                continue;
            }

            $parents[(int) $stat] = (int) $fields[1];
        }
    } else {
        $lines = [];

        @exec('ps -A -o pid= -o ppid= 2>/dev/null', $lines);

        foreach ($lines as $line) {
            $fields = preg_split('/\s+/', trim($line));

            if ($fields === false || !isset($fields[1])) {
                continue;
            }

            $parents[(int) $fields[0]] = (int) $fields[1];
        }
    }

    $descendants = [];
    $queue       = [$testRunner];

    while ($queue !== []) {
        $current = array_pop($queue);

        foreach ($parents as $process => $parent) {
            if ($parent !== $current || $process === getmypid() || isset($descendants[$process])) {
                continue;
            }

            $descendants[$process] = true;
            $queue[]               = $process;
        }
    }

    return array_keys($descendants);
};

stream_set_blocking(STDIN, false);

while (true) {
    // the test runner's process no longer exists: this process has a new parent
    if (posix_getppid() !== $testRunner) {
        exit(0);
    }

    $now = hrtime(true);

    if ($now >= $killAt) {
        fwrite(STDERR, $message . "\n");

        $processes = $descendants();

        posix_kill($testRunner, 9);

        foreach ($processes as $process) {
            posix_kill($process, 9);
        }

        exit(0);
    }

    if (!$noticed && !$unblocked && $now >= $unblockAt) {
        $unblocked = true;

        foreach ($descendants() as $process) {
            posix_kill($process, 9);
        }
    }

    $read   = [STDIN];
    $write  = null;
    $except = null;

    if (@stream_select($read, $write, $except, 0, 100_000) > 0) {
        $data = fread(STDIN, 16);

        if ($data === false || $data === '') {
            if (feof(STDIN)) {
                exit(0);
            }
        } else {
            $noticed = true;
        }
    }
}
EOT;

    /**
     * How long the test runner's process is given to notice that the time
     * limit was exceeded before the processes it started are terminated.
     */
    private const int SECONDS_UNTIL_TEST_RUNNER_IS_UNBLOCKED = 1;

    /**
     * How much longer than the grace period the test runner's process is
     * given to end the test run by itself: the alarms it uses for that are
     * set in whole seconds and can each be late by up to one second.
     */
    private const int SECONDS_OF_LEEWAY = 3;

    /**
     * @var resource
     */
    private $process;

    /**
     * @var ?resource
     */
    private $stdin;
    private readonly int $pid;
    private bool $stopped = false;

    /**
     * @param positive-int $timeLimit
     * @param positive-int $gracePeriod
     */
    public static function start(int $timeLimit, int $gracePeriod): ?self
    {
        if (DIRECTORY_SEPARATOR === '\\' || PHP_SAPI !== 'cli') {
            return null;
        }

        if (!function_exists('proc_open') || !function_exists('proc_terminate') || !function_exists('posix_kill')) {
            return null;
        }

        $pid = getmypid();

        if ($pid === false) {
            return null;
        }

        $unit = 'seconds';

        if ($timeLimit === 1) {
            $unit = 'second';
        }

        $process = @proc_open(
            [
                PHP_BINARY,
                '-d',
                'xdebug.mode=off',
                '-r',
                self::CODE,
                '--',
                (string) $pid,
                (string) ($timeLimit + self::SECONDS_UNTIL_TEST_RUNNER_IS_UNBLOCKED),
                (string) ($timeLimit + $gracePeriod + self::SECONDS_OF_LEEWAY),
                sprintf(
                    'The test run did not end within %d seconds after the time limit of %d %s for the test run was exceeded and the test runner did not react: it was terminated',
                    $gracePeriod + self::SECONDS_OF_LEEWAY,
                    $timeLimit,
                    $unit,
                ),
            ],
            [
                0 => ['pipe', 'r'],
            ],
            $pipes,
        );

        if (!is_resource($process)) {
            return null;
        }

        if (!isset($pipes[0])) {
            proc_terminate($process, 9);
            proc_close($process);

            return null;
        }

        return new self($process, $pipes[0], $pid);
    }

    /**
     * @param resource $process
     * @param resource $stdin
     */
    private function __construct(mixed $process, mixed $stdin, int $pid)
    {
        $this->process = $process;
        $this->stdin   = $stdin;
        $this->pid     = $pid;

        // The watchdog process has to be stopped before PHP waits for it to
        // end, which it does when the process that started it ends
        register_shutdown_function($this->stop(...));
    }

    /**
     * Tells the watchdog process that the test runner's process has noticed
     * that the time limit was exceeded: it is not waiting for something that
     * is not PHP code to end.
     */
    public function testRunnerNoticedThatTimeLimitWasExceeded(): void
    {
        if ($this->stopped || !is_resource($this->stdin)) {
            return;
        }

        @fwrite($this->stdin, '1');
    }

    public function stop(): void
    {
        // a process that was forked from the test runner's process, for
        // instance by a test, must not stop the watchdog process
        if ($this->stopped || getmypid() !== $this->pid) {
            return;
        }

        $this->stopped = true;

        if (is_resource($this->stdin)) {
            @fclose($this->stdin);
        }

        $this->stdin = null;

        proc_terminate($this->process, 9);
        proc_close($this->process);
    }
}
