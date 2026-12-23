<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util\PHP;

use const PHP_OS_FAMILY;
use function assert;
use function fclose;
use function feof;
use function file_get_contents;
use function fstat;
use function fwrite;
use function hrtime;
use function is_file;
use function is_resource;
use function max;
use function min;
use function proc_close;
use function proc_get_status;
use function proc_terminate;
use function rewind;
use function stream_get_contents;
use function stream_get_meta_data;
use function stream_set_blocking;
use function unlink;
use function usleep;

/**
 * Handle for a worker process that has been spawned by the JobRunner.
 *
 * Spawning (proc_open) and reaping (proc_close) a process are separated so
 * that a single thread of control can drive more than one process at a time:
 * a caller may start several jobs, multiplex their output streams with
 * stream_select(), feed each ready stream to consume(), and finally reap each
 * process with wait(). The synchronous JobRunner::run() is the degenerate case
 * of starting one job and immediately waiting for it.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class RunningJob
{
    /**
     * How long a terminated process is given to shut down on its own before
     * its termination is forced, and the interval at which its liveness is
     * polled while waiting.
     */
    private const int TERMINATION_GRACE_PERIOD_MICROSECONDS = 500000;

    private const int TERMINATION_POLL_INTERVAL_MICROSECONDS = 1000;

    /**
     * The interval at which the liveness of the process is polled while
     * waitInvoking() waits for it.
     */
    private const int WAIT_POLL_INTERVAL_MICROSECONDS = 1000;

    /**
     * The signal used to force termination when the process has not shut down
     * within the grace period. Unlike the default SIGTERM, SIGKILL cannot be
     * caught or ignored by the process. On Windows, where proc_terminate()
     * always terminates the process forcefully, the signal is ignored.
     *
     * It is also the signal that a process that is still running at its
     * deadline is terminated with.
     */
    private const int SIGKILL = 9;

    /**
     * How long wait() sleeps before it checks for the first time, and at
     * most, whether the process has ended. The interval doubles from the
     * former to the latter, so that a process that ends right away is not
     * waited for longer than necessary and a process that runs for long is
     * not checked more often than necessary.
     */
    private const int INITIAL_POLL_INTERVAL_MICROSECONDS = 100;

    private const int MAXIMUM_POLL_INTERVAL_MICROSECONDS = 1000;

    /**
     * @var resource
     */
    private $process;

    /**
     * @var ?resource
     */
    private $stdin;

    /**
     * @var ?resource
     */
    private $stdout;

    /**
     * @var ?resource
     */
    private $stderr;

    /**
     * @var ?resource
     */
    private $mergedOutputStream;

    /**
     * The files that capture the standard output and the standard error of
     * a process that writes them to files instead of pipes, which are read
     * once the process has ended (see JobRunner::capturingOutputInFiles()).
     *
     * @var ?resource
     */
    private $outputFile;

    /**
     * @var ?resource
     */
    private $errorFile;
    private readonly ?string $temporaryFile;
    private string $stdoutBuffer       = '';
    private string $stderrBuffer       = '';
    private bool $terminatedAtDeadline = false;
    private ?Result $result            = null;

    /**
     * @param resource             $process
     * @param array<int, resource> $pipes
     * @param ?resource            $mergedOutputStream
     * @param ?resource            $outputFile
     * @param ?resource            $errorFile
     */
    public function __construct(mixed $process, array $pipes, mixed $mergedOutputStream, ?string $temporaryFile, mixed $outputFile = null, mixed $errorFile = null)
    {
        $this->process            = $process;
        $this->mergedOutputStream = $mergedOutputStream;
        $this->temporaryFile      = $temporaryFile;
        $this->outputFile         = $outputFile;
        $this->errorFile          = $errorFile;

        if (isset($pipes[0])) {
            $this->stdin = $pipes[0];
        }

        if (isset($pipes[1])) {
            $this->stdout = $pipes[1];
        }

        if (isset($pipes[2])) {
            $this->stderr = $pipes[2];
        }
    }

    /**
     * Write to the standard input of the worker process.
     */
    public function write(string $bytes): void
    {
        assert(is_resource($this->stdin));

        fwrite($this->stdin, $bytes);
    }

    /**
     * Signal end-of-input to the worker process by closing its standard input.
     */
    public function closeStdin(): void
    {
        if (is_resource($this->stdin)) {
            fclose($this->stdin);
        }

        $this->stdin = null;
    }

    /**
     * @return ?resource
     */
    public function stdout(): mixed
    {
        return $this->stdout;
    }

    /**
     * The output streams that are still open and can be passed to
     * stream_select() to wait for the worker process to produce output.
     *
     * @return list<resource>
     */
    public function readableStreams(): array
    {
        $streams = [];

        if (is_resource($this->stdout)) {
            $streams[] = $this->stdout;
        }

        if (is_resource($this->stderr)) {
            $streams[] = $this->stderr;
        }

        return $streams;
    }

    /**
     * The number of bytes the process has written so far to its standard
     * output, for a job whose standard output is captured in a file, or to
     * its standard output and its standard error, for a job whose output is
     * redirected to one file. For a job whose output is read from pipes, it
     * is 0. Once the process has been reaped, its output is available from
     * wait() instead.
     *
     * @return non-negative-int
     */
    public function outputLength(): int
    {
        if (is_resource($this->outputFile)) {
            return $this->lengthOf($this->outputFile);
        }

        if (is_resource($this->mergedOutputStream)) {
            return $this->lengthOf($this->mergedOutputStream);
        }

        return 0;
    }

    /**
     * The number of bytes the process has written to its standard error so
     * far, for a job whose standard error is captured in a file of its own.
     * For any other job, it is 0.
     *
     * @return non-negative-int
     */
    public function errorOutputLength(): int
    {
        if (is_resource($this->errorFile)) {
            return $this->lengthOf($this->errorFile);
        }

        return 0;
    }

    /**
     * What the process wrote between the two given offsets of what
     * outputLength() measures. For a job whose output is read from pipes,
     * and when the file cannot be read, it is the empty string.
     *
     * @param non-negative-int $from
     * @param non-negative-int $to
     */
    public function outputBetween(int $from, int $to): string
    {
        if (is_resource($this->outputFile)) {
            return $this->between($this->outputFile, $from, $to);
        }

        if (is_resource($this->mergedOutputStream)) {
            return $this->between($this->mergedOutputStream, $from, $to);
        }

        return '';
    }

    /**
     * What the process wrote to its standard error between the two given
     * offsets, for a job whose standard error is captured in a file of its
     * own. For any other job, and when the file cannot be read, it is the
     * empty string.
     *
     * @param non-negative-int $from
     * @param non-negative-int $to
     */
    public function errorOutputBetween(int $from, int $to): string
    {
        if (is_resource($this->errorFile)) {
            return $this->between($this->errorFile, $from, $to);
        }

        return '';
    }

    /**
     * Whether the worker process is still executing. Once it has terminated,
     * wait() can be called to reap it without blocking. Intended for callers
     * that cannot wait on the process' output streams — for instance because
     * its output is redirected to a file rather than a pipe — and therefore
     * poll its liveness instead.
     */
    public function isRunning(): bool
    {
        if ($this->result !== null) {
            return false;
        }

        return proc_get_status($this->process)['running'];
    }

    /**
     * Read whatever output is currently available without blocking. Intended
     * to be called after stream_select() has reported one of the streams
     * returned by readableStreams() as ready.
     */
    public function consume(): void
    {
        $this->stdoutBuffer .= $this->readAvailable($this->stdout);
        $this->stderrBuffer .= $this->readAvailable($this->stderr);
    }

    /**
     * Terminate the worker process instead of waiting for it to finish, then
     * reap it. Used when the test runner stops early and abandons the work
     * the process is doing.
     *
     * The process is given a grace period to shut down in response to the
     * termination signal; if it is still running afterwards — because it,
     * or code it runs, installed a signal handler — its termination is
     * forced. This bounds how long stopping early can take.
     */
    public function terminate(): void
    {
        if ($this->result !== null) {
            return;
        }

        $this->closeStdin();

        proc_terminate($this->process);

        $waited = 0;

        while (proc_get_status($this->process)['running']) {
            if ($waited >= self::TERMINATION_GRACE_PERIOD_MICROSECONDS) {
                proc_terminate($this->process, self::SIGKILL);

                break;
            }

            usleep(self::TERMINATION_POLL_INTERVAL_MICROSECONDS);

            $waited += self::TERMINATION_POLL_INTERVAL_MICROSECONDS;
        }

        // The output pipes are closed without draining them: the process'
        // work is being abandoned, so its output is of no interest, and the
        // blocking read of a drain could wait forever on a pipe whose write
        // end was inherited by a child of the terminated process that
        // outlives it.
        if (is_resource($this->stdout)) {
            fclose($this->stdout);

            $this->stdout = null;
        }

        if (is_resource($this->stderr)) {
            fclose($this->stderr);

            $this->stderr = null;
        }

        $this->wait();
    }

    /**
     * Block until the worker process has terminated, then reap it and return
     * its accumulated output together with how it ended: its exit code or
     * the signal that terminated it.
     *
     * When a deadline, a point in time as returned by hrtime(true), is given
     * then a process that is still running at that point in time is
     * terminated. A deadline can only be honoured for a process that writes
     * its output to files: output that is written to pipes is read until the
     * pipes are closed, which cannot be interrupted, before the process is
     * waited for.
     */
    public function wait(?int $deadline = null): Result
    {
        if ($this->result !== null) {
            return $this->result;
        }

        $this->stdoutBuffer .= $this->drain($this->stdout);
        $this->stderrBuffer .= $this->drain($this->stderr);

        $this->stdout = null;
        $this->stderr = null;

        $status   = $this->statusOnceEnded($deadline);
        $exitCode = null;
        $signal   = null;

        if ($status['signaled']) {
            $signal = $status['termsig'];
        } elseif ($status['exitcode'] >= 0) {
            $exitCode = $status['exitcode'];
        }

        proc_close($this->process);

        if ($this->mergedOutputStream !== null) {
            rewind($this->mergedOutputStream);

            $merged = stream_get_contents($this->mergedOutputStream);

            fclose($this->mergedOutputStream);

            assert($merged !== false);

            $this->stdoutBuffer = $merged;
            $this->stderrBuffer = '';
        }

        $this->stdoutBuffer .= $this->readCapturedOutput($this->outputFile);
        $this->stderrBuffer .= $this->readCapturedOutput($this->errorFile);

        if ($this->temporaryFile !== null) {
            unlink($this->temporaryFile);
        }

        $this->result = new Result($this->stdoutBuffer, $this->stderrBuffer, $exitCode, $signal, $this->terminatedAtDeadline);

        return $this->result;
    }

    /**
     * Wait until the process has terminated, invoking the given callback each
     * time its liveness is polled, then reap it and return its accumulated
     * output as wait() does. This lets the caller carry on with other work
     * while it waits for the process: the parallel test runner, for instance,
     * advances its worker processes while a test that runs in a separate
     * process waits for its child process.
     *
     * The output that the process writes is read as it becomes available, so
     * that the process does not block on an output pipe whose buffer is full.
     * On Windows, where a pipe cannot be read without blocking, the process is
     * waited for as wait() waits for it, and the callback is not invoked.
     *
     * A process that is still running at the deadline, when one is given, is
     * terminated, as it is by wait().
     *
     * @param callable(): void $whileRunning
     */
    public function waitInvoking(callable $whileRunning, ?int $deadline = null): Result
    {
        // @codeCoverageIgnoreStart
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->wait($deadline);
        }
        // @codeCoverageIgnoreEnd

        while ($this->isRunning()) {
            $this->terminateAtDeadline($deadline);

            $this->consume();

            $whileRunning();

            usleep(self::WAIT_POLL_INTERVAL_MICROSECONDS);
        }

        return $this->wait($deadline);
    }

    /**
     * @param resource $file
     *
     * @return non-negative-int
     */
    private function lengthOf(mixed $file): int
    {
        $statistics = fstat($file);

        if ($statistics === false) {
            // @codeCoverageIgnoreStart
            return 0;
            // @codeCoverageIgnoreEnd
        }

        return max(0, $statistics['size']);
    }

    /**
     * The file is read through its name, not through the stream that was
     * passed to the process: the process writes at the position of that
     * stream, which reading from it here would move.
     *
     * @param resource         $file
     * @param non-negative-int $from
     * @param non-negative-int $to
     */
    private function between(mixed $file, int $from, int $to): string
    {
        $length = $to - $from;

        if ($length <= 0) {
            return '';
        }

        $metaData = stream_get_meta_data($file);

        if (!isset($metaData['uri']) || !is_file($metaData['uri'])) {
            // @codeCoverageIgnoreStart
            return '';
            // @codeCoverageIgnoreEnd
        }

        $output = file_get_contents($metaData['uri'], false, null, $from, $length);

        if ($output === false) {
            // @codeCoverageIgnoreStart
            return '';
            // @codeCoverageIgnoreEnd
        }

        return $output;
    }

    /**
     * Read what a process wrote to a file that captured its output, once the
     * process has ended, and close the file, which removes it.
     *
     * @param ?resource $file
     */
    private function readCapturedOutput(mixed &$file): string
    {
        if (!is_resource($file)) {
            return '';
        }

        rewind($file);

        $output = stream_get_contents($file);

        fclose($file);

        $file = null;

        assert($output !== false);

        return $output;
    }

    /**
     * Wait until the process has ended and return its status.
     *
     * How the process ended is read from proc_get_status() because
     * proc_close() does not tell: for a process that was terminated by a
     * signal, it returns the wait status as is, which cannot be told apart
     * from an exit code. proc_get_status() does not block, so the process is
     * polled: a process that writes its output to a file instead of a pipe
     * has not necessarily ended when its output has been read.
     *
     * A process that is still running at the deadline, when there is one, is
     * terminated. Processes that it started are not terminated with it.
     *
     * @return array{command: string, pid: int, running: bool, signaled: bool, stopped: bool, exitcode: int, termsig: int, stopsig: int}
     */
    private function statusOnceEnded(?int $deadline): array
    {
        $interval = self::INITIAL_POLL_INTERVAL_MICROSECONDS;
        $status   = proc_get_status($this->process);

        while ($status['running']) {
            $this->terminateAtDeadline($deadline);

            usleep($interval);

            $interval = min($interval * 2, self::MAXIMUM_POLL_INTERVAL_MICROSECONDS);
            $status   = proc_get_status($this->process);
        }

        return $status;
    }

    private function terminateAtDeadline(?int $deadline): void
    {
        if ($deadline === null || $this->terminatedAtDeadline || hrtime(true) < $deadline) {
            return;
        }

        proc_terminate($this->process, self::SIGKILL);

        $this->terminatedAtDeadline = true;
    }

    /**
     * @param ?resource $stream
     */
    private function readAvailable(mixed &$stream): string
    {
        if (!is_resource($stream)) {
            return '';
        }

        stream_set_blocking($stream, false);

        $buffer = stream_get_contents($stream);

        assert($buffer !== false);

        if (feof($stream)) {
            fclose($stream);

            $stream = null;
        }

        return $buffer;
    }

    /**
     * @param ?resource $stream
     */
    private function drain(mixed $stream): string
    {
        if (!is_resource($stream)) {
            return '';
        }

        stream_set_blocking($stream, true);

        $buffer = stream_get_contents($stream);

        fclose($stream);

        assert($buffer !== false);

        return $buffer;
    }
}
