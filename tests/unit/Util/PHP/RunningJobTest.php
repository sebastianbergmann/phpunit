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

use function array_merge;
use function file_get_contents;
use function hrtime;
use function sprintf;
use function stream_select;
use function strlen;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function usleep;
use function var_export;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Large;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ChildProcessResultProcessor;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TestRunner\TestResult\PassedTests;
use RuntimeException;

#[CoversClass(RunningJob::class)]
#[UsesClass(JobRunner::class)]
#[UsesClass(Job::class)]
#[UsesClass(Result::class)]
#[Large]
final class RunningJobTest extends TestCase
{
    public function testCollectsOutputOfASingleStartedJob(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $job->closeStdin();

        $result = $job->wait();

        $this->assertSame('out', $result->stdout());
        $this->assertSame('err', $result->stderr());

        // Reaping the same job again returns the memoized result instead of
        // closing the already-closed process a second time.
        $this->assertSame($result, $job->wait());
    }

    public function testTerminatesAJobWithoutWaitingForItToFinish(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
sleep(10);

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $job->terminate();

        $this->assertFalse($job->isRunning());

        // Terminating a job that has already been reaped is a no-op.
        $job->terminate();
    }

    #[RequiresPhpExtension('pcntl')]
    public function testForcesTerminationOfAJobThatIgnoresTheTerminationSignal(): void
    {
        $readyFile = tempnam(sys_get_temp_dir(), 'phpunit_');

        $this->assertNotFalse($readyFile);

        $job = $this->jobRunner()->start(
            new Job(
                sprintf(
                    <<<'EOT'
<?php declare(strict_types=1);
pcntl_signal(SIGTERM, SIG_IGN);
file_put_contents(%s, 'ready');
sleep(60);

EOT,
                    var_export($readyFile, true),
                ),
                ChildProcessReason::ParallelWorker,
            ),
        );

        // The job is terminated only once it has reported that it ignores the
        // termination signal, so that the signal is guaranteed to be without
        // effect and termination has to be forced.
        while (file_get_contents($readyFile) !== 'ready') {
            usleep(1000);
        }

        $job->terminate();

        $this->assertFalse($job->isRunning());

        @unlink($readyFile);
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testDoesNotWaitForAProcessThatInheritedTheOutputPipeWhenTerminatingAJob(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
// The background process inherits this process' standard output and keeps
// its write end open long after this process is gone; draining the pipe
// until end-of-file would block until the background process exits.
system('sleep 30 &');
sleep(30);

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $start = hrtime(true);

        $job->terminate();

        $this->assertFalse($job->isRunning());
        $this->assertLessThan(30, (hrtime(true) - $start) / 1000000000);
    }

    public function testReportsWhetherTheProcessIsStillRunning(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fgets(STDIN);

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        // The job blocks reading from its standard input, so it is still
        // running until input arrives.
        $this->assertTrue($job->isRunning());

        $job->write("go\n");
        $job->closeStdin();
        $job->wait();

        // Once the job has been reaped, its memoized result short-circuits the
        // liveness poll.
        $this->assertFalse($job->isRunning());
    }

    public function testWritesToTheStandardInputOfTheJob(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, fgets(STDIN));

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $this->assertNotNull($job->stdout());

        $job->write("echoed\n");
        $job->closeStdin();

        $this->assertSame("echoed\n", $job->wait()->stdout());
    }

    public function testMergesTheErrorStreamIntoTheOutputStreamWhenRequested(): void
    {
        $result = $this->jobRunner()->run(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out-');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $this->assertSame('out-err', $result->stdout());
        $this->assertSame('', $result->stderr());
    }

    public function testReportsHowMuchOutputAJobWhoseOutputIsRedirectedToAFileHasWritten(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out-');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::ParallelWorker,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $job->closeStdin();

        while ($job->isRunning()) {
            usleep(1000);
        }

        $this->assertSame(7, $job->outputLength());

        $job->wait();
    }

    public function testReadsWhatAJobWhoseOutputIsRedirectedToAFileHasWrittenBetweenTwoOffsets(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out-');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::ParallelWorker,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $job->closeStdin();

        while ($job->isRunning()) {
            usleep(1000);
        }

        $this->assertSame('out-', $job->outputBetween(0, 4));
        $this->assertSame('err', $job->outputBetween(4, 7));
        $this->assertSame('', $job->outputBetween(4, 4));

        $job->wait();
    }

    public function testKeepsWhatAJobWhoseOutputIsCapturedInFilesWroteToItsStandardErrorApartFromWhatItWroteToItsStandardOutput(): void
    {
        $job = $this->jobRunner()->capturingOutputInFiles()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out-');
fwrite(STDERR, 'err');
fwrite(STDOUT, 'put');

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $job->closeStdin();

        while ($job->isRunning()) {
            usleep(1000);
        }

        $this->assertSame(7, $job->outputLength());
        $this->assertSame(3, $job->errorOutputLength());
        $this->assertSame('out-put', $job->outputBetween(0, 7));
        $this->assertSame('put', $job->outputBetween(4, 7));
        $this->assertSame('err', $job->errorOutputBetween(0, 3));
        $this->assertSame('', $job->errorOutputBetween(3, 3));

        $result = $job->wait();

        $this->assertSame('out-put', $result->stdout());
        $this->assertSame('err', $result->stderr());
    }

    public function testReportsNoErrorOutputForAJobWhoseOutputIsRedirectedToOneFile(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::ParallelWorker,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $job->closeStdin();

        while ($job->isRunning()) {
            usleep(1000);
        }

        $this->assertSame(0, $job->errorOutputLength());
        $this->assertSame('', $job->errorOutputBetween(0, 3));

        $job->wait();
    }

    public function testReadsNoOutputOfAJobWhoseOutputIsReadFromPipes(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out');

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $this->assertSame('', $job->outputBetween(0, 3));

        $job->closeStdin();
        $job->wait();
    }

    public function testReportsNoOutputLengthForAJobWhoseOutputIsReadFromPipes(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out');

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $this->assertSame(0, $job->outputLength());

        $job->closeStdin();
        $job->wait();
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testInvokesACallbackWhileWaitingForTheProcessToTerminate(): void
    {
        $job = $this->jobRunner()->startAsync(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
usleep(100000);
fwrite(STDOUT, 'out');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $invocations = 0;

        $result = $job->waitInvoking(
            static function () use (&$invocations): void
            {
                $invocations++;
            },
        );

        $this->assertGreaterThan(0, $invocations);
        $this->assertSame('out', $result->stdout());
        $this->assertSame('err', $result->stderr());
        $this->assertFalse($job->isRunning());
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testReadsTheOutputOfTheProcessWhileWaitingForItToTerminate(): void
    {
        // The process writes more than a pipe's buffer holds to both of its
        // output streams: were they not read while the process runs, it would
        // block on a full pipe and never terminate. On Windows, where a pipe
        // cannot be read without blocking, waitInvoking() waits as wait()
        // does, which reads one stream to its end before the other, and the
        // process blocks on the other stream's full pipe.
        $job = $this->jobRunner()->startAsync(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, str_repeat('o', 1048576));
fwrite(STDERR, str_repeat('e', 1048576));

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $start = hrtime(true);

        $result = $job->waitInvoking(
            static function () use ($job, $start): void
            {
                if (hrtime(true) - $start > 10000000000) {
                    $job->terminate();

                    throw new RuntimeException('The process did not terminate');
                }
            },
        );

        $this->assertSame(1048576, strlen($result->stdout()));
        $this->assertSame(1048576, strlen($result->stderr()));
    }

    public function testReadsTheOutputThatTheProcessWroteToFilesOnceItHasEnded(): void
    {
        $job = $this->jobRunner()->capturingOutputInFiles()->startAsync(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'out');
fwrite(STDERR, 'err');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        // The output is in files, so there are no pipes to read from while the
        // process runs.
        $this->assertSame([], $job->readableStreams());

        $result = $job->wait();

        $this->assertSame('out', $result->stdout());
        $this->assertSame('err', $result->stderr());
    }

    public function testRecordsTheExitCodeOfAJobThatEndedNormally(): void
    {
        $result = $this->jobRunner()->run(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
exit(5);

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $this->assertSame(5, $result->exitCode());
        $this->assertNull($result->signal());
    }

    public function testRecordsTheExitCodeOfAJobWhoseOutputIsNotReadFromPipes(): void
    {
        $result = $this->jobRunner()->run(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fclose(STDOUT);
fclose(STDERR);
usleep(50000);
exit(5);

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $this->assertSame(5, $result->exitCode());
        $this->assertNull($result->signal());
    }

    #[RequiresPhpExtension('posix')]
    public function testRecordsTheSignalThatTerminatedAJob(): void
    {
        $result = $this->jobRunner()->run(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
posix_kill(getmypid(), 9);

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $this->assertNull($result->exitCode());
        $this->assertSame(9, $result->signal());
    }

    public function testTerminatesJobThatIsStillRunningAtDeadline(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print 'output';

sleep(60);

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $job->closeStdin();

        $start  = hrtime(true);
        $result = $job->wait($start + 500_000_000);

        $this->assertTrue($result->wasTerminatedAtDeadline());
        $this->assertSame('output', $result->stdout());
        $this->assertLessThan(30_000_000_000, hrtime(true) - $start);
    }

    public function testDoesNotTerminateJobThatEndsBeforeDeadline(): void
    {
        $job = $this->jobRunner()->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print 'output';

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                null,
                true,
            ),
        );

        $job->closeStdin();

        $result = $job->wait(hrtime(true) + 60_000_000_000);

        $this->assertFalse($result->wasTerminatedAtDeadline());
        $this->assertSame('output', $result->stdout());
        $this->assertSame(0, $result->exitCode());
    }

    public function testCanDriveSeveralJobsThroughASingleSelectLoop(): void
    {
        $runner = $this->jobRunner();

        $jobs = [
            $runner->start($this->jobPrinting('first')),
            $runner->start($this->jobPrinting('second')),
            $runner->start($this->jobPrinting('third')),
        ];

        foreach ($jobs as $job) {
            $job->closeStdin();
        }

        do {
            $readable = [];

            foreach ($jobs as $job) {
                $readable = array_merge($readable, $job->readableStreams());
            }

            if ($readable === []) {
                break;
            }

            $write  = [];
            $except = [];

            if (@stream_select($readable, $write, $except, 2) === false) {
                break;
            }

            foreach ($jobs as $job) {
                $job->consume();
            }
        } while (true);

        $output = [];

        foreach ($jobs as $job) {
            $output[] = $job->wait()->stdout();
        }

        $this->assertSame(['first', 'second', 'third'], $output);
    }

    private function jobPrinting(string $token): Job
    {
        return new Job(
            <<<EOT
<?php declare(strict_types=1);
usleep(50000);
fwrite(STDOUT, '{$token}');

EOT,
            ChildProcessReason::ParallelWorker,
        );
    }

    private function jobRunner(): JobRunner
    {
        return new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );
    }
}
