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

use const PHP_BINARY;
use const PHP_SAPI;
use function array_keys;
use function array_merge;
use function array_values;
use function assert;
use function count;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function getenv;
use function ini_get_all;
use function is_file;
use function is_resource;
use function preg_match;
use function proc_open;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function sys_get_temp_dir;
use function tempnam;
use function tmpfile;
use function trim;
use function unlink;
use function xdebug_is_debugger_active;
use Closure;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestRunner\ChildProcessResultProcessor;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\TimeLimit\TimeLimitHandler;
use SebastianBergmann\Environment\Runtime;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class JobRunner
{
    private ChildProcessResultProcessor $processor;
    private Emitter $emitter;

    /**
     * @var ?Closure(): void
     */
    private ?Closure $whileWaiting;

    /**
     * Whether the standard output of a process that start() or startAsync()
     * starts is captured in a file, as its standard error always is, instead
     * of a pipe (see capturingOutputInFiles()).
     */
    private bool $captureOutputInFiles;

    /**
     * @param ?Closure(): void $whileWaiting
     */
    public function __construct(ChildProcessResultProcessor $processor, Emitter $emitter, ?Closure $whileWaiting = null, bool $captureOutputInFiles = false)
    {
        $this->processor            = $processor;
        $this->emitter              = $emitter;
        $this->whileWaiting         = $whileWaiting;
        $this->captureOutputInFiles = $captureOutputInFiles;
    }

    /**
     * A copy of this job runner whose run() invokes the given callback while
     * it waits for the process of a job (see RunningJob::waitInvoking()).
     *
     * @param Closure(): void $whileWaiting
     */
    public function invokingWhileWaiting(Closure $whileWaiting): self
    {
        return new self($this->processor, $this->emitter, $whileWaiting, $this->captureOutputInFiles);
    }

    /**
     * A copy of this job runner that captures the standard output of a process
     * that start() or startAsync() starts in a temporary file, as its standard
     * error always is, instead of a pipe, for a caller that polls many such
     * processes in one loop (see PhptRunner).
     *
     * Reading what a process has written to a pipe so far, so that it does
     * not block on a full pipe buffer, cannot be done without blocking on
     * Windows: the read waits until the process has ended, and so does the
     * caller's loop. A process that writes to a file neither blocks on a full
     * buffer nor needs to be read from before it has ended.
     *
     * The output is read once the process has ended, so a process that leaves
     * a process of its own running, which inherited its output, is not waited
     * for, and what that process writes afterwards is not part of the output.
     */
    public function capturingOutputInFiles(): self
    {
        return new self($this->processor, $this->emitter, $this->whileWaiting, true);
    }

    /**
     * @param non-empty-string  $processResultFile
     * @param ?non-empty-string $processResultNonce
     */
    public function runTestJob(Job $job, string $processResultFile, Test $test, ?string $processResultNonce = null): void
    {
        $result = $this->run($job);

        if ($result->wasTerminatedAtDeadline()) {
            // a child process that was terminated may have been terminated
            // while it wrote its result
            if (is_file($processResultFile)) {
                @unlink($processResultFile);
            }

            $this->emitter->childProcessFinished(
                $job->reason(),
                $result->stdout(),
                $result->stderr(),
                $result->exitCode(),
                $result->signal(),
            );

            $this->processor->processTerminationAtDeadline(
                $test,
                $result->exitCode(),
                $result->signal(),
            );

            return;
        }

        $processResult = '';

        if (is_file($processResultFile)) {
            $processResult = file_get_contents($processResultFile);

            assert($processResult !== false);

            @unlink($processResultFile);
        }

        $this->emitter->childProcessFinished(
            $job->reason(),
            $result->stdout(),
            $result->stderr(),
            $result->exitCode(),
            $result->signal(),
        );

        $this->processor->process(
            $test,
            $processResult,
            $result->stderr(),
            $result->exitCode(),
            $result->signal(),
            $processResultNonce,
        );
    }

    /**
     * A process that is still running when the time limit for the test run is
     * exceeded is terminated.
     *
     * @throws PhpProcessException
     */
    public function run(Job $job): Result
    {
        $deadline = TimeLimitHandler::deadlineForChildProcess();

        // a process can only be terminated at a deadline while it is waited
        // for when its output does not have to be read from a pipe
        $running = $this->startOneShotProcess($job, $this->captureOutputInFiles || $deadline !== null);

        if ($this->whileWaiting !== null) {
            return $running->waitInvoking($this->whileWaiting, $deadline);
        }

        return $running->wait($deadline);
    }

    /**
     * Spawn the code of the given job as a long-running worker process whose
     * standard input remains open as a control channel.
     *
     * The job's code is written to a temporary file that is executed by the
     * worker process; in contrast to run(), the code is not piped through
     * standard input, leaving it available for the caller to send subsequent
     * commands to the worker.
     *
     * @throws PhpProcessException
     */
    public function start(Job $job): RunningJob
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'phpunit_');

        if ($temporaryFile === false ||
            file_put_contents($temporaryFile, $job->code()) === false) {
            // @codeCoverageIgnoreStart
            throw new PhpProcessException(
                'Unable to write temporary file',
            );
            // @codeCoverageIgnoreEnd
        }

        return $this->startProcess($job, $temporaryFile, $this->captureOutputInFiles);
    }

    /**
     * Start the given job as an asynchronous one-shot process.
     *
     * The job's code is piped through the process' standard input — exactly as
     * the synchronous run() does, of which this is the non-blocking half — and
     * its input, if the job carries a --STDIN-- section, is run from a temporary
     * file instead so that standard input remains free to deliver that section.
     * Standard input is closed once written; the returned RunningJob can be
     * polled for completion and reaped with wait().
     *
     * Feeding the code through standard input rather than from a temporary file
     * (as start() does for the persistent worker, whose standard input is its
     * control channel) keeps the child's __FILE__ out of the filesystem, which
     * matters to tests that, for instance, restrict open_basedir.
     *
     * Unlike start(), the process' standard input is not left open as a control
     * channel; unlike run(), the caller is not made to block until the process
     * has terminated. This lets a caller keep several such processes running at
     * the same time — for instance the PHPT test runner, which runs the child
     * processes of independent PHPT tests concurrently.
     *
     * @throws PhpProcessException
     */
    public function startAsync(Job $job): RunningJob
    {
        return $this->startOneShotProcess($job, $this->captureOutputInFiles);
    }

    /**
     * @throws PhpProcessException
     */
    private function startOneShotProcess(Job $job, bool $captureOutputInFiles): RunningJob
    {
        $temporaryFile = null;

        if ($job->hasInput()) {
            $temporaryFile = tempnam(sys_get_temp_dir(), 'phpunit_');

            if ($temporaryFile === false ||
                file_put_contents($temporaryFile, $job->code()) === false) {
                // @codeCoverageIgnoreStart
                throw new PhpProcessException(
                    'Unable to write temporary file',
                );
                // @codeCoverageIgnoreEnd
            }

            $job = new Job(
                $job->input(),
                $job->reason(),
                $job->phpSettings(),
                $job->environmentVariables(),
                $job->arguments(),
                null,
                $job->redirectErrors(),
                $job->requiresXdebug(),
            );
        }

        assert($temporaryFile !== '');

        $running = $this->startProcess($job, $temporaryFile, $captureOutputInFiles);

        $running->write($job->code());
        $running->closeStdin();

        return $running;
    }

    /**
     * @param ?non-empty-string $temporaryFile
     *
     * @throws PhpProcessException
     */
    private function startProcess(Job $job, ?string $temporaryFile, bool $captureOutputInFiles): RunningJob
    {
        $environmentVariables = null;

        if ($job->hasEnvironmentVariables()) {
            // The child process inherits the environment of this process, not
            // the contents of $_SERVER: application bootstrap code such as a
            // .env loader writes computed values into $_SERVER without
            // exporting them, and forwarding those would let the child see
            // them through getenv() while its own bootstrap computes different
            // values into its $_SERVER.
            $environmentVariables = array_merge(getenv(), $job->environmentVariables());
        }

        $mergedOutputStream = null;
        $outputFile         = null;
        $errorFile          = null;

        if ($job->redirectErrors()) {
            $mergedOutputStream = tmpfile();

            if ($mergedOutputStream === false) {
                // @codeCoverageIgnoreStart
                throw new PhpProcessException('Unable to create temporary file for redirected output');
                // @codeCoverageIgnoreEnd
            }

            $pipeSpec = [
                0 => ['pipe', 'r'],
                1 => $mergedOutputStream,
                2 => $mergedOutputStream,
            ];
        } else {
            // The standard error is never written to a pipe: when both streams
            // are pipes that are read one after the other then the process
            // blocks once the buffer of the pipe that is not being read from
            // is full. It never blocks on a file.
            $errorFile = tmpfile();

            if ($captureOutputInFiles) {
                $outputFile = tmpfile();
            }

            if ($outputFile === false || $errorFile === false) {
                // @codeCoverageIgnoreStart
                throw new PhpProcessException('Unable to create temporary file for captured output');
                // @codeCoverageIgnoreEnd
            }

            $pipeSpec = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => $errorFile,
            ];

            if ($outputFile !== null) {
                $pipeSpec[1] = $outputFile;
            }
        }

        $process = proc_open(
            $this->buildCommand($job, $temporaryFile),
            $pipeSpec,
            $pipes,
            null,
            $environmentVariables,
        );

        if (!is_resource($process)) {
            // @codeCoverageIgnoreStart
            throw new PhpProcessException(
                'Unable to spawn worker process',
            );
            // @codeCoverageIgnoreEnd
        }

        $this->emitter->childProcessStarted($job->reason());

        return new RunningJob($process, $pipes, $mergedOutputStream, $temporaryFile, $outputFile, $errorFile);
    }

    /**
     * @return non-empty-list<string>
     */
    private function buildCommand(Job $job, ?string $file): array
    {
        $runtime     = new Runtime;
        $command     = [PHP_BINARY];
        $phpSettings = $job->phpSettings();

        $xdebugModeConfiguredExplicitly = false;

        foreach ($phpSettings as $phpSetting) {
            if (str_starts_with($phpSetting, 'xdebug.mode')) {
                $xdebugModeConfiguredExplicitly = true;

                break;
            }
        }

        if ($runtime->hasPCOV()) {
            $pcovSettings = ini_get_all('pcov');

            assert($pcovSettings !== false);

            // The settings forwarded from the current process must be applied
            // before the settings configured for the job so that the latter,
            // for instance a "pcov.directory" set in the --INI-- section of a
            // PHPT test, take precedence: the value of the last -d flag wins.
            $phpSettings = array_merge(
                $runtime->getCurrentSettings(
                    array_keys($pcovSettings),
                ),
                $phpSettings,
            );
        } elseif ($runtime->hasXdebug()) {
            assert(function_exists('xdebug_is_debugger_active'));

            $xdebugSettings = ini_get_all('xdebug');

            assert($xdebugSettings !== false);

            // The settings forwarded from the current process must be applied
            // before the settings configured for the job so that the latter
            // take precedence: the value of the last -d flag wins.
            $phpSettings = array_merge(
                $runtime->getCurrentSettings(
                    array_keys($xdebugSettings),
                ),
                $phpSettings,
            );

            if (
                !$xdebugModeConfiguredExplicitly &&
                !CodeCoverage::instance()->isActive() &&
                xdebug_is_debugger_active() === false &&
                !$job->requiresXdebug()
            ) {
                // disable xdebug to speedup test execution
                $phpSettings['xdebug.mode'] = 'xdebug.mode=off';
            }
        }

        $phpSettings = array_merge(
            ExtensionSettings::forChildProcess(
                fn (): array => $this->settingsToParameters(array_values($this->cliIniOverrides([]))),
            ),
            $phpSettings,
            $this->cliIniOverrides($phpSettings),
        );

        $command = array_merge($command, $this->settingsToParameters(array_values($phpSettings)));

        if (PHP_SAPI === 'phpdbg') {
            // @codeCoverageIgnoreStart
            $command[] = '-qrr';

            if ($file === null) {
                $command[] = 's=';
            }
            // @codeCoverageIgnoreEnd
        }

        if ($file !== null) {
            $command[] = '-f';
            $command[] = $file;
        }

        if ($job->hasArguments()) {
            $command[] = '--';

            foreach ($job->arguments() as $argument) {
                $command[] = trim($argument);
            }
        }

        return $command;
    }

    /**
     * Detects INI settings that cannot be set via ini_set() (PHP_INI_SYSTEM
     * and PHP_INI_PERDIR) and whose current value differs from the value
     * configured in INI files.
     *
     * These settings must be forwarded as -d flags to child processes
     * because the @ini_set() calls in GlobalState::getIniSettingsAsString()
     * cannot change them at runtime.
     *
     * @param array<array-key, string> $alreadySet
     *
     * @return array<string, string>
     */
    private function cliIniOverrides(array $alreadySet): array
    {
        $overrides = (new Runtime)->getSettingsNotChangeableAtRuntime();

        foreach ($overrides as $key => $value) {
            foreach ($alreadySet as $existing) {
                if (str_starts_with($existing, $key . '=')) {
                    unset($overrides[$key]);

                    break;
                }
            }
        }

        return $overrides;
    }

    /**
     * @param list<string> $settings
     *
     * @throws PhpProcessException
     *
     * @return list<string>
     */
    private function settingsToParameters(array $settings): array
    {
        $buffer = [];

        foreach ($settings as $setting) {
            $buffer[] = '-d';
            $buffer[] = $this->processSettingValue($setting);
        }

        return $buffer;
    }

    /**
     * Rejects "name=value" INI settings whose value contains a line-break
     * character. A newline cannot legitimately appear in a PHP INI value and
     * would, if forwarded unchanged, be parsed by the child process as a
     * directive separator — turning a single setting into an attacker-
     * controlled sequence of directives.
     *
     * Otherwise quotes the value portion only when it contains characters
     * PHP's INI parser would interpret as metacharacters: `;` starts a
     * comment, `"` is a string delimiter, `=` is the assignment operator
     * that would otherwise be parsed as starting a new directive, `$` starts
     * `${...}` variable interpolation, and `{}|&~![()^]` are operators in
     * unquoted values (a Windows short path such as `C:\Users\RUNNER~1`
     * would otherwise trigger `PHP: syntax error, unexpected '~'`).
     *
     * Quoting is avoided for plain values so that boolean keywords such as
     * `On` / `Off` keep their special INI semantics; wrapping them in quotes
     * turns them into the literal strings `"On"` / `"Off"` and breaks
     * settings like `output_buffering`.
     *
     * @throws PhpProcessException
     */
    private function processSettingValue(string $setting): string
    {
        $parts = explode('=', $setting, 2);

        if (count($parts) !== 2) {
            return $setting;
        }

        [$name, $value] = $parts;

        if (str_contains($value, "\n") || str_contains($value, "\r")) {
            throw new PhpProcessException(
                sprintf(
                    'PHP setting "%s" contains a line-break character, which is not permitted',
                    $name,
                ),
            );
        }

        if (preg_match('/[;"=${}|&~!\[()^\]]/', $value) !== 1) {
            return $setting;
        }

        // Inside a double-quoted INI value, \\ collapses to \ and \" to ",
        // so both characters must be escaped to survive the round-trip
        return $name . '="' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }
}
