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
use function restore_error_handler;
use function set_error_handler;
use function str_repeat;
use function strlen;
use Generator;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\ChildProcessResultProcessor;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TestRunner\TestResult\PassedTests;

#[CoversClass(JobRunner::class)]
#[UsesClass(Job::class)]
#[UsesClass(Result::class)]
#[Small]
final class JobRunnerTest extends TestCase
{
    public static function provider(): Generator
    {
        yield 'output to stdout' => [
            new Result('test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'test');

EOT
            ),
        ];

        yield 'output to stderr' => [
            new Result('', 'test'),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDERR, 'test');

EOT
            ),
        ];

        yield 'output to stdout and stderr' => [
            new Result('test-stdout', 'test-stderr'),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDOUT, 'test-stdout');
fwrite(STDERR, 'test-stderr');

EOT
            ),
        ];

        yield 'stderr redirected to stdout' => [
            new Result('test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
fwrite(STDERR, 'test');

EOT,
                [],
                [],
                [],
                null,
                true,
            ),
        ];

        yield 'configured environment variables' => [
            new Result('test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print getenv('test');

EOT,
                [],
                ['test' => 'test'],
            ),
        ];

        yield 'arguments' => [
            new Result('test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1];

EOT,
                [],
                [],
                ['test'],
            ),
        ];

        yield 'input from stdin' => [
            new Result('test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print file_get_contents('php://stdin');

EOT,
                [],
                [],
                [],
                'test',
            ),
        ];

        yield 'arguments that start with a dash' => [
            new Result('--option -o', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1] . ' ' . $argv[2];

EOT,
                [],
                [],
                ['--option', '-o'],
            ),
        ];

        yield 'arguments that start with a dash and input from stdin' => [
            new Result('--option -o test', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print $argv[1] . ' ' . $argv[2] . ' ' . file_get_contents('php://stdin');

EOT,
                [],
                [],
                ['--option', '-o'],
                'test',
            ),
        ];

        $obfuscationRegex = '(?i)(?:(?:"|%22)?)(?:(?:old[-_]?|new[-_]?)?p(?:ass)?w(?:or)?d(?:1|2)?|pass(?:[-_]?phrase)?|secret|(?:api_?|private_?|public_?|access_?|secret_?)key(?:_?id)?|token|consumer_?(?:id|key|secret)|sign(?:ed|ature)?|auth(?:entication|orization)?)(?:(?:\s|%20)*(?:=|%3D)[^&]+|(?:"|%22)(?:\s|%20)*(?::|%3A)(?:\s|%20)*(?:"|%22)(?:%2[^2]|%[^2]|[^"%])+(?:"|%22))|bearer(?:\s|%20)+[a-z0-9\._\-]+|token(?::|%3A)[a-z0-9]{13}|gh[opsu]_[0-9a-zA-Z]{36}|ey[I-L](?:[\w=-]|%3D)+\.ey[I-L](?:[\w=-]|%3D)+(?:\.(?:[\w.+\/=-]|%3D|%2F|%2B)+)?|-{5}BEGIN(?:[a-z\s]|%20)+PRIVATE(?:\s|%20)KEY-{5}[^\-]+-{5}END(?:[a-z\s]|%20)+PRIVATE(?:\s|%20)KEY(?:-{5})?(?:\n|%0A)?';

        yield 'PHP setting value containing INI metacharacters' => [
            new Result($obfuscationRegex, ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ['highlight.string=' . $obfuscationRegex],
            ),
        ];

        yield 'PHP setting without value' => [
            new Result('1', ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ['highlight.string'],
            ),
        ];

        // https://github.com/sebastianbergmann/environment/issues/64
        $valueContainingEquals = 'phpstorm://open?file=%f&line=%l';

        yield 'PHP setting value containing equals sign' => [
            new Result($valueContainingEquals, ''),
            new Job(
                <<<'EOT'
<?php declare(strict_types=1);
print ini_get('highlight.string');

EOT,
                ['highlight.string=' . $valueContainingEquals],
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
                new CodeCoverage,
            ),
        );

        $result = $jobRunner->run($job);

        $this->assertSame($expected->stdout(), $result->stdout());
        $this->assertSame($expected->stderr(), $result->stderr());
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
                new CodeCoverage,
            ),
        );

        $job = new Job(
            '<?php declare(strict_types=1); pcntl_alarm(10); ' . $code,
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
                new CodeCoverage,
            ),
        );

        $job = new Job(
            '<?php declare(strict_types=1); pcntl_alarm(10); ' . $code,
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
                new CodeCoverage,
            ),
        );

        $job = new Job(
            '<?php declare(strict_types=1); print "done";',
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

    #[WithEnvironmentVariable('PHPUNIT_JOB_RUNNER_TEST', 'inherited')]
    public function testJobWithEnvironmentVariablesInheritsEnvironmentOfParentProcess(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage,
            ),
        );

        $job = new Job(
            <<<'EOT'
<?php declare(strict_types=1);
print getenv('PHPUNIT_JOB_RUNNER_TEST') . ' ' . getenv('test');

EOT,
            [],
            ['test' => 'configured'],
        );

        $result = $jobRunner->run($job);

        $this->assertSame('inherited configured', $result->stdout());
        $this->assertSame('', $result->stderr());
    }

    #[BackupGlobals(true)]
    public function testJobWithEnvironmentVariablesDoesNotInheritServerVariablesOfParentProcess(): void
    {
        $_SERVER['PHPUNIT_JOB_RUNNER_TEST'] = 'not-an-environment-variable';

        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage,
            ),
        );

        $job = new Job(
            <<<'EOT'
<?php declare(strict_types=1);
var_dump(getenv('PHPUNIT_JOB_RUNNER_TEST'));
print getenv('test');

EOT,
            [],
            ['test' => 'configured'],
        );

        $result = $jobRunner->run($job);

        $this->assertSame("bool(false)\nconfigured", $result->stdout());
        $this->assertSame('', $result->stderr());
    }

    public function testRejectsPhpSettingValueContainingLineBreak(): void
    {
        $jobRunner = new JobRunner(
            new ChildProcessResultProcessor(
                new Facade,
                $this->createStub(Emitter::class),
                new PassedTests,
                new CodeCoverage,
            ),
        );

        $job = new Job(
            <<<'EOT'
<?php declare(strict_types=1);

EOT,
            ["highlight.string=foo\nauto_prepend_file=/tmp/evil.php"],
        );

        $this->expectException(PhpProcessException::class);
        $this->expectExceptionMessage('PHP setting "highlight.string" contains a line-break character, which is not permitted');

        $jobRunner->run($job);
    }
}
