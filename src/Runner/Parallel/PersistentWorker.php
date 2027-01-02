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

use const DIRECTORY_SEPARATOR;
use const LOCK_EX;
use const LOCK_UN;
use const PHP_EOL;
use function array_is_list;
use function assert;
use function bin2hex;
use function clearstatcache;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function filesize;
use function flock;
use function fopen;
use function hrtime;
use function is_array;
use function is_file;
use function is_string;
use function min;
use function random_bytes;
use function rename;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;
use function unlink;
use function unserialize;
use function var_export;
use PHPUnit\Event\EventCollection;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Framework\ProcessIsolationException;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestRunner\ChildProcessBootstrap;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\Preloader;
use PHPUnit\Runner\ProcessIdentity;
use PHPUnit\Runner\TestSuiteLoader;
use PHPUnit\TextUI\Configuration\CodeCoverageFilterRegistry;
use PHPUnit\Util\Filesystem;
use PHPUnit\Util\PHP\CommandLineIniSettings;
use PHPUnit\Util\PHP\Job;
use PHPUnit\Util\PHP\JobRunner;
use PHPUnit\Util\PHP\RunningJob;
use ReflectionClass;
use SebastianBergmann\Template\Template;

/**
 * A worker process that boots PHPUnit once and then executes an arbitrary
 * number of tests, each in response to a command received on its control
 * channel (its standard input). A unit of work is a whole test class; the
 * worker reconstructs it from the dispatched command, runs it, and reports the
 * result back through the filesystem (see dispatch() and poll()).
 *
 * Unlike the SeparateProcessTestRunner, which spawns one process per test for
 * isolation, a PersistentWorker amortizes the cost of bootstrapping PHPUnit
 * across all of the units it runs. The tests executed by a single worker share
 * one process and therefore do not get the per-test global-state isolation that
 * process isolation provides; this is the trade-off that makes the worker
 * suitable as a building block for parallel test execution.
 *
 * The result of each unit is transported back to the parent process as the same
 * kind of serialized envelope that process isolation uses, which the
 * ResultAggregator decodes and replays into the parent's event subsystem.
 *
 * The configured extensions that implement ChildProcessExtension are
 * bootstrapped in the worker when it boots, once for its lifetime, and the
 * subscribers they register receive the events of every unit the worker runs,
 * live, inside the worker process (see WorkerExtensionBootstrapper). Every
 * other extension is known to the main process only, where its subscribers
 * receive the replayed events.
 *
 * While a unit is still running, the worker additionally streams the events of
 * every test that has finished so far: it appends them, as length-prefixed
 * frames, to a stream file that the parent reads incrementally on each poll.
 * This is what lets the parent report progress per finished test instead of
 * per finished unit. Events shipped in a frame are drained from the worker's
 * event collection, so the end-of-unit envelope carries only the events that
 * were emitted after the last test finished.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class PersistentWorker
{
    private readonly JobRunner $jobRunner;
    private ?RunningJob $job = null;

    /**
     * The unit currently being executed by this worker, together with the
     * bookkeeping needed to harvest its result once the worker reports that it
     * has finished. These are set by dispatch() and cleared by poll() (or by a
     * detected crash); a null currentUnit means the worker is idle.
     *
     * Completion is signalled through the filesystem rather than the worker's
     * standard output: once the worker has written the result file it creates a
     * sibling "done" file, whose appearance the parent detects by polling. This
     * avoids stream_select() and non-blocking reads on the worker's output pipe,
     * neither of which works on Windows.
     */
    private ?WorkUnit $currentUnit = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $currentNonce      = null;
    private ?string $currentResultFile = null;

    /**
     * How many bytes of the current unit's event stream file have been
     * consumed by drainStreamedEvents() so far, and how large the file was
     * when it was last read. The size lets a poll skip reading and re-scanning
     * the file — in particular a partially written frame at its tail — while
     * it has not grown.
     *
     * @var non-negative-int
     */
    private int $currentStreamOffset = 0;

    /**
     * @var non-negative-int
     */
    private int $currentStreamSeenBytes = 0;

    /**
     * Whether the current unit's event stream failed verification: a frame
     * whose nonce does not match, a frame whose payload does not decode to a
     * collection of events, or trailing bytes that do not form a complete
     * frame even though the worker has signalled completion. A tainted stream
     * is not read any further, and the unit it belongs to is not trusted.
     */
    private bool $currentStreamTainted = false;

    /**
     * How much of what the worker process wrote to its standard output, and
     * to its standard error, does not belong to what the current unit still
     * has to report: what the worker process had written when the unit was
     * dispatched, and what was handed over with the events that the unit has
     * streamed since. What the worker process wrote after that point is
     * handed over with the next events that the unit streams, with its
     * result, or, should the worker die while running the unit, reported
     * along with the crash.
     *
     * @var non-negative-int
     */
    private int $currentOutputOffset = 0;

    /**
     * @var non-negative-int
     */
    private int $currentErrorOutputOffset = 0;

    /**
     * @var non-negative-int
     */
    private readonly int $id;

    /**
     * @var non-empty-string
     */
    private string $token;

    /**
     * The directory that holds every file through which this process and the
     * worker process communicate. Only the current user can access it: the
     * worker process executes what the command file tells it to, and the files
     * carry the data that is provided to the tests as well as their results.
     * Another user must neither be able to create one of these files before
     * this process or the worker process does, nor be able to read them.
     */
    private ?string $directory = null;

    /**
     * How many units were dispatched since the directory was created. It is
     * part of the names of the files of a unit, so that a file that could not
     * be deleted is not mistaken for a file of a later unit.
     *
     * @var non-negative-int
     */
    private int $dispatchedUnits = 0;

    /**
     * The file that the worker process polls for the next command, and the
     * file that this process holds an exclusive lock on for as long as the
     * worker process may need it.
     *
     * Commands do not travel through the worker's standard input: a test
     * that reads its standard input, or a process that a test starts and
     * that inherits it, would wait forever for input on a channel that stays
     * open between commands. The worker's standard input is closed instead,
     * as the standard input of the child process of a test that runs in
     * process isolation is, so that reading it ends right away. The worker
     * finds out that this process is gone, and exits, when the lock on the
     * lock file has been released.
     */
    private ?string $commandFile = null;
    private ?string $lockFile    = null;

    /**
     * @var ?resource
     */
    private $lock;

    /**
     * Whether a test that the worker may be asked to run requires the Xdebug
     * extension. A child process is started with Xdebug turned off unless it
     * is needed (see JobRunner), and a worker process cannot know in advance
     * which tests it will run.
     */
    private readonly bool $requiresXdebug;

    /**
     * The classes of the events that the worker process has to send, or null
     * when it has to send every event.
     *
     * @var ?list<class-string>
     */
    private readonly ?array $requiredEvents;

    /**
     * @param non-negative-int    $id
     * @param ?list<class-string> $requiredEvents
     */
    public function __construct(JobRunner $jobRunner, int $id = 0, bool $requiresXdebug = false, ?array $requiredEvents = null)
    {
        $this->jobRunner      = $jobRunner->capturingOutputInFiles();
        $this->id             = $id;
        $this->requiresXdebug = $requiresXdebug;
        $this->requiredEvents = $requiredEvents;
        $this->token          = ProcessIdentity::newToken((string) $this->id);
    }

    /**
     * @throws WorkerException
     */
    public function start(): void
    {
        // The worker's identity is exposed to the tests it runs so that test
        // fixtures can partition shared resources (a database, a port, a
        // temporary directory, ...) per worker and thereby avoid colliding with
        // the tests running concurrently in the other workers.
        //
        // Two identifiers are provided: PHPUNIT_WORKER_ID is the small, stable
        // ordinal (0, 1, 2, ...) that is ideal for indexing a fixed set of
        // pre-provisioned resources, while PHPUNIT_PROCESS_TOKEN adds a value
        // that is unique across workers and across runs, for resources that must
        // not collide with those left behind by a previous run.
        //
        // PHPUNIT_WORKER_ID is not set for the tests that run in the main
        // process instead of a worker — the tests of a class that requires
        // process isolation or depends on a test of another class — nor in the
        // separate processes they run in. Such tests run alongside the workers,
        // unless they are attributed with #[DoNotRunInParallel], so a fixture
        // that falls back to a value when PHPUNIT_WORKER_ID is not set must not
        // fall back to the ID of a worker: its tests would share that worker's
        // resources. PHPUNIT_PROCESS_TOKEN needs no such fallback, as the main
        // process has a token of its own (see ProcessIdentity).
        $environmentVariables = [
            'PHPUNIT_WORKER_ID'     => (string) $this->id,
            'PHPUNIT_PROCESS_TOKEN' => $this->token,
        ];

        // The worker's standard output and standard error are captured in
        // two temporary files rather than pipes (see the constructor): a
        // pipe that is not read in time would fill its buffer and block the
        // worker once a test writes enough to it — for instance with
        // fwrite(STDERR, ...), which bypasses PHPUnit's output buffering —
        // and reading a pipe without blocking is not possible on Windows.
        // What the worker writes while it runs a unit is read from the files
        // and handed over with the events and the result of the unit (see
        // poll()); the two files keep what was written to the standard error
        // apart from what was written to the standard output.
        // The worker process is started with the INI settings that the main
        // process was started with, a memory limit given to the PHP binary
        // with -d for instance: a sequential run runs its tests with these
        // settings, so the tests that a worker runs must see them, too.
        $this->lock();

        $this->job = $this->jobRunner->start(
            new Job(
                $this->buildWorkerCode(),
                ChildProcessReason::ParallelWorker,
                CommandLineIniSettings::settings(),
                $environmentVariables,
                [],
                null,
                false,
                $this->requiresXdebug,
            ),
        );

        $this->job->closeStdin();
    }

    /**
     * Boot a fresh worker process in place of one that has died. The new
     * process keeps the worker's ordinal identity (PHPUNIT_WORKER_ID), so
     * that resources partitioned per worker stay partitioned, but receives a
     * new PHPUNIT_PROCESS_TOKEN, so that it cannot collide with resources that
     * the dead process left behind.
     *
     * @throws WorkerException
     */
    public function restart(): void
    {
        assert($this->job === null);

        $this->token = ProcessIdentity::newToken((string) $this->id);

        $this->start();
    }

    /**
     * Send a unit of work to the worker without waiting for it to finish.
     *
     * The command is written to the worker's standard input and dispatch()
     * returns immediately; the caller is expected to poll this worker with
     * poll() until it reports completion, so that a single thread of control can
     * keep several workers busy at the same time.
     *
     * @throws WorkerException
     */
    public function dispatch(WorkUnit $unit): void
    {
        assert($this->job !== null);
        assert($this->currentUnit === null);
        assert($this->directory !== null);

        $this->dispatchedUnits++;

        $offset     = hrtime();
        $nonce      = bin2hex(random_bytes(16));
        $resultFile = $this->directory . DIRECTORY_SEPARATOR . 'unit-' . $this->dispatchedUnits;

        if (file_put_contents($resultFile, '') === false) {
            // @codeCoverageIgnoreStart
            throw new WorkerException('Unable to create temporary file for the worker result');
            // @codeCoverageIgnoreEnd
        }

        assert($unit instanceof TestClassWorkUnit);

        $doneFile   = $resultFile . '.done';
        $streamFile = $resultFile . '.stream';
        $haltFile   = $resultFile . '.halt';

        try {
            $command = $this->testClassCommand($unit, $offset, $resultFile, $doneFile, $streamFile, $haltFile, $nonce);
        } catch (WorkerException $e) {
            if (is_file($resultFile)) {
                unlink($resultFile);
            }

            throw $e;
        }

        $encodedCommand = CommandStream::encode($command);

        $this->currentUnit              = $unit;
        $this->currentNonce             = $nonce;
        $this->currentResultFile        = $resultFile;
        $this->currentStreamOffset      = 0;
        $this->currentStreamSeenBytes   = 0;
        $this->currentStreamTainted     = false;
        $this->currentOutputOffset      = $this->job->outputLength();
        $this->currentErrorOutputOffset = $this->job->errorOutputLength();

        $this->sendCommand($encodedCommand);
    }

    /**
     * Whether the worker is currently executing a dispatched unit.
     */
    public function isBusy(): bool
    {
        return $this->currentUnit !== null;
    }

    /**
     * The unit the worker is currently executing; null when it is idle. The
     * pool derives from this which of the units in flight is the one the
     * ordered output is waiting for (see WorkerPool).
     */
    public function currentUnit(): ?WorkUnit
    {
        return $this->currentUnit;
    }

    /**
     * Whether the worker process is still usable. A worker that died while
     * running a unit is no longer usable and must not be dispatched to again.
     */
    public function isAlive(): bool
    {
        return $this->job !== null;
    }

    /**
     * Check, without blocking, whether the dispatched unit has finished and, if
     * so, harvest its result; if the worker has died without finishing it,
     * report the unit as crashed instead.
     *
     * Either way, the events that the worker has streamed since the previous
     * poll are drained first and handed, one frame at a time, to the given
     * callback, so that the caller can report progress while the unit is still
     * running. With the events of a frame, the callback is handed what the
     * worker process wrote to its standard output, and what it wrote to its
     * standard error, before it wrote the frame and after it wrote the
     * previous one: what a test prints while its output is not buffered, and
     * what the methods that are called before the first test of a test class
     * print, for instance.
     *
     * Returns null while the unit is still running. The caller is expected to
     * call this repeatedly, sleeping briefly between rounds, until it returns a
     * completed unit.
     *
     * @param callable(WorkUnit, EventCollection, string, string):void $onStreamedEvents
     */
    public function poll(callable $onStreamedEvents): ?CompletedWorkUnit
    {
        assert($this->currentUnit !== null);

        // Completion is snapshotted before the stream is drained: the done
        // file is created only after the last frame has been written, so a
        // stream that is drained after the done file was seen is known to have
        // been read in its entirety.
        $done = is_file($this->currentDoneFile());

        foreach ($this->drainStreamedEvents($done) as [$events, $output, $errorOutput]) {
            $onStreamedEvents($this->currentUnit, $events, $output, $errorOutput);
        }

        if ($done) {
            return $this->finished();
        }

        if ($this->job === null || !$this->job->isRunning()) {
            // The worker process may have written to its event stream after
            // the stream was drained above and before it died: the events of a
            // test that finished just before the worker process died, for
            // instance. It can write no more now, so what is left of the stream
            // is read in its entirety; a frame that the worker process did not
            // finish writing is left unread.
            foreach ($this->drainStreamedEvents(true) as [$events, $output, $errorOutput]) {
                $onStreamedEvents($this->currentUnit, $events, $output, $errorOutput);
            }

            return $this->crashed();
        }

        return null;
    }

    /**
     * Ask the worker process to halt the unit it is executing, because the
     * results collected so far call for the test runner to stop
     * (--stop-on-*): the worker process lets the test that is running finish,
     * starts no further test, and runs the methods that run after the last
     * test of the class, as the sequential test runner does when it stops
     * (see worker.tpl). The request is made through a file, as the commands
     * are, and the worker process then reports completion as usual.
     *
     * Should the file not be writable, the worker process is terminated
     * instead, so that the run stops nonetheless.
     */
    public function requestHalt(): void
    {
        if (file_put_contents($this->currentHaltFile(), '') === false) {
            // @codeCoverageIgnoreStart
            $this->kill();
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * Terminate the worker process immediately, abandoning the unit it is
     * executing: the unit's result is neither awaited nor harvested. Used
     * when the deadline of a time limit for the test run has passed, also
     * while the test runner waits for a unit that it asked to halt.
     */
    public function kill(): void
    {
        if ($this->job !== null) {
            $this->job->terminate();

            $this->job = null;
        }

        $this->deleteCurrentUnitFiles();

        $this->clearCurrentUnit();

        $this->unlock();
    }

    /**
     * Terminate the worker process while it is executing a unit that has to be
     * abandoned because the time limit for the test run has been exceeded,
     * and return that unit. The events that the worker has streamed since the
     * previous poll are handed to the given callback first, so that the tests
     * that finished before the worker was terminated are reported.
     *
     * @param callable(WorkUnit, EventCollection, string, string):void $onStreamedEvents
     */
    public function abort(callable $onStreamedEvents): WorkUnit
    {
        $unit = $this->currentUnit;

        assert($unit !== null);

        foreach ($this->drainStreamedEvents(false) as [$events, $output, $errorOutput]) {
            $onStreamedEvents($unit, $events, $output, $errorOutput);
        }

        $this->kill();

        return $unit;
    }

    /**
     * Stop the worker process gracefully: the worker shuts down the
     * extensions that were bootstrapped in it and exits. The warnings that a
     * failed bootstrap or a failed shutdown of an extension produced are
     * reported through a result file, whose content is trusted only when it
     * carries the nonce of the stop command, and are returned: every worker
     * process bootstraps the same extensions, so the caller reports each
     * warning once rather than once per worker process (see WorkerPool).
     *
     * @return list<non-empty-string>
     */
    public function stop(): array
    {
        $job = $this->job;

        if ($job === null) {
            $this->unlock();

            return [];
        }

        assert($this->directory !== null);

        $nonce      = bin2hex(random_bytes(16));
        $resultFile = $this->directory . DIRECTORY_SEPARATOR . 'stop';

        $this->sendCommand(
            CommandStream::encode(
                [
                    'command'    => 'stop',
                    'resultFile' => $resultFile,
                    'nonce'      => $nonce,
                ],
            ),
        );

        $result = $job->wait();

        EventFacade::emitter()->childProcessFinished(
            ChildProcessReason::ParallelWorker,
            $result->stdout(),
            $result->stderr(),
            $result->exitCode(),
            $result->signal(),
        );

        $this->job = null;

        $warnings = $this->extensionWarnings($resultFile, $nonce);

        $this->unlock();

        return $warnings;
    }

    /**
     * Read the frames that the worker has appended to its event stream file
     * since the previous read (see EventStream for the format) and decode each
     * one into the collection of events it carries.
     *
     * When $streamIsComplete is true, the worker has signalled completion and
     * no further writes can happen; trailing bytes that do not form a complete
     * frame then taint the stream, in addition to the conditions under which
     * EventStream itself reports taint. A tainted stream is not read any
     * further, and finished() reports the unit as compromised instead of
     * trusting its result.
     *
     * @return list<array{0: EventCollection, 1: string, 2: string}>
     */
    private function drainStreamedEvents(bool $streamIsComplete): array
    {
        $streamFile = $this->currentStreamFile();

        if ($this->currentStreamTainted || !is_file($streamFile)) {
            return [];
        }

        // While the worker is still running, the stream is only read when the
        // file has grown since the previous poll: a poll then costs a stat
        // rather than a re-read and re-scan of a partially written frame at
        // the file's tail. Once the worker has signalled completion, the
        // remainder is always read, so trailing bytes that never became a
        // complete frame are detected.
        clearstatcache(true, $streamFile);

        $size = filesize($streamFile);

        if (!$streamIsComplete && ($size === false || $size <= $this->currentStreamSeenBytes)) {
            return [];
        }

        if ($size !== false) {
            $this->currentStreamSeenBytes = $size;
        }

        $data = file_get_contents($streamFile, false, null, $this->currentStreamOffset);

        if ($data === false || $data === '') {
            return [];
        }

        $result = EventStream::readFrames($data, $this->currentNonce);

        $this->currentStreamOffset += $result['bytesConsumed'];

        if ($result['tainted']) {
            $this->currentStreamTainted = true;
        }

        if ($streamIsComplete && $result['bytesConsumed'] < strlen($data)) {
            $this->currentStreamTainted = true;
        }

        $frames = [];

        foreach ($result['frames'] as $frame) {
            $frames[] = [
                $frame['events'],
                $this->outputUpTo($frame['outputLength']),
                $this->errorOutputUpTo($frame['errorOutputLength']),
            ];
        }

        return $frames;
    }

    /**
     * What the worker process wrote to its standard output that was not
     * handed over yet, up to the given length of what it wrote to it.
     *
     * @param non-negative-int $length
     */
    private function outputUpTo(int $length): string
    {
        if ($this->job === null) {
            // @codeCoverageIgnoreStart
            return '';
            // @codeCoverageIgnoreEnd
        }

        $length = min($length, $this->job->outputLength());

        if ($length <= $this->currentOutputOffset) {
            return '';
        }

        $output = $this->job->outputBetween($this->currentOutputOffset, $length);

        $this->currentOutputOffset = $length;

        return $output;
    }

    /**
     * What the worker process wrote to its standard error that was not
     * handed over yet, up to the given length of what it wrote to it.
     *
     * @param non-negative-int $length
     */
    private function errorOutputUpTo(int $length): string
    {
        if ($this->job === null) {
            // @codeCoverageIgnoreStart
            return '';
            // @codeCoverageIgnoreEnd
        }

        $length = min($length, $this->job->errorOutputLength());

        if ($length <= $this->currentErrorOutputOffset) {
            return '';
        }

        $errorOutput = $this->job->errorOutputBetween($this->currentErrorOutputOffset, $length);

        $this->currentErrorOutputOffset = $length;

        return $errorOutput;
    }

    /**
     * @param array{0: int, 1: int} $offset
     * @param non-empty-string      $resultFile
     * @param non-empty-string      $doneFile
     * @param non-empty-string      $streamFile
     * @param non-empty-string      $haltFile
     * @param non-empty-string      $nonce
     *
     * @throws WorkerException
     *
     * @return array<string, mixed>
     */
    private function testClassCommand(TestClassWorkUnit $unit, array $offset, string $resultFile, string $doneFile, string $streamFile, string $haltFile, string $nonce): array
    {
        $class = new ReflectionClass($unit->className());
        $file  = $class->getFileName();

        assert($file !== false);

        $tests = [];

        foreach ($unit->tests() as $test) {
            $tests[] = TestDescriptor::from($test, $unit->className());
        }

        return [
            'command'                       => 'runUnit',
            'file'                          => $file,
            'className'                     => $unit->className(),
            'tests'                         => $tests,
            'isPart'                        => $unit->part() !== null,
            'offsetSeconds'                 => $offset[0],
            'offsetNanoseconds'             => $offset[1],
            'eventsRequiredByParentProcess' => $this->requiredEvents,
            'resultFile'                    => $resultFile,
            'doneFile'                      => $doneFile,
            'streamFile'                    => $streamFile,
            'haltFile'                      => $haltFile,
            'nonce'                         => $nonce,
        ];
    }

    /**
     * Harvest the result of the unit the worker has just reported as finished.
     */
    private function finished(): CompletedWorkUnit
    {
        $unit = $this->currentUnit;

        assert($unit !== null);
        assert($this->currentResultFile !== null);

        $serializedResult = file_get_contents($this->currentResultFile);

        // What the worker process wrote after the last test of the unit had
        // finished: what the methods that are called after the last test of
        // a test class print, for instance.
        $output      = '';
        $errorOutput = '';

        if ($this->job !== null) {
            $output      = $this->outputUpTo($this->job->outputLength());
            $errorOutput = $this->errorOutputUpTo($this->job->errorOutputLength());
        }

        $this->deleteCurrentUnitFiles();

        if ($serializedResult === false) {
            // @codeCoverageIgnoreStart
            $serializedResult = '';
            // @codeCoverageIgnoreEnd
        }

        // A unit whose event stream failed verification is not trusted, even
        // though its result envelope may verify: the events already forwarded
        // from the stream and the events in the envelope are two parts of one
        // result, and part of it was interfered with.
        if ($this->currentStreamTainted) {
            // The worker process itself is not reusable either: something
            // interfered with its communication channel, so nothing further
            // that arrives through it can be trusted. Terminating and reaping
            // it here makes the pool treat this worker like one that died —
            // a retry of the unit, if one is allowed, boots a fresh worker
            // process instead of asserting that this one has no job.
            if ($this->job !== null) {
                $this->job->terminate();

                $this->job = null;
            }

            $completed = CompletedWorkUnit::fromCrash(
                $unit,
                sprintf(
                    'The event stream of the worker process running %s was tampered with or written by an unexpected process',
                    $unit->name(),
                ),
            );

            $this->clearCurrentUnit();

            return $completed;
        }

        assert($this->currentNonce !== null);

        $completed = CompletedWorkUnit::fromEnvelope(
            $unit,
            $serializedResult,
            $this->currentNonce,
            $output,
            $errorOutput,
        );

        $this->clearCurrentUnit();

        return $completed;
    }

    /**
     * Record that the worker died while running the dispatched unit and reap
     * the dead process so that it is not used again. What the worker wrote
     * while it was running the unit, its exit code, and the signal that
     * terminated it are kept with the crash, as they may tell why the worker
     * died.
     */
    private function crashed(): CompletedWorkUnit
    {
        $unit = $this->currentUnit;

        assert($unit !== null);

        $this->deleteCurrentUnitFiles();

        $output   = '';
        $exitCode = null;
        $signal   = null;

        if ($this->job !== null) {
            $result = $this->job->wait();

            $output   = trim(substr($result->stdout(), $this->currentOutputOffset) . substr($result->stderr(), $this->currentErrorOutputOffset));
            $exitCode = $result->exitCode();
            $signal   = $result->signal();

            $this->job = null;
        }

        $completed = CompletedWorkUnit::fromCrash($unit, null, $output, $exitCode, $signal);

        $this->clearCurrentUnit();

        return $completed;
    }

    /**
     * The warnings that the worker reported for the extensions whose bootstrap
     * or shutdown failed. A result file that is missing, or whose content does not carry
     * the nonce of the stop command or does not decode to a list of strings,
     * reports none.
     *
     * @param non-empty-string $nonce
     *
     * @return list<non-empty-string>
     */
    private function extensionWarnings(string $resultFile, string $nonce): array
    {
        $result = false;

        if (is_file($resultFile)) {
            $result = file_get_contents($resultFile);
        }

        if ($result === false || !str_starts_with($result, $nonce)) {
            // A worker writes this file before it exits, and stop() is not
            // reached for a worker whose death the parent has already
            // observed; only a worker that died unnoticed leaves the file
            // unwritten, which a test cannot arrange through this class.
            // @codeCoverageIgnoreStart
            return [];
            // @codeCoverageIgnoreEnd
        }

        $warnings = @unserialize(substr($result, strlen($nonce)), ['allowed_classes' => false]);

        if (!is_array($warnings) || !array_is_list($warnings)) {
            // The worker serializes a list of strings, so a payload that
            // carries the nonce of the stop command and yet decodes to
            // anything else cannot have been written by it.
            // @codeCoverageIgnoreStart
            return [];
            // @codeCoverageIgnoreEnd
        }

        $valid = [];

        foreach ($warnings as $warning) {
            if (is_string($warning) && $warning !== '') {
                $valid[] = $warning;
            }
        }

        return $valid;
    }

    /**
     * The companion files of the current unit's result file: the worker
     * creates the done file after it has fully written the result file, and
     * appends the frames of streamed events to the stream file; this process
     * creates the halt file to ask the worker to halt the unit. Their names
     * are derived from the result file's, so only that one is stored.
     */
    private function currentDoneFile(): string
    {
        assert($this->currentResultFile !== null);

        return $this->currentResultFile . '.done';
    }

    private function currentStreamFile(): string
    {
        assert($this->currentResultFile !== null);

        return $this->currentResultFile . '.stream';
    }

    private function currentHaltFile(): string
    {
        assert($this->currentResultFile !== null);

        return $this->currentResultFile . '.halt';
    }

    private function deleteCurrentUnitFiles(): void
    {
        if ($this->currentResultFile === null) {
            return;
        }

        // A unit does not necessarily leave every one of these files behind: a
        // unit whose tests were all skipped before they started streams no
        // event, for instance. The files are checked for rather than deleted
        // with errors suppressed, because an error handler that the bootstrap
        // script registered is called for a suppressed error, too, and may
        // turn it into an exception that aborts the test run.
        foreach ([$this->currentDoneFile(), $this->currentStreamFile(), $this->currentHaltFile(), $this->currentResultFile] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function clearCurrentUnit(): void
    {
        $this->currentUnit              = null;
        $this->currentNonce             = null;
        $this->currentResultFile        = null;
        $this->currentStreamOffset      = 0;
        $this->currentStreamSeenBytes   = 0;
        $this->currentStreamTainted     = false;
        $this->currentOutputOffset      = 0;
        $this->currentErrorOutputOffset = 0;
    }

    /**
     * Take the lock that tells the worker process that this process is still
     * there, unless it has already been taken for an earlier worker process
     * of this worker. The lock file is opened with the close-on-exec flag:
     * a worker process that inherited it would hold the lock itself and
     * never find out that this process is gone.
     *
     * @throws WorkerException
     */
    private function lock(): void
    {
        if ($this->lock !== null) {
            return;
        }

        $directory = Filesystem::createPrivateTemporaryDirectory();

        if ($directory === false) {
            // @codeCoverageIgnoreStart
            throw new WorkerException('Unable to create temporary directory for the worker');
            // @codeCoverageIgnoreEnd
        }

        $lockFile = $directory . DIRECTORY_SEPARATOR . 'lock';
        $lock     = fopen($lockFile, 'ce');

        if ($lock === false || !flock($lock, LOCK_EX)) {
            // @codeCoverageIgnoreStart
            throw new WorkerException('Unable to lock the worker lock file');
            // @codeCoverageIgnoreEnd
        }

        $this->directory       = $directory;
        $this->dispatchedUnits = 0;
        $this->lock            = $lock;
        $this->lockFile        = $lockFile;
        $this->commandFile     = $directory . DIRECTORY_SEPARATOR . 'command';
    }

    /**
     * Release the lock, once the worker process is gone, and delete the
     * directory with the files through which this process and the worker
     * process communicated.
     */
    private function unlock(): void
    {
        if ($this->lock === null) {
            return;
        }

        assert($this->directory !== null);

        flock($this->lock, LOCK_UN);
        fclose($this->lock);

        Filesystem::deleteDirectoryWithFiles($this->directory);

        $this->directory   = null;
        $this->lock        = null;
        $this->lockFile    = null;
        $this->commandFile = null;
    }

    /**
     * Hand a command to the worker process: the command is written to a
     * temporary file that is then renamed to the command file, so that the
     * worker process never reads a command that has only partly been written.
     *
     * @throws WorkerException
     */
    private function sendCommand(string $encodedCommand): void
    {
        assert($this->commandFile !== null);

        if (file_put_contents($this->commandFile . '.tmp', $encodedCommand) === false ||
            !rename($this->commandFile . '.tmp', $this->commandFile)) {
            // @codeCoverageIgnoreStart
            throw new WorkerException('Unable to write a command for the worker process');
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @throws WorkerException
     *
     * @return non-empty-string
     */
    private function buildWorkerCode(): string
    {
        if (CodeCoverage::instance()->isActive()) {
            $coverage = 'true';
        } else {
            // @codeCoverageIgnoreStart
            $coverage = 'false';
            // @codeCoverageIgnoreEnd
        }

        // What the bootstrap script executes in the worker process is
        // recorded when test impact data is recorded, as it is in the main
        // process (see PHPUnit\TextUI\Application): it is what the tests
        // that the worker process runs find when they start.
        $beforeBootstrap = '';

        if (CodeCoverage::instance()->isRecordingTestImpactData()) {
            $beforeBootstrap = '\\' . CodeCoverage::class . '::instance()->startRecordingWhatIsExecutedOutsideOfTests(ConfigurationRegistry::get(), \\' . CodeCoverageFilterRegistry::class . '::instance());' . PHP_EOL;
        }

        // The code of PHPUnit is preloaded after the code coverage driver was
        // created, as it is in the main process: the driver only leaves out
        // code that was compiled after it was told which code is first-party
        // code.
        if (CodeCoverage::instance()->isActive()) {
            $beforeBootstrap .= '\\' . CodeCoverage::class . '::instance()->createDriverForCodeCoverageReport(ConfigurationRegistry::get(), \\' . CodeCoverageFilterRegistry::class . '::instance());' . PHP_EOL;
        }

        $beforeBootstrap .= '\\' . Preloader::class . '::preload();';

        if (CodeCoverage::instance()->testRunConsistsOfASingleTest()) {
            $testRunConsistsOfASingleTest = 'true';
        } else {
            $testRunConsistsOfASingleTest = 'false';
        }

        try {
            $loadConfigurationFragment = ChildProcessBootstrap::loadConfigurationFragment();
            $configurationFragment     = ChildProcessBootstrap::configurationFragment($beforeBootstrap);
            // @codeCoverageIgnoreStart
        } catch (ProcessIsolationException $e) {
            throw new WorkerException('Unable to write the worker configuration to a temporary file');
            // @codeCoverageIgnoreEnd
        }

        $template = new Template(__DIR__ . '/templates/worker.tpl');

        $template->setVar(
            [
                'childProcessHead'               => ChildProcessBootstrap::headFragment(''),
                'childProcessLoadConfiguration'  => $loadConfigurationFragment,
                'childProcessConfiguration'      => $configurationFragment,
                'collectCodeCoverageInformation' => $coverage,
                'testRunConsistsOfASingleTest'   => $testRunConsistsOfASingleTest,
                'testClassFiles'                 => var_export(TestSuiteLoader::loadedSuiteClassFiles(), true),
                'workerDirectory'                => var_export($this->directory, true),
                'commandFile'                    => var_export($this->commandFile, true),
                'lockFile'                       => var_export($this->lockFile, true),
            ],
        );

        $code = $template->render();

        assert($code !== '');

        return $code;
    }
}
