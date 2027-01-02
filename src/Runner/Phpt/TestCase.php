<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Phpt;

use const DEBUG_BACKTRACE_IGNORE_ARGS;
use const DIRECTORY_SEPARATOR;
use function array_filter;
use function array_values;
use function assert;
use function bin2hex;
use function debug_backtrace;
use function dirname;
use function explode;
use function extension_loaded;
use function file_get_contents;
use function getenv;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function ltrim;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function preg_replace_callback;
use function random_bytes;
use function realpath;
use function rmdir;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strncasecmp;
use function substr;
use function sys_get_temp_dir;
use function trim;
use function unlink;
use function unserialize;
use Closure;
use Generator;
use PHPUnit\Event\Code\Phpt;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\ExecutionOrderDependency;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\NestedTestRunException;
use PHPUnit\Framework\PhptAssertionFailedError;
use PHPUnit\Framework\Reorderable;
use PHPUnit\Framework\SelfDescribing;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestRunner\ChildProcessBootstrap;
use PHPUnit\Framework\TestRunner\NestedTestRunGuard;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\Exception;
use PHPUnit\Runner\ProcessIdentity;
use PHPUnit\Runner\TimeLimit\TimeLimitExceededException;
use PHPUnit\Runner\TimeLimit\TimeLimitHandler;
use PHPUnit\TestRunner\TestResult\Facade as TestResultFacade;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\Util\PHP\Job;
use PHPUnit\Util\PHP\JobRunnerRegistry;
use PHPUnit\Util\PHP\Result;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\InvalidArgumentException;
use SebastianBergmann\CodeCoverage\ReflectionException;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\CodeCoverage\Test\TestStatus;
use SebastianBergmann\CodeCoverage\TestIdMissingException;
use SebastianBergmann\CodeCoverage\UnintentionallyCoveredCodeException;
use SebastianBergmann\Environment\Runtime;
use staabm\SideEffectsDetector\SideEffect;
use staabm\SideEffectsDetector\SideEffectsDetector;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @see https://qa.php.net/phpt_details.php
 *
 * @phpstan-type CoverageFiles array{coverage: non-empty-string, job: non-empty-string}
 */
final class TestCase implements Reorderable, SelfDescribing, Test
{
    /**
     * @var non-empty-string
     */
    private readonly string $filename;

    /**
     * @var list<string>
     */
    private array $groups = [];

    /**
     * @var positive-int
     */
    private readonly int $repetition;

    /**
     * @var positive-int
     */
    private readonly int $totalRepetitions;

    /**
     * @var positive-int
     */
    private readonly int $attempt;

    /**
     * @var positive-int
     */
    private readonly int $maxAttempts;

    /**
     * PHPT tests can run at the same time, each in child processes of the same
     * main process, and can therefore not use the token of that process. All
     * sections of a PHPT test use the same token, so that its --CLEAN-- section
     * can clean up what its --FILE-- section left behind.
     *
     * @var non-empty-string
     */
    private readonly string $processToken;

    /**
     * The directory the temporary files that are used to collect code coverage
     * for this test are created in.
     *
     * @var non-empty-string
     */
    private readonly string $coverageFilesDirectory;

    /**
     * @var CoverageFiles
     */
    private readonly array $coverageFiles;

    /**
     * @param non-empty-string $filename
     * @param positive-int     $repetition
     * @param positive-int     $totalRepetitions
     * @param positive-int     $attempt
     * @param positive-int     $maxAttempts
     */
    public function __construct(string $filename, int $repetition = 1, int $totalRepetitions = 1, int $attempt = 1, int $maxAttempts = 1)
    {
        $this->filename         = $filename;
        $this->repetition       = $repetition;
        $this->totalRepetitions = $totalRepetitions;
        $this->attempt          = $attempt;
        $this->maxAttempts      = $maxAttempts;
        $this->processToken     = ProcessIdentity::newToken('phpt');

        // The temporary files that are used to collect code coverage for a
        // PHPT test are created below the system's temporary directory so that
        // running a PHPT test does not modify the directory the PHPT file is
        // located in.
        //
        // They are created in a directory of their own, and not in the
        // system's temporary directory itself, so that a PHPT test that
        // restricts open_basedir can allow access to them without also
        // allowing access to the system's temporary directory.
        //
        // The system's temporary directory can be shared with other users,
        // for instance /tmp on Linux. The name of the directory therefore
        // cannot be predicted, and the directory is only used when it is
        // created when the test is run, with permissions that only allow the
        // current user to access it. Otherwise, another user could create the
        // directory beforehand and replace the code that is executed.
        //
        // The path of the system's temporary directory is resolved because PHP
        // reports the resolved path of a file in stack traces and in the list of
        // included files. Otherwise, the file with the code of a PHPT test would
        // not be found in $GLOBALS['__PHPUNIT_ISOLATION_EXCLUDE_LIST'] when the
        // path of the system's temporary directory contains a symbolic link, for
        // instance on macOS, where /var is a symbolic link to /private/var.
        $temporaryDirectory = realpath(sys_get_temp_dir());

        if ($temporaryDirectory === false) {
            // @codeCoverageIgnoreStart
            $temporaryDirectory = sys_get_temp_dir();
            // @codeCoverageIgnoreEnd
        }

        $this->coverageFilesDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'phpunit-phpt-' . bin2hex(random_bytes(16));

        $this->coverageFiles = [
            'coverage' => $this->coverageFilesDirectory . DIRECTORY_SEPARATOR . 'job.coverage',
            'job'      => $this->coverageFilesDirectory . DIRECTORY_SEPARATOR . 'job.php',
        ];
    }

    public function count(): int
    {
        return 1;
    }

    /**
     * @throws \PHPUnit\Framework\Exception
     * @throws \SebastianBergmann\Template\InvalidArgumentException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NestedTestRunException
     * @throws NoPreviousThrowableException
     * @throws ReflectionException
     * @throws TestIdMissingException
     * @throws UnintentionallyCoveredCodeException
     */
    public function run(): void
    {
        NestedTestRunGuard::testStarts();

        try {
            $generator = $this->execute(EventFacade::emitter());

            $generator->rewind();

            while ($generator->valid()) {
                $generator->send(JobRunnerRegistry::run($generator->current()));
            }
        } finally {
            NestedTestRunGuard::testEnded();
        }
    }

    /**
     * Returns the name of the test case.
     */
    public function getName(): string
    {
        return $this->toString();
    }

    /**
     * Returns a string representation of the test case.
     *
     * @return non-empty-string
     */
    public function toString(): string
    {
        return $this->filename;
    }

    /**
     * The file that declares this test.
     *
     * @return non-empty-string
     */
    public function file(): string
    {
        return $this->filename;
    }

    public function sortId(): string
    {
        return $this->filename;
    }

    /**
     * @return list<string>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @param list<string> $groups
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function setGroups(array $groups): void
    {
        $this->groups = $groups;
    }

    /**
     * @return list<ExecutionOrderDependency>
     */
    public function provides(): array
    {
        return [];
    }

    /**
     * @return list<ExecutionOrderDependency>
     */
    public function requires(): array
    {
        return [];
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function valueObjectForEvents(): Phpt
    {
        return new Phpt(
            $this->filename,
            $this->repetition,
            $this->totalRepetitions,
            $this->attempt,
            $this->maxAttempts,
        );
    }

    /**
     * @return positive-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function repetition(): int
    {
        return $this->repetition;
    }

    /**
     * The staged execution of this PHPT test as a generator that yields a Job
     * for each section that has to run in a child process and is resumed with
     * that job's Result.
     *
     * Driving the generator synchronously, as run() does, runs the sections one
     * after another and is equivalent to ordinary sequential execution. The
     * parallel test runner instead drives the generators of several PHPT tests
     * at once, each writing its events to its own emitter, so that the child
     * processes of independent PHPT tests run concurrently without any of them
     * being nested inside a worker process.
     *
     * Through the optional interruption signal, the caller can declare that it
     * has abandoned this test: its result is no longer of interest, and the
     * generator, when driven to completion, runs only what must still run —
     * the --CLEAN-- section, when the --FILE-- section has already run — and
     * skips everything else. The parallel test runner interrupts its in-flight
     * PHPT tests this way when the test runner stops early (--stop-on-*): the
     * section that is running finishes, and the test's cleanup still happens,
     * even when the section had to be terminated.
     *
     * @throws \PHPUnit\Framework\Exception
     * @throws \SebastianBergmann\Template\InvalidArgumentException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ReflectionException
     * @throws TestIdMissingException
     * @throws UnintentionallyCoveredCodeException
     *
     * @return Generator<int, Job, Result, void>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function execute(Emitter $emitter, ?Interruption $interruption = null): Generator
    {
        $parser = new Parser;

        $emitter->testPreparationStarted(
            $this->valueObjectForEvents(),
        );

        try {
            $sections = $parser->parse($this->filename);
        } catch (Exception $e) {
            $emitter->testPreparationErrored($this->valueObjectForEvents(), $e);
            $emitter->testErrored($this->valueObjectForEvents(), ThrowableBuilder::from($e));
            $emitter->testFinished($this->valueObjectForEvents(), 0);

            return;
        }

        assert(isset($sections['FILE']) && $sections['FILE'] !== '');

        $fileExternalPath = $this->filename;

        if (isset($sections['FILE_EXTERNAL_PATH']) && $sections['FILE_EXTERNAL_PATH'] !== '') {
            $fileExternalPath = $sections['FILE_EXTERNAL_PATH'];
        }

        $code                 = (new Renderer)->render($fileExternalPath, $sections['FILE']);
        $xfail                = false;
        $environmentVariables = ['PHPUNIT_PROCESS_TOKEN' => $this->processToken];
        $phpSettings          = $parser->parseIniSection($this->settings(CodeCoverage::instance()->isActive()));
        $input                = null;
        $arguments            = [];

        $emitter->testPrepared($this->valueObjectForEvents());

        if (isset($sections['INI'])) {
            $ini                      = $sections['INI'];
            $unsetEnvironmentVariable = null;

            try {
                foreach (['{PWD}' => dirname($this->filename), '{TMP}' => sys_get_temp_dir()] as $placeholder => $value) {
                    if (!str_contains($ini, $placeholder)) {
                        continue;
                    }

                    $this->ensureValueDoesNotContainLineBreak($placeholder, $value);

                    $ini = str_replace($placeholder, $value, $ini);
                }

                $ini = preg_replace_callback(
                    '/{ENV:(\S+)}/',
                    function (array $matches) use (&$unsetEnvironmentVariable): string
                    {
                        if ($matches[1] === 'PHPUNIT_PROCESS_TOKEN') {
                            return $this->processToken;
                        }

                        $value = getenv($matches[1]);

                        if ($value === false) {
                            if ($unsetEnvironmentVariable === null) {
                                $unsetEnvironmentVariable = $matches[1];
                            }

                            return '';
                        }

                        // a line break at the end of the value does not add
                        // a setting
                        $value = rtrim($value, "\n\r");

                        $this->ensureValueDoesNotContainLineBreak($matches[0], $value);

                        return $value;
                    },
                    $ini,
                );
            } catch (PlaceholderValueContainsLineBreakException $e) {
                $emitter->testErrored($this->valueObjectForEvents(), ThrowableBuilder::from($e));
                $emitter->testFinished($this->valueObjectForEvents(), 0);

                return;
            }

            assert($ini !== null);

            if ($unsetEnvironmentVariable !== null) {
                $emitter->testSkipped(
                    $this->valueObjectForEvents(),
                    sprintf(
                        'Environment variable %s is not set',
                        $unsetEnvironmentVariable,
                    ),
                );

                $emitter->testFinished($this->valueObjectForEvents(), 0);

                return;
            }

            $phpSettings = $parser->parseIniSection($ini, $phpSettings);
        }

        if (isset($sections['ENV'])) {
            // {PWD} is substituted after the section was split into lines so that
            // a line break in the path does not add an environment variable
            foreach ($parser->parseEnvSection($sections['ENV']) as $name => $value) {
                $environmentVariables[$name] = str_replace('{PWD}', dirname($this->filename), $value);
            }
        }

        if (yield from $this->executeSkipIf($emitter, $sections, $phpSettings)) {
            return;
        }

        // The run was interrupted, or the caller abandoned this test, while
        // the --SKIPIF-- section was running: the --FILE-- section is not
        // started anymore, and there is nothing to clean up, because it
        // never ran.
        if (TestResultFacade::wasInterrupted() || ($interruption !== null && $interruption->interrupted())) {
            $emitter->testFinished($this->valueObjectForEvents(), 0);

            return;
        }

        if (isset($sections['XFAIL'])) {
            $xfail = trim($sections['XFAIL']);
        }

        if (isset($sections['STDIN']) && $sections['STDIN'] !== '') {
            $input = $sections['STDIN'];
        }

        if (isset($sections['ARGS'])) {
            $arguments = array_values(
                array_filter(
                    explode(
                        ' ',
                        $sections['ARGS'],
                    ),
                    static fn (string $arg): bool => $arg !== '',
                ),
            );
        }

        if (CodeCoverage::instance()->isActive()) {
            // @codeCoverageIgnoreStart
            $codeCoverageCacheDirectory = null;

            if (CodeCoverage::instance()->codeCoverage()->cachesStaticAnalysis()) {
                $codeCoverageCacheDirectory = CodeCoverage::instance()->codeCoverage()->cacheDirectory();
            }

            $bootstrap = '';

            if (ConfigurationRegistry::get()->hasBootstrap()) {
                $bootstrap = ConfigurationRegistry::get()->bootstrap();
            }

            $configurationFile = '';
            $sourceMapFile     = '';

            if (ConfigurationRegistry::get()->hasCoverageDriver()) {
                $configurationFile = ChildProcessBootstrap::configurationFile();
                $sourceMapFile     = ChildProcessBootstrap::sourceMapFile();
            }

            if (!@mkdir($this->coverageFilesDirectory, 0o700)) {
                $emitter->testErrored(
                    $this->valueObjectForEvents(),
                    ThrowableBuilder::from(
                        new CoverageFilesDirectoryCannotBeCreatedException($this->coverageFilesDirectory),
                    ),
                );

                $emitter->testFinished($this->valueObjectForEvents(), 0);

                return;
            }

            (new Renderer)->renderForCoverage(
                $code,
                CodeCoverage::instance()->collectsBranchCoverage(),
                CodeCoverage::instance()->collectsPathCoverage(),
                $codeCoverageCacheDirectory,
                $bootstrap,
                $configurationFile,
                $sourceMapFile,
                $this->coverageFiles,
            );
            // @codeCoverageIgnoreEnd
        }

        $jobResult = yield new Job(
            $code,
            ChildProcessReason::PhptTest,
            $this->stringifyIni($phpSettings),
            $environmentVariables,
            $arguments,
            $input,
            true,
        );

        $emitter->childProcessFinished(ChildProcessReason::PhptTest, $jobResult->stdout(), $jobResult->stderr(), $jobResult->exitCode(), $jobResult->signal());

        if ($jobResult->wasTerminatedAtDeadline()) {
            if (CodeCoverage::instance()->isActive()) {
                // @codeCoverageIgnoreStart
                $this->cleanupForCoverage($emitter);
                // @codeCoverageIgnoreEnd
            }

            $emitter->testErrored(
                $this->valueObjectForEvents(),
                ThrowableBuilder::from(TimeLimitHandler::exceptionForAbortedTest()),
            );

            yield from $this->executeClean($emitter, $sections, CodeCoverage::instance()->isActive());

            $emitter->testFinished($this->valueObjectForEvents(), 0);

            return;
        }

        /** @phpstan-ignore booleanOr.leftAlwaysFalse (the run may be interrupted while the yielded job executes) */
        if (TestResultFacade::wasInterrupted() || ($interruption !== null && $interruption->interrupted())) {
            if (CodeCoverage::instance()->isActive()) {
                // the test's result is not collected anymore, but the temporary
                // files it was given must not be left behind
                // @codeCoverageIgnoreStart
                $this->removeCoverageFiles();
                // @codeCoverageIgnoreEnd
            }

            yield from $this->executeClean($emitter, $sections, CodeCoverage::instance()->isActive());

            $emitter->testFinished($this->valueObjectForEvents(), 0);

            return;
        }

        $output = $jobResult->stdout();

        if (CodeCoverage::instance()->isActive()) {
            // @codeCoverageIgnoreStart
            $coverage = $this->cleanupForCoverage($emitter);

            CodeCoverage::instance()->codeCoverage()->start($this->filename, TestSize::Large);

            CodeCoverage::instance()->codeCoverage()->append(
                $coverage,
                $this->filename,
                true,
                TestStatus::Unknown,
            );
            // @codeCoverageIgnoreEnd
        }

        $passed = true;

        try {
            $this->assertPhptExpectation($sections, $output);
        } catch (AssertionFailedError $e) {
            $failure = $e;

            if ($xfail !== false) {
                $failure = new IncompleteTestError($xfail, 0, $e);
            } elseif ($e instanceof ExpectationFailedException) {
                $comparisonFailure = $e->getComparisonFailure();

                if ($comparisonFailure !== null) {
                    $diff = $comparisonFailure->getDiff();
                } else {
                    $diff = $e->getMessage();
                }

                $comparisonDiff = '';

                if ($comparisonFailure !== null) {
                    $comparisonDiff = $diff;
                }

                $hint  = $this->locationHintFromDiff($diff, $sections);
                $trace = [];

                foreach ($hint as $h) {
                    $trace[] = [
                        'file'     => $h['file'],
                        'line'     => $h['line'],
                        'function' => '',
                        'type'     => '',
                    ];
                }

                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                    $file = '';
                    $line = 0;
                    $type = '';

                    if (isset($frame['file'])) {
                        $file = $frame['file'];
                    }

                    if (isset($frame['line'])) {
                        $line = $frame['line'];
                    }

                    if (isset($frame['type'])) {
                        $type = $frame['type'];
                    }

                    $trace[] = [
                        'file'     => $file,
                        'line'     => $line,
                        'function' => $frame['function'],
                        'type'     => $type,
                    ];
                }

                $failure = new PhptAssertionFailedError(
                    $e->getMessage(),
                    0,
                    $hint[0]['file'],
                    $hint[0]['line'],
                    $trace,
                    $comparisonDiff,
                );
            }

            if ($failure instanceof IncompleteTestError) {
                $emitter->testMarkedAsIncomplete($this->valueObjectForEvents(), ThrowableBuilder::from($failure));
            } else {
                $emitter->testFailed($this->valueObjectForEvents(), ThrowableBuilder::from($failure), null);
            }

            $passed = false;
        }

        if ($passed) {
            if ($xfail !== false) {
                $emitter->testConsideredRisky(
                    $this->valueObjectForEvents(),
                    'Test is expected to fail (XFAIL section) but passed',
                );
            }

            $emitter->testPassed($this->valueObjectForEvents());
        }

        yield from $this->executeClean($emitter, $sections, CodeCoverage::instance()->isActive());

        $emitter->testFinished($this->valueObjectForEvents(), 1);
    }

    /**
     * @param array<non-empty-string, string> $sections
     *
     * @throws ExpectationFailedException
     */
    private function assertPhptExpectation(array $sections, string $output): void
    {
        $assertions = [
            'EXPECT'      => 'assertEquals',
            'EXPECTF'     => 'assertStringMatchesFormat',
            'EXPECTREGEX' => 'assertMatchesRegularExpression',
        ];

        $actual = preg_replace('/\r\n/', "\n", trim($output));

        assert($actual !== null);

        foreach ($assertions as $sectionName => $sectionAssertion) {
            if (isset($sections[$sectionName])) {
                $sectionContent = preg_replace('/\r\n/', "\n", trim($sections[$sectionName]));

                assert($sectionContent !== null);

                $expected = $sectionContent;

                if ($sectionName === 'EXPECTREGEX') {
                    $expected = '/^' . $sectionContent . '$/s';
                }

                /** @phpstan-ignore staticMethod.dynamicName */
                Assert::$sectionAssertion($expected, $actual);

                return;
            }
        }
    }

    /**
     * Each line of the --INI-- section is a setting of its own. A value that
     * contains a line break would therefore add settings to the ones that the
     * PHPT test configures, auto_prepend_file for instance, when it is
     * substituted for a placeholder.
     *
     * This deliberately deviates from PHP's run-tests.php, which substitutes
     * the value and then uses what follows the line break as another setting.
     *
     * @throws PlaceholderValueContainsLineBreakException
     */
    private function ensureValueDoesNotContainLineBreak(string $placeholder, string $value): void
    {
        if (str_contains($value, "\n") || str_contains($value, "\r")) {
            throw new PlaceholderValueContainsLineBreakException($placeholder);
        }
    }

    /**
     * A SKIPIF section that prints "xfail <reason>" declares an expected
     * failure at runtime; it is treated as if the PHPT file contained an
     * XFAIL section with that reason.
     *
     * @param array<non-empty-string, string>               $sections
     * @param array<non-empty-string, array<string>|string> $settings
     *
     * @return Generator<int, Job, Result, bool>
     */
    private function executeSkipIf(Emitter $emitter, array &$sections, array $settings): Generator
    {
        if (!isset($sections['SKIPIF']) || $sections['SKIPIF'] === '') {
            return false;
        }

        $skipIfCode = (new Renderer)->render($this->filename, $sections['SKIPIF']);

        if ($this->shouldRunInSubprocess($sections, $skipIfCode)) {
            $jobResult = yield new Job(
                $skipIfCode,
                ChildProcessReason::PhptSkipIfSection,
                $this->stringifyIni($settings),
                ['PHPUNIT_PROCESS_TOKEN' => $this->processToken],
            );

            $output = $jobResult->stdout();

            $emitter->childProcessFinished(ChildProcessReason::PhptSkipIfSection, $output, $jobResult->stderr(), $jobResult->exitCode(), $jobResult->signal());

            if ($jobResult->wasTerminatedAtDeadline()) {
                $emitter->testErrored(
                    $this->valueObjectForEvents(),
                    ThrowableBuilder::from(TimeLimitHandler::exceptionForAbortedTest()),
                );

                $emitter->testFinished($this->valueObjectForEvents(), 0);

                return true;
            }
        } else {
            try {
                $output = $this->runCodeInLocalSandbox(
                    $skipIfCode,
                    function (TimeLimitExceededException $e) use ($emitter): void
                    {
                        // @codeCoverageIgnoreStart
                        $emitter->testErrored(
                            $this->valueObjectForEvents(),
                            ThrowableBuilder::from($e),
                        );

                        $emitter->testFinished($this->valueObjectForEvents(), 0);
                        // @codeCoverageIgnoreEnd
                    },
                );
            } catch (TimeLimitExceededException $e) {
                $emitter->testErrored(
                    $this->valueObjectForEvents(),
                    ThrowableBuilder::from($e),
                );

                $emitter->testFinished($this->valueObjectForEvents(), 0);

                return true;
            }
        }

        $this->triggerRunnerWarningOnPhpErrors($emitter, 'SKIPIF', $output);

        if (strncasecmp('skip', ltrim($output), 4) === 0) {
            $message = '';

            if (preg_match('/^\s*skip\s*(?:[-:]\s*)?(.+)/i', $output, $skipMatch) === 1) {
                $message = trim($skipMatch[1]);
            }

            if ($message === '') {
                $message = 'Skipped';
            }

            $emitter->testSkipped(
                $this->valueObjectForEvents(),
                $message,
            );

            $emitter->testFinished($this->valueObjectForEvents(), 0);

            return true;
        }

        if (strncasecmp('xfail', ltrim($output), 5) === 0) {
            $sections['XFAIL'] = trim(substr(ltrim($output), 5));

            return false;
        }

        // Keywords understood by PHP's run-tests.php that have no PHPUnit
        // counterpart: no leak checking (xleak), no dynamic per-test retry
        // (flaky), no skip cache (nocache), no per-test annotations (info,
        // warn)
        if (preg_match('/^\s*(?:info|warn|xleak|flaky|nocache)\b/i', $output) === 1) {
            return false;
        }

        if (trim($output) !== '') {
            if (!str_contains($output, 'Parse error:') &&
                !str_contains($output, 'Fatal error:')) {
                $emitter->testConsideredRisky(
                    $this->valueObjectForEvents(),
                    sprintf(
                        'SKIPIF section produced unrecognized output: %s',
                        trim($output),
                    ),
                );
            }

            return false;
        }

        $sideEffects = (new SideEffectsDetector)->getSideEffects($skipIfCode);

        if (!in_array(SideEffect::STANDARD_OUTPUT, $sideEffects, true) &&
            !in_array(SideEffect::SCOPE_POLLUTION, $sideEffects, true)) {
            $emitter->testConsideredRisky(
                $this->valueObjectForEvents(),
                'SKIPIF section does not produce output that could result in the test being skipped',
            );
        }

        return false;
    }

    /**
     * @param array<non-empty-string, string> $sections
     */
    private function shouldRunInSubprocess(array $sections, string $cleanCode): bool
    {
        if (isset($sections['INI'])) {
            // to get per-test INI settings, we need a dedicated subprocess
            return true;
        }

        $detector    = new SideEffectsDetector;
        $sideEffects = $detector->getSideEffects($cleanCode);

        if ($sideEffects === []) {
            // no side-effects
            return false;
        }

        foreach ($sideEffects as $sideEffect) {
            if ($sideEffect === SideEffect::STANDARD_OUTPUT) {
                // stdout is fine, we will catch it using output-buffering
                continue;
            }

            if ($sideEffect === SideEffect::INPUT_OUTPUT) {
                // IO is fine, as it doesn't pollute the main process
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param Closure(TimeLimitExceededException): void $reportWhenTestRunIsStopped
     */
    private function runCodeInLocalSandbox(string $code, Closure $reportWhenTestRunIsStopped): string
    {
        $code = preg_replace('/^<\?(?:php)?|\?>\s*+$/', '', $code);

        assert($code !== null);

        $code = preg_replace('/declare\S?\([^)]+\)\S?;/', '', $code);

        assert($code !== null);

        // wrap in immediately invoked function to isolate local-side-effects of $code from our own process
        $code = '(function() {' . $code . '})();';

        // the code is run by the main process, but on behalf of this test
        $tokenOfMainProcess = getenv('PHPUNIT_PROCESS_TOKEN');

        ProcessIdentity::setToken($this->processToken);

        ob_start();

        try {
            TimeLimitHandler::enterTest($reportWhenTestRunIsStopped);

            @eval($code);
        } finally {
            TimeLimitHandler::leave();

            $output = (string) ob_get_clean();

            if ($tokenOfMainProcess !== false) {
                ProcessIdentity::setToken($tokenOfMainProcess);
            }
        }

        return $output;
    }

    /**
     * @param array<non-empty-string, string> $sections
     *
     * @return Generator<int, Job, Result, void>
     */
    private function executeClean(Emitter $emitter, array $sections, bool $collectCoverage): Generator
    {
        if (!isset($sections['CLEAN']) || $sections['CLEAN'] === '') {
            return;
        }

        $cleanCode = (new Renderer)->render($this->filename, $sections['CLEAN']);

        if ($this->shouldRunInSubprocess($sections, $cleanCode)) {
            $jobResult = yield new Job(
                $cleanCode,
                ChildProcessReason::PhptCleanSection,
                $this->settings($collectCoverage),
                ['PHPUNIT_PROCESS_TOKEN' => $this->processToken],
            );

            $output = $jobResult->stdout();

            $emitter->childProcessFinished(ChildProcessReason::PhptCleanSection, $jobResult->stdout(), $jobResult->stderr(), $jobResult->exitCode(), $jobResult->signal());
        } else {
            try {
                $output = $this->runCodeInLocalSandbox(
                    $cleanCode,
                    function () use ($emitter): void
                    {
                        // @codeCoverageIgnoreStart
                        $emitter->testFinished($this->valueObjectForEvents(), 0);
                        // @codeCoverageIgnoreEnd
                    },
                );
            } catch (TimeLimitExceededException) {
                // the test has already been run and the test run is stopped after it
                return;
            }
        }

        $this->triggerRunnerWarningOnPhpErrors($emitter, 'CLEAN', $output);
    }

    /**
     * @codeCoverageIgnore
     *
     * @phpstan-ignore return.internalClass
     */
    private function cleanupForCoverage(Emitter $emitter): RawCodeCoverageData
    {
        /**
         * @phpstan-ignore staticMethod.internalClass
         */
        $coverage = RawCodeCoverageData::fromLineCoverage([]);
        $files    = $this->coverageFiles;

        $buffer = false;

        if (is_file($files['coverage'])) {
            $buffer = @file_get_contents($files['coverage']);
        }

        if ($buffer !== false) {
            $unserialized = @unserialize(
                $buffer,
                [
                    'allowed_classes' => [
                        /** @phpstan-ignore classConstant.internalClass */
                        RawCodeCoverageData::class,
                    ],
                ],
            );

            /** @phpstan-ignore instanceof.internalClass */
            if ($unserialized instanceof RawCodeCoverageData) {
                $coverage = $unserialized;
            } else {
                $emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Code coverage could not be collected for %s',
                        $this->filename,
                    ),
                );
            }
        }

        $this->removeCoverageFiles();

        @rmdir($this->coverageFilesDirectory);

        return $coverage;
    }

    /**
     * @codeCoverageIgnore
     */
    private function removeCoverageFiles(): void
    {
        foreach ($this->coverageFiles as $file) {
            @unlink($file);
        }
    }

    /**
     * @param array<non-empty-string, array<string>|string> $ini
     *
     * @return list<non-empty-string>
     */
    private function stringifyIni(array $ini): array
    {
        $settings = [];

        foreach ($ini as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $val) {
                    $settings[] = $key . '=' . $val;
                }

                continue;
            }

            $settings[] = $key . '=' . $value;
        }

        return $settings;
    }

    /**
     * @param array<non-empty-string, string> $sections
     *
     * @return non-empty-list<array{file: non-empty-string, line: int}>
     */
    private function locationHintFromDiff(string $message, array $sections): array
    {
        $needle       = '';
        $previousLine = '';
        $block        = 'message';

        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $message)) as $line) {
            $line = trim($line);

            if ($block === 'message' && $line === '--- Expected') {
                $block = 'expected';
            }

            if ($block === 'expected' && $line === '@@ @@') {
                $block = 'diff';
            }

            if ($block === 'diff') {
                if (str_starts_with($line, '+')) {
                    $needle = $this->cleanDiffLine($previousLine);

                    break;
                }

                if (str_starts_with($line, '-')) {
                    $needle = $this->cleanDiffLine($line);

                    break;
                }
            }

            if ($line !== '') {
                $previousLine = $line;
            }
        }

        return $this->locationHint($needle, $sections);
    }

    private function cleanDiffLine(string $line): string
    {
        if (preg_match('/^[\-+]([\'\"]?)(.*)\1$/', $line, $matches) === 1) {
            $line = $matches[2];
        }

        return $line;
    }

    /**
     * @param array<non-empty-string, string> $sections
     *
     * @return non-empty-list<array{file: non-empty-string, line: int}>
     */
    private function locationHint(string $needle, array $sections): array
    {
        $needle   = trim($needle);
        $realFile = realpath($this->filename);

        assert(is_string($realFile));
        assert($realFile !== '');

        if ($needle === '') {
            return [[
                'file' => $realFile,
                'line' => 1,
            ]];
        }

        $search = [
            // 'FILE',
            'EXPECT',
            'EXPECTF',
            'EXPECTREGEX',
        ];

        foreach ($search as $section) {
            if (!isset($sections[$section])) {
                continue;
            }

            if (isset($sections[$section . '_EXTERNAL'])) {
                $externalFile     = trim($sections[$section . '_EXTERNAL']);
                $externalRealPath = realpath(dirname($this->filename) . DIRECTORY_SEPARATOR . $externalFile);

                assert(is_string($externalRealPath) && $externalRealPath !== '');

                return [
                    [
                        'file' => $externalRealPath,
                        'line' => 1,
                    ],
                    [
                        'file' => $realFile,
                        'line' => $this->sectionOffset($sections, $section . '_EXTERNAL_offset') + 1,
                    ],
                ];
            }

            $sectionOffset = $this->sectionOffset($sections, $section . '_offset');
            $offset        = $sectionOffset + 1;

            foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $sections[$section])) as $line) {
                if (str_contains($line, $needle)) {
                    return [
                        [
                            'file' => $realFile,
                            'line' => $offset,
                        ],
                    ];
                }

                $offset++;
            }
        }

        return [
            [
                'file' => $realFile,
                'line' => 1,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function settings(bool $collectCoverage): array
    {
        $settings = [
            'allow_url_fopen=1',
            'auto_append_file=',
            'auto_prepend_file=',
            'date.timezone=UTC',
            'disable_functions=',
            'display_errors=1',
            'display_startup_errors=1',
            'docref_ext=.html',
            'docref_root=',
            'error_append_string=',
            'error_prepend_string=',
            'error_reporting=-1',
            'fatal_error_backtraces=Off',
            'html_errors=0',
            'ignore_repeated_errors=0',
            'log_errors=0',
            'open_basedir=',
            'output_buffering=Off',
            'output_handler=',
            'precision=14',
            'report_zend_debug=0',
            'serialize_precision=-1',
        ];

        // @codeCoverageIgnoreStart
        if (extension_loaded('pcov')) {
            // PCOV must only be enabled in the child process when it is the
            // driver that is used in this process: it would otherwise be
            // used there instead of Xdebug when it is loaded but disabled
            if ($collectCoverage && (new Runtime)->hasPCOV()) {
                $settings[] = 'pcov.enabled=1';
            } else {
                $settings[] = 'pcov.enabled=0';
            }
        }

        if (extension_loaded('xdebug')) {
            if ($collectCoverage) {
                $settings[] = 'xdebug.mode=coverage';
            }
        }
        // @codeCoverageIgnoreEnd

        return $settings;
    }

    private function triggerRunnerWarningOnPhpErrors(Emitter $emitter, string $section, string $output): void
    {
        if (str_contains($output, 'Parse error:')) {
            $emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    '%s section triggered a parse error: %s',
                    $section,
                    $output,
                ),
            );
        }

        if (str_contains($output, 'Fatal error:')) {
            $emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    '%s section triggered a fatal error: %s',
                    $section,
                    $output,
                ),
            );
        }
    }

    /**
     * @param array<non-empty-string, string> $sections
     * @param non-empty-string                $key
     */
    private function sectionOffset(array $sections, string $key): int
    {
        assert(isset($sections[$key]));

        return (int) $sections[$key];
    }
}
