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

use const E_ALL;
use function error_reporting;
use function hrtime;
use function putenv;
use function restore_error_handler;
use function set_error_handler;
use function str_repeat;
use function strlen;
use function usleep;
use Generator;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ChildProcessResultProcessor;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TestRunner\TestResult\PassedTests;

#[CoversClass(JobRunner::class)]
#[UsesClass(Job::class)]
#[UsesClass(Result::class)]
#[UsesClass(RunningJob::class)]
#[Small]
final class JobRunnerTest extends TestCase
{
    public static function provider(): Generator
    {
        yield 'output to stdout' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'test');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        ];

        yield 'output to stderr' => [
            new Result('', 'test', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDERR, 'test');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        ];

        yield 'output to stdout and stderr' => [
            new Result('test-stdout', 'test-stderr', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'test-stdout');
fwrite(STDERR, 'test-stderr');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        ];

        yield 'stderr redirected to stdout' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDERR, 'test');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                null,
                true,
            ),
        ];

        yield 'configured environment variables' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print getenv('test');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                ['test' => 'test'],
            ),
        ];

        yield 'arguments' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1];

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                ['test'],
            ),
        ];

        yield 'input from stdin' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print file_get_contents('php://stdin');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                [],
                'test',
            ),
        ];

        yield 'arguments that start with a dash' => [
            new Result('--option -o', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1] . ' ' . $argv[2];

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                ['--option', '-o'],
            ),
        ];

        yield 'arguments that start with a dash and input from stdin' => [
            new Result('--option -o test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1] . ' ' . $argv[2] . ' ' . file_get_contents('php://stdin');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                [],
                [],
                ['--option', '-o'],
                'test',
            ),
        ];

        $obfuscationRegex = '(?i)(?:(?:"|%22)?)(?:(?:old[-_]?|new[-_]?)?p(?:ass)?w(?:or)?d(?:1|2)?|pass(?:[-_]?phrase)?|secret|(?:api_?|private_?|public_?|access_?|secret_?)key(?:_?id)?|token|consumer_?(?:id|key|secret)|sign(?:ed|ature)?|auth(?:entication|orization)?)(?:(?:\s|%20)*(?:=|%3D)[^&]+|(?:"|%22)(?:\s|%20)*(?::|%3A)(?:\s|%20)*(?:"|%22)(?:%2[^2]|%[^2]|[^"%])+(?:"|%22))|bearer(?:\s|%20)+[a-z0-9\._\-]+|token(?::|%3A)[a-z0-9]{13}|gh[opsu]_[0-9a-zA-Z]{36}|ey[I-L](?:[\w=-]|%3D)+\.ey[I-L](?:[\w=-]|%3D)+(?:\.(?:[\w.+\/=-]|%3D|%2F|%2B)+)?|-{5}BEGIN(?:[a-z\s]|%20)+PRIVATE(?:\s|%20)KEY-{5}[^\-]+-{5}END(?:[a-z\s]|%20)+PRIVATE(?:\s|%20)KEY(?:-{5})?(?:\n|%0A)?';

        yield 'PHP setting value containing INI metacharacters' => [
            new Result($obfuscationRegex, '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string=' . $obfuscationRegex],
            ),
        ];

        yield 'PHP setting without value' => [
            new Result('1', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string'],
            ),
        ];

        // https://github.com/sebastianbergmann/environment/issues/64
        $valueContainingEquals = 'phpstorm://open?file=%f&line=%l';

        yield 'PHP setting value containing equals sign' => [
            new Result($valueContainingEquals, '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string=' . $valueContainingEquals],
            ),
        ];

        $valueContainingTilde = 'C:\Users\RUNNER~1\AppData\Local\Temp';

        yield 'PHP setting value containing tilde' => [
            new Result($valueContainingTilde, '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string=' . $valueContainingTilde],
            ),
        ];

        $valueContainingParentheses = 'C:\Program Files (x86)\PHP';

        yield 'PHP setting value containing parentheses' => [
            new Result($valueContainingParentheses, '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string=' . $valueContainingParentheses],
            ),
        ];

        yield 'PHP setting that configures xdebug.mode' => [
            new Result('test', '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print 'test';

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['xdebug.mode=off'],
            ),
        ];

        $valueContainingConsecutiveBackslashes = '\\\\server\\share (x86)';

        yield 'PHP setting value containing consecutive backslashes' => [
            new Result($valueContainingConsecutiveBackslashes, '', 0, null),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
                ['highlight.string=' . $valueContainingConsecutiveBackslashes],
            ),
        ];
    }

    /**
     * @return Generator<non-empty-string, array{non-negative-int, non-negative-int, bool, non-empty-string}>
     */
    public static function largeOutputProvider(): Generator
    {
        yield 'stderr' => [
            0,
            1048576,
            false,
            <<<'EOT'
fwrite(STDERR, str_repeat('e', 1048576));
EOT,
        ];

        yield 'stdout and stderr' => [
            1048576,
            1048576,
            false,
            <<<'EOT'
for ($i = 0; $i < 128; $i++) {
    fwrite(STDOUT, str_repeat('o', 8192));
    fwrite(STDERR, str_repeat('e', 8192));
}
EOT,
        ];

        yield 'stderr after stdout was closed' => [
            0,
            1048576,
            false,
            <<<'EOT'
fclose(STDOUT);
usleep(100000);
fwrite(STDERR, str_repeat('e', 1048576));
EOT,
        ];

        yield 'stderr redirected to stdout' => [
            1048576,
            0,
            true,
            <<<'EOT'
fwrite(STDERR, str_repeat('o', 1048576));
EOT,
        ];
    }

    /**
     * @return Generator<non-empty-string, array{non-negative-int, non-empty-string}>
     */
    public static function largeInputAndOutputProvider(): Generator
    {
        yield 'output before input is read' => [
            1048576,
            <<<'EOT'
print str_repeat('o', 1048576);
stream_get_contents(STDIN);
EOT,
        ];

        yield 'output while input is read' => [
            1048576,
            <<<'EOT'
while (!feof(STDIN)) {
    print str_repeat('o', strlen(fread(STDIN, 8192)));
}
EOT,
        ];
    }

    #[DataProvider('provider')]
    public function testRunsJobInSeparateProcess(Result $expected, Job $job): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $result = $jobRunner->run($job);

        $this->assertSame($expected->stdout(), $result->stdout());
        $this->assertSame($expected->stderr(), $result->stderr());
        $this->assertSame($expected->exitCode(), $result->exitCode());
        $this->assertSame($expected->signal(), $result->signal());
    }

    public function testStartsJobAsProcessWhoseStandardInputRemainsOpen(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $running = $jobRunner->start(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, fgets(STDIN));

EOT,
                ChildProcessReason::ParallelWorker,
            ),
        );

        $running->write("echoed\n");
        $running->closeStdin();

        $this->assertSame("echoed\n", $running->wait()->stdout());
    }

    #[TestDox('Child process inherits the environment of the parent process, not the contents of $_SERVER')]
    public function testForwardsEnvironmentVariablesButNotServerVariables(): void
    {
        $server = $_SERVER;

        $_SERVER['__test_server_variable'] = 'from server';

        putenv('__test_environment_variable=from environment');

        try {
            $jobRunner = new JobRunner(
                new ChildProcessResultProcessor(
                    new Facade,
                    $this->createStub(Emitter::class),
                    new PassedTests,
                    new CodeCoverage($this->createStub(Emitter::class)),
                ),
                $this->createStub(Emitter::class),
            );

            $result = $jobRunner->run(
                new Job(
                    <<<'EOT'
<?php declare(strict_types=1);
var_dump(getenv('__test_server_variable'), getenv('__test_environment_variable'), getenv('test'));

EOT,
                    ChildProcessReason::TestRequiringProcessIsolation,
                    [],
                    ['test' => 'test'],
                ),
            );

            $this->assertSame("bool(false)\nstring(16) \"from environment\"\nstring(4) \"test\"\n", $result->stdout());
        } finally {
            $_SERVER = $server;

            putenv('__test_environment_variable');
        }
    }

    public function testEmitsEventWhenChildProcessIsStarted(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('childProcessStarted')
            ->with(ChildProcessReason::TestRequiringProcessIsolation)
            ->seal();

        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $emitter,
        );

        $result = $jobRunner->run(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print 'started';

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $this->assertSame('started', $result->stdout());
    }

    /**
     * The child process writes more than fits into the buffer of a pipe. If it
     * blocks because nobody reads from that pipe then SIGALRM terminates it so
     * that this test fails instead of waiting forever.
     *
     * @see https://github.com/sebastianbergmann/phpunit/issues/5993
     */
    #[DataProvider('largeOutputProvider')]
    #[RequiresPhpExtension('pcntl')]
    public function testDoesNotDeadlockWhenJobWritesLargeAmountOfOutput(int $stdoutLength, int $stderrLength, bool $redirectErrors, string $code): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $job = new Job(
            '<?php declare(strict_types=1); pcntl_alarm(10); ' . $code,
            ChildProcessReason::TestRequiringProcessIsolation,
            [],
            [],
            [],
            null,
            $redirectErrors,
        );

        $result = $jobRunner->run($job);

        $this->assertSame($stdoutLength, strlen($result->stdout()));
        $this->assertSame($stderrLength, strlen($result->stderr()));
        $this->assertSame(str_repeat('o', $stdoutLength), $result->stdout());
        $this->assertSame(str_repeat('e', $stderrLength), $result->stderr());
    }

    /**
     * The child process writes more than fits into the buffer of a pipe while
     * more input than fits into the buffer of a pipe is written to it. If both
     * processes wait for each other then SIGALRM terminates the child process
     * so that this test fails instead of waiting forever.
     */
    #[DataProvider('largeInputAndOutputProvider')]
    #[RequiresPhpExtension('pcntl')]
    public function testDoesNotDeadlockWhenJobWritesLargeAmountOfOutputBeforeItHasReadItsInput(int $stdoutLength, string $code): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $job = new Job(
            '<?php declare(strict_types=1); pcntl_alarm(10); ' . $code,
            ChildProcessReason::PhptTest,
            [],
            [],
            [],
            str_repeat('i', 1048576),
            true,
        );

        $result = $jobRunner->run($job);

        $this->assertSame($stdoutLength, strlen($result->stdout()));
        $this->assertSame(str_repeat('o', $stdoutLength), $result->stdout());
    }

    public function testDoesNotTriggerNoticeWhenJobEndsWithoutHavingReadItsInput(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $job = new Job(
            '<?php declare(strict_types=1); print "done";',
            ChildProcessReason::PhptTest,
            [],
            [],
            [],
            str_repeat('i', 1048576),
            true,
        );

        $notices = [];

        // PHPUnit's error handler reduces the level of error reporting, which
        // makes every notice look as if it was suppressed
        $errorReporting = error_reporting(E_ALL);

        set_error_handler(
            static function (int $level, string $message) use (&$notices): true
            {
                if ((error_reporting() & $level) !== 0) {
                    $notices[] = $message;
                }

                return true;
            },
        );

        try {
            $result = $jobRunner->run($job);
        } finally {
            restore_error_handler();
            error_reporting($errorReporting);
        }

        $this->assertSame('done', $result->stdout());
        $this->assertSame([], $notices);
    }

    #[RequiresOperatingSystem('Linux|Darwin')]
    public function testInvokesACallbackWhileWaitingForTheProcessOfAJob(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $job = new Job(
            <<<'EOT'
<?php declare(strict_types=1);
usleep(100000);
print 'waited for';

EOT,
            ChildProcessReason::TestRequiringProcessIsolation,
        );

        $invocations = 0;

        $invoking = $jobRunner->invokingWhileWaiting(
            static function () use (&$invocations): void
            {
                $invocations++;
            },
        );

        $this->assertSame('waited for', $invoking->run($job)->stdout());
        $this->assertGreaterThan(0, $invocations);

        // The job runner that the invoking one was derived from is unchanged.
        $invocationsBefore = $invocations;

        $this->assertSame('waited for', $jobRunner->run($job)->stdout());
        $this->assertSame($invocationsBefore, $invocations);
    }

    public function testCapturesTheOutputOfAProcessItStartsAsynchronouslyInFilesWhenAskedTo(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        )->capturingOutputInFiles();

        // The process writes more than a pipe holds to both of its output
        // streams, and nothing is read from it while it runs: only whether it
        // has ended is polled. The deadline turns a process that blocks on a
        // full pipe into a failure rather than a test that never ends.
        $job = $jobRunner->startAsync(
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, str_repeat('o', 1048576));
fwrite(STDERR, str_repeat('e', 1048576));

EOT,
                ChildProcessReason::TestRequiringProcessIsolation,
            ),
        );

        $deadline = hrtime(true) + 10000000000;

        while ($job->isRunning()) {
            if (hrtime(true) > $deadline) {
                $job->terminate();

                $this->fail('The process did not end');
            }

            usleep(1000);
        }

        $result = $job->wait();

        $this->assertSame(str_repeat('o', 1048576), $result->stdout());
        $this->assertSame(str_repeat('e', 1048576), $result->stderr());
    }

    public function testRejectsPhpSettingValueContainingLineBreak(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage($this->createStub(Emitter::class)),
            ),
            $this->createStub(Emitter::class),
        );

        $job = new Job(
            <<<'EOT'
<?php declare(strict_types=1);

EOT,
            ChildProcessReason::TestRequiringProcessIsolation,
            ["highlight.string=foo\nauto_prepend_file=/tmp/evil.php"],
        );

        $this->expectException(PhpProcessException::class);
        $this->expectExceptionMessageIs('PHP setting "highlight.string" contains a line-break character, which is not permitted');

        $jobRunner->run($job);
    }
}
