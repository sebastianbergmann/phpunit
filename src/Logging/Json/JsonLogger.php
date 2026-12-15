<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Logging\Json;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const PHP_EOL;
use function array_keys;
use function array_sum;
use function count;
use function explode;
use function hash;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function json_encode;
use function round;
use function serialize;
use function strrpos;
use function substr;
use DateTimeImmutable;
use DateTimeZone;
use Error;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\ComparisonFailure;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\EventFacadeIsSealedException;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\AfterLastTestMethodErrored;
use PHPUnit\Event\Test\AfterLastTestMethodFailed;
use PHPUnit\Event\Test\AfterTestMethodErrored;
use PHPUnit\Event\Test\AfterTestMethodFailed;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\BeforeTestMethodErrored;
use PHPUnit\Event\Test\BeforeTestMethodFailed;
use PHPUnit\Event\Test\ConsideredRisky;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Event\Test\PhpunitDeprecationTriggered;
use PHPUnit\Event\Test\PhpunitErrorTriggered;
use PHPUnit\Event\Test\PhpunitNoticeTriggered;
use PHPUnit\Event\Test\PhpunitWarningTriggered;
use PHPUnit\Event\Test\PostConditionErrored;
use PHPUnit\Event\Test\PostConditionFailed;
use PHPUnit\Event\Test\PreConditionErrored;
use PHPUnit\Event\Test\PreConditionFailed;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Event\Test\TimeLimitExceeded;
use PHPUnit\Event\TestRunner\ChildProcessErrored;
use PHPUnit\Event\TestRunner\ChildProcessFinished;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Event\TestRunner\DeprecationTriggered as TestRunnerIssueDeprecationTriggered;
use PHPUnit\Event\TestRunner\ErrorTriggered as TestRunnerIssueErrorTriggered;
use PHPUnit\Event\TestRunner\ExecutionStarted;
use PHPUnit\Event\TestRunner\NoticeTriggered as TestRunnerIssueNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpDeprecationTriggered as TestRunnerIssuePhpDeprecationTriggered;
use PHPUnit\Event\TestRunner\PhpNoticeTriggered as TestRunnerIssuePhpNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpunitDeprecationTriggered as TestRunnerDeprecationTriggered;
use PHPUnit\Event\TestRunner\PhpunitNoticeTriggered as TestRunnerNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpunitWarningTriggered as TestRunnerWarningTriggered;
use PHPUnit\Event\TestRunner\PhpWarningTriggered as TestRunnerIssuePhpWarningTriggered;
use PHPUnit\Event\TestRunner\WarningTriggered as TestRunnerIssueWarningTriggered;
use PHPUnit\Event\TestSuite\Skipped as TestSuiteSkipped;
use PHPUnit\Event\UnknownSubscriberTypeException;
use PHPUnit\Runner\ErrorException;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\TestRunner\TestResult\Issues\Issue;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\FailurePolicy;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\Util\Filesystem;
use ReflectionException;
use ReflectionMethod;

/**
 * Writes the result of a test run as a single JSON document on a single line.
 *
 * The document is the receipt of the test run (what was run and how the test
 * run ended) followed by one observation for everything that is not a test
 * that simply passed. Tests that passed are counted and not listed, so that
 * the size of the document does not depend on the size of the test suite
 * when nothing went wrong.
 *
 * What is observed in the same way for more than one test or test class, for
 * instance the same failure for each data set of a data provider or the same
 * error for each test of the test classes that inherit a setUp() method that
 * raises an exception, is one observation that lists these tests or test
 * classes, so that the size of the document does not depend on the number of
 * tests that one problem affects.
 *
 * Everything a consumer is meant to make a decision on is an enumerated
 * string: no decision requires the text of a message to be interpreted.
 *
 * @phpstan-type Observation array<non-empty-string, mixed>
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class JsonLogger
{
    /**
     * Incremented only when a change to the format breaks a consumer that
     * relies on this version. Adding an optional key does not break one.
     */
    private const int SCHEMA_VERSION = 1;
    private readonly ?Printer $logfile;
    private readonly ?Printer $output;
    private readonly ?DetailsLimit $detailsLimit;
    private readonly FailurePolicy $failurePolicy;
    private int $numberOfSelectedTests = 0;
    private int $numberOfPassedTests   = 0;

    /**
     * @var list<Observation>
     */
    private array $observations = [];

    /**
     * @var ?non-empty-string
     */
    private ?string $currentTestId = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $phase = null;

    /**
     * The phase of the hook methods of the current test that finished and
     * after which the test method or what PHPUnit verifies for it is the
     * phase again: a test that is skipped or marked incomplete by such a
     * hook method is reported after the event for their end was received.
     *
     * @var ?non-empty-string
     */
    private ?string $phaseOfFinishedHookMethods = null;

    /**
     * The observation that was recorded for a hook method of the current
     * test: the event for the outcome of the test that follows it reports
     * the same throwable and must not be recorded again.
     *
     * @var ?array{index: non-negative-int, signature: string}
     */
    private ?array $hookObservation = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $testThatExceededTimeLimit = null;
    private ?Test $currentTest                 = null;

    /**
     * @var non-negative-int
     */
    private int $currentTestStartedAt = 0;

    /**
     * How the child process that ran the current test ended, when it did not
     * end the way it should. The events for the child process are emitted
     * before the events for the outcome of the test, so this is kept until
     * the test is finished.
     *
     * @var ?array{exitCode: ?int, signal: ?int, usableResult: bool, stderr: bool}
     */
    private ?array $childProcess = null;
    private bool $finished       = false;

    /**
     * The document that is written to the logfile is complete. The details
     * of the document that is the output of the test runner can be limited:
     * it is read as a whole by whatever runs the test runner, and what is
     * left out of it can be looked up in the logfile.
     *
     * @param ?Printer      $logfile      the document is written to this as it is
     * @param ?Printer      $output       the document is written to this after its details were limited
     * @param ?DetailsLimit $detailsLimit the limit for the details of the document that is written to $output
     *
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function __construct(Facade $facade, ?Printer $logfile, ?Printer $output, ?DetailsLimit $detailsLimit, FailurePolicy $failurePolicy)
    {
        $this->logfile       = $logfile;
        $this->output        = $output;
        $this->detailsLimit  = $detailsLimit;
        $this->failurePolicy = $failurePolicy;

        $this->registerSubscribers($facade);
    }

    /**
     * Writes the document for a test run that got to the point at which the
     * shell exit code is calculated from the result of the test run.
     *
     * @param bool $noTestCanBeAffectedByWhatChanged whether test impact analysis selected no test at all
     */
    public function finish(Invocation $invocation, Outcome $outcome, TestResult $result, bool $noTestCanBeAffectedByWhatChanged): void
    {
        if ($this->finished) {
            return;
        }

        $this->reportHowChildProcessEnded();
        $this->collectObservationsFromResult($result, $outcome, $noTestCanBeAffectedByWhatChanged);

        $this->writeDocument($invocation, $outcome);
    }

    /**
     * Writes the document for a test run that did not reach its end because
     * the PHP process ended and it was not the test runner that ended it: a
     * bootstrap script, a data provider, or a test called exit(), for
     * instance, or PHP raised an error that ends the process.
     *
     * The test that was running, when there was one, is not counted as a
     * test that was run. It is what the observation of the premature end is
     * about.
     *
     * The events of a property are only emitted once it has been checked:
     * when the PHP process ends while a property is checked, no event has
     * named it, and it is only known because the test runner names it.
     *
     * @param ?TestResult       $result  null when the PHP process ended before the test runner was prepared to run tests
     * @param non-empty-string  $message
     * @param ?non-empty-string $phase   the phase of the test run when no test was running, when it is known
     * @param ?Test             $test    the test that was running according to the test runner, which is used when no event named it
     */
    public function finishForTestRunThatEndedPrematurely(Invocation $invocation, Outcome $outcome, ?TestResult $result, string $message, ?string $phase, ?Test $test): void
    {
        if ($this->finished) {
            return;
        }

        $this->reportHowChildProcessEnded();

        $observation = [
            'kind'   => 'premature-end',
            'origin' => 'test-runner',
        ];

        if ($this->currentTest !== null) {
            $test  = $this->currentTest;
            $phase = $this->phase;
        } elseif ($test !== null) {
            $phase = 'test';
        }

        if ($test !== null) {
            $observation['origin'] = 'test';
        }

        if ($phase !== null) {
            $observation['phase'] = $phase;
        }

        $observation['failsRun'] = true;

        if ($test !== null) {
            $observation['test'] = $this->test($test);
        }

        $observation['message'] = $message;

        $this->observations[] = $observation;

        if ($result !== null) {
            $this->collectObservationsFromResult($result, $outcome, false);
        }

        $this->writeDocument($invocation, $outcome);
    }

    /**
     * Writes the document for a test run that did not reach its end because
     * an error occurred inside the test runner.
     *
     * @param ?TestResult $result null when the test runner crashed before it was prepared to run tests
     */
    public function finishForTestRunThatCrashed(Invocation $invocation, Outcome $outcome, ?TestResult $result, \Throwable $throwable): void
    {
        if ($this->finished) {
            return;
        }

        $this->reportHowChildProcessEnded();

        $type = 'exception';

        if ($throwable instanceof Error) {
            $type = 'error';
        }

        $observation = [
            'kind'      => 'crash',
            'origin'    => 'test-runner',
            'failsRun'  => true,
            'throwable' => [
                'class' => $throwable::class,
                'type'  => $type,
            ],
        ];

        $previous = [];
        $current  = $throwable->getPrevious();

        while ($current !== null) {
            $previous[] = [
                'class'   => $current::class,
                'message' => $current->getMessage(),
            ];

            $current = $current->getPrevious();
        }

        if ($previous !== []) {
            $observation['throwable']['previous'] = $previous;
        }

        $observation['message'] = $throwable->getMessage();
        $observation['file']    = $throwable->getFile();
        $observation['line']    = $throwable->getLine();

        $trace = [];

        foreach ($throwable->getTrace() as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $trace[] = $frame['file'] . ':' . $frame['line'];
            }
        }

        if ($trace !== []) {
            $observation['trace'] = $trace;
        }

        $this->observations[] = $observation;

        if ($result !== null) {
            $this->collectObservationsFromResult($result, $outcome, false);
        }

        $this->writeDocument($invocation, $outcome);
    }

    /**
     * Writes the document for a test run that ended before a test could be
     * run and before a result exists, for instance because a bootstrap script
     * could not be loaded.
     *
     * @param ?non-empty-string $phase
     */
    public function finishForTestRunThatWasNotStarted(Invocation $invocation, Outcome $outcome, string $message, ?string $phase): void
    {
        if ($this->finished) {
            return;
        }

        $observation = [
            'kind'   => 'error',
            'origin' => 'test-runner',
        ];

        if ($phase !== null) {
            $observation['phase'] = $phase;
        }

        $observation['failsRun'] = true;
        $observation['message']  = $message;

        $this->observations[] = $observation;

        $this->writeDocument($invocation, $outcome);
    }

    public function executionStarted(ExecutionStarted $event): void
    {
        $this->numberOfSelectedTests = $event->testSuite()->count();
    }

    public function testPreparationStarted(PreparationStarted $event): void
    {
        $this->reportHowChildProcessEnded();

        $this->currentTestId              = $event->test()->id();
        $this->currentTest                = $event->test();
        $this->currentTestStartedAt       = count($this->observations);
        $this->phase                      = null;
        $this->phaseOfFinishedHookMethods = null;
        $this->hookObservation            = null;
    }

    public function testPrepared(): void
    {
        $this->phase = 'test';
    }

    public function testFinished(): void
    {
        $this->reportHowChildProcessEnded();

        $this->currentTestId              = null;
        $this->currentTest                = null;
        $this->currentTestStartedAt       = count($this->observations);
        $this->phase                      = null;
        $this->phaseOfFinishedHookMethods = null;
        $this->hookObservation            = null;
    }

    public function testPassed(): void
    {
        $this->numberOfPassedTests++;
    }

    /**
     * @param non-empty-string $phase
     */
    public function hookMethodCalled(string $phase): void
    {
        $this->phase                      = $phase;
        $this->phaseOfFinishedHookMethods = null;
    }

    /**
     * What PHPUnit verifies for a test after its post-condition methods were
     * called, expected output for instance, is not verified by them: it
     * belongs to the same phase as the test method.
     */
    public function postConditionFinished(): void
    {
        $this->phase                      = 'test';
        $this->phaseOfFinishedHookMethods = 'post-condition';
    }

    public function testFailed(Failed $event): void
    {
        $comparisonFailure = null;

        if ($event->hasComparisonFailure()) {
            $comparisonFailure = $event->comparisonFailure();
        }

        $this->testFailedOrErrored('failure', $event->test(), $event->throwable(), $comparisonFailure);
    }

    public function testErrored(Errored $event): void
    {
        $this->testFailedOrErrored('error', $event->test(), $event->throwable(), null);
    }

    /**
     * @param non-empty-string $phase
     */
    public function hookMethodForTestFailedOrErrored(string $phase, AfterTestMethodErrored|AfterTestMethodFailed|BeforeTestMethodErrored|BeforeTestMethodFailed|PostConditionErrored|PostConditionFailed|PreConditionErrored|PreConditionFailed $event): void
    {
        $kind = 'error';

        if ($event instanceof AfterTestMethodFailed ||
            $event instanceof BeforeTestMethodFailed ||
            $event instanceof PostConditionFailed ||
            $event instanceof PreConditionFailed) {
            $kind = 'failure';
        }

        $observation = [
            'kind'       => $kind,
            'origin'     => 'test',
            'phase'      => $phase,
            'hookMethod' => $this->classMethod($event->calledMethod()),
            'failsRun'   => true,
            'test'       => $this->test($event->test()),
        ];

        $this->hookObservation = [
            'index'     => count($this->observations),
            'signature' => $this->signature($event->throwable()),
        ];

        $this->observations[] = $this->withThrowable($observation, $kind, $event->throwable(), null);
    }

    /**
     * @param non-empty-string $phase
     */
    public function hookMethodForTestClassFailedOrErrored(string $phase, AfterLastTestMethodErrored|AfterLastTestMethodFailed|BeforeFirstTestMethodErrored|BeforeFirstTestMethodFailed $event): void
    {
        $kind = 'error';

        if ($event instanceof AfterLastTestMethodFailed ||
            $event instanceof BeforeFirstTestMethodFailed) {
            $kind = 'failure';
        }

        $observation = [
            'kind'       => $kind,
            'origin'     => 'test',
            'phase'      => $phase,
            'hookMethod' => $this->classMethod($event->calledMethod()),
            'failsRun'   => true,
            'testClass'  => $event->testClassName(),
        ];

        $this->observations[] = $this->withThrowable($observation, $kind, $event->throwable(), null);
    }

    public function testSkipped(Skipped $event): void
    {
        $observation = [
            'kind'   => 'skipped',
            'origin' => 'test',
        ];

        $phase = $this->phaseOfFinishedHookMethodsFor($event->test()) ?? $this->phaseFor($event->test());

        if ($phase !== null) {
            $observation['phase'] = $phase;
        }

        $observation['failsRun'] = $this->failurePolicy->failOnSkipped();
        $observation['test']     = $this->test($event->test());
        $observation['message']  = $event->message();

        $this->observations[] = $observation;
    }

    public function testSuiteSkipped(TestSuiteSkipped $event): void
    {
        if (!$event->testSuite()->isForTestClass()) {
            return;
        }

        $this->observations[] = [
            'kind'          => 'skipped',
            'origin'        => 'test',
            'failsRun'      => $this->failurePolicy->failOnSkipped(),
            'testClass'     => $event->testSuite()->name(),
            'numberOfTests' => $event->testSuite()->count(),
            'message'       => $event->message(),
        ];
    }

    public function testMarkedIncomplete(MarkedIncomplete $event): void
    {
        $observation = [
            'kind'   => 'incomplete',
            'origin' => 'test',
        ];

        $phase = $this->phaseOfFinishedHookMethodsFor($event->test()) ?? $this->phaseFor($event->test());

        if ($phase !== null) {
            $observation['phase'] = $phase;
        }

        $observation['failsRun'] = $this->failurePolicy->failOnIncomplete();
        $observation['test']     = $this->test($event->test());
        $observation['message']  = $event->throwable()->message();

        $this->observations[] = $this->withLocation($observation, $event->throwable());
    }

    public function testExceededTimeLimit(TimeLimitExceeded $event): void
    {
        $this->testThatExceededTimeLimit = $event->test()->id();

        $this->observations[] = [
            'kind'     => 'time-limit-exceeded',
            'origin'   => 'test',
            'scope'    => 'test',
            'limit'    => $event->timeLimit(),
            'failsRun' => $this->failurePolicy->failOnRisky(),
            'test'     => $this->test($event->test()),
        ];
    }

    public function testConsideredRisky(ConsideredRisky $event): void
    {
        if ($this->testThatExceededTimeLimit === $event->test()->id()) {
            // the reason why the test is considered risky was recorded as
            // an observation of its own
            $this->testThatExceededTimeLimit = null;

            return;
        }

        $this->observations[] = [
            'kind'     => 'risky',
            'origin'   => 'test',
            'failsRun' => $this->failurePolicy->failOnRisky(),
            'test'     => $this->test($event->test()),
            'message'  => $event->message(),
        ];
    }

    /**
     * The child process that ran a test did not return a result that can be
     * used.
     */
    public function childProcessErrored(ChildProcessErrored $event): void
    {
        if ($event->reason() !== ChildProcessReason::TestRequiringProcessIsolation) {
            return;
        }

        if ($this->childProcess === null) {
            $this->childProcess = [
                'exitCode'     => $event->exitCode(),
                'signal'       => $event->signal(),
                'usableResult' => false,
                'stderr'       => false,
            ];

            return;
        }

        $this->childProcess['usableResult'] = false;
    }

    public function childProcessFinished(ChildProcessFinished $event): void
    {
        if ($event->reason() !== ChildProcessReason::TestRequiringProcessIsolation) {
            return;
        }

        $usableResult = true;

        if ($this->childProcess !== null) {
            $usableResult = $this->childProcess['usableResult'];
        }

        $wroteToStderr      = $event->stderr() !== '';
        $terminatedBySignal = $event->signal() !== null;
        $exitedWithFailure  = $event->exitCode() !== null && $event->exitCode() !== 0;

        if ($usableResult && !$wroteToStderr && !$terminatedBySignal && !$exitedWithFailure) {
            return;
        }

        $this->childProcess = [
            'exitCode'     => $event->exitCode(),
            'signal'       => $event->signal(),
            'usableResult' => $usableResult,
            'stderr'       => $wroteToStderr,
        ];
    }

    /**
     * When the child process that ran a test did not end the way it should,
     * what is known about how it ended is attached to what was observed for
     * the test: the error that is reported for the test is then not evidence
     * that the code under test was rejected by the test.
     *
     * A child process can also return a result that can be used and then not
     * end the way it should, for instance because a shutdown function ends it
     * with an exit code that signals failure. This does not change the outcome
     * of the test, and nothing would show it, so it is an observation of its
     * own that does not make the test run unsuccessful.
     */
    private function reportHowChildProcessEnded(): void
    {
        if ($this->childProcess === null) {
            return;
        }

        $childProcess = $this->childProcess;

        $this->childProcess = null;

        $attached = false;

        foreach ($this->observations as $index => $observation) {
            if ($index < $this->currentTestStartedAt) {
                continue;
            }

            $kind = $observation['kind'] ?? null;

            if ($kind !== 'error' && $kind !== 'failure') {
                continue;
            }

            $this->observations[$index]['childProcess'] = $childProcess;

            $attached = true;
        }

        if ($attached) {
            return;
        }

        $observation = [
            'kind'     => 'child-process-ended-abnormally',
            'origin'   => 'test',
            'failsRun' => false,
        ];

        if ($this->currentTest !== null) {
            $observation['test'] = $this->test($this->currentTest);
        }

        $observation['childProcess'] = $childProcess;

        $this->observations[] = $observation;
    }

    private function writeDocument(Invocation $invocation, Outcome $outcome): void
    {
        $outcomeAsArray = [
            'status' => $outcome->status()->value,
        ];

        if ($outcome->hasStopCondition()) {
            $outcomeAsArray['stoppedBy'] = $outcome->stopCondition()->value;
        }

        $outcomeAsArray['shellExitCode'] = $outcome->shellExitCode();
        $outcomeAsArray['time']          = $this->format($outcome->endTime());
        $outcomeAsArray['duration']      = round($outcome->duration(), 3);

        $this->write(
            [
                'schemaVersion' => self::SCHEMA_VERSION,
                'invocation'    => $this->invocation($invocation),
                'outcome'       => $outcomeAsArray,
                'tests'         => [
                    'selected'   => $this->numberOfSelectedTests,
                    'run'        => $outcome->numberOfTestsRun(),
                    'passed'     => $this->numberOfPassedTests,
                    'failed'     => $outcome->numberOfFailedTests(),
                    'errored'    => $outcome->numberOfErroredTests(),
                    'skipped'    => $outcome->numberOfSkippedTests(),
                    'incomplete' => $outcome->numberOfIncompleteTests(),
                    'risky'      => $outcome->numberOfRiskyTests(),
                    'assertions' => $outcome->numberOfAssertions(),
                ],
                'observations' => $this->withPathsRelativeToWorkingDirectory(
                    $this->grouped($this->observations),
                    $invocation->workingDirectory(),
                ),
            ],
        );
    }

    /**
     * A path inside the working directory is recorded relative to it: the
     * working directory is part of the document, and the path to a project
     * is otherwise repeated for the test, the file, and each frame of the
     * stack trace of every observation. Every other path is recorded as it
     * is.
     *
     * The identifier of a test is not a path, also when it looks like one,
     * as the identifier of a PHPT test does: it is recorded as it is.
     *
     * @param list<Observation> $observations
     *
     * @return list<Observation>
     */
    private function withPathsRelativeToWorkingDirectory(array $observations, string $workingDirectory): array
    {
        foreach ($observations as $index => $observation) {
            if (isset($observation['file']) && is_string($observation['file'])) {
                $observation['file'] = Filesystem::pathRelativeToDirectory($observation['file'], $workingDirectory);
            }

            if (isset($observation['test']) &&
                is_array($observation['test']) &&
                isset($observation['test']['file']) &&
                is_string($observation['test']['file'])) {
                $observation['test']['file'] = Filesystem::pathRelativeToDirectory($observation['test']['file'], $workingDirectory);
            }

            if (isset($observation['callers']) && is_array($observation['callers'])) {
                foreach ($observation['callers'] as $callerIndex => $caller) {
                    if (is_array($caller) && isset($caller['file']) && is_string($caller['file'])) {
                        $caller['file'] = Filesystem::pathRelativeToDirectory($caller['file'], $workingDirectory);

                        $observation['callers'][$callerIndex] = $caller;
                    }
                }
            }

            if (isset($observation['trace']) && is_array($observation['trace'])) {
                foreach ($observation['trace'] as $frameIndex => $frame) {
                    if (is_string($frame)) {
                        // a frame is a path that is followed by a line number
                        $observation['trace'][$frameIndex] = Filesystem::pathRelativeToDirectory($frame, $workingDirectory);
                    }
                }
            }

            $observations[$index] = $observation;
        }

        return $observations;
    }

    /**
     * @param 'error'|'failure' $kind
     */
    private function testFailedOrErrored(string $kind, Test $test, Throwable $throwable, ?ComparisonFailure $comparisonFailure): void
    {
        if ($this->hookObservation !== null &&
            $this->currentTestId === $test->id() &&
            $this->hookObservation['signature'] === $this->signature($throwable)) {
            // this is the throwable of a hook method, which was already
            // recorded together with the phase in which it was thrown
            if ($comparisonFailure !== null) {
                $this->observations[$this->hookObservation['index']]['diff'] = $comparisonFailure->diff();
            }

            $this->hookObservation = null;

            return;
        }

        $observation = [
            'kind'   => $kind,
            'origin' => 'test',
        ];

        $phase = $this->phaseFor($test);

        if ($phase !== null) {
            $observation['phase'] = $phase;
        }

        $observation['failsRun'] = true;
        $observation['test']     = $this->test($test);

        $this->observations[] = $this->withThrowable($observation, $kind, $throwable, $comparisonFailure);
    }

    /**
     * The phase is only known for an event that is emitted between the
     * events for the start and the end of the test it is emitted for.
     *
     * @return ?non-empty-string
     */
    private function phaseFor(Test $test): ?string
    {
        if ($this->currentTestId !== $test->id()) {
            return null;
        }

        return $this->phase;
    }

    /**
     * @return ?non-empty-string
     */
    private function phaseOfFinishedHookMethodsFor(Test $test): ?string
    {
        if ($this->currentTestId !== $test->id()) {
            return null;
        }

        return $this->phaseOfFinishedHookMethods;
    }

    private function collectObservationsFromResult(TestResult $result, Outcome $outcome, bool $noTestCanBeAffectedByWhatChanged): void
    {
        if ($result->wasTimeLimitExceeded()) {
            $this->observations[] = [
                'kind'     => 'time-limit-exceeded',
                'origin'   => 'test-runner',
                'scope'    => 'test-run',
                'limit'    => $result->timeLimitExceededEvent()->timeLimit(),
                'failsRun' => true,
            ];
        }

        // whether tests were selected is not known for a test run that was
        // not started or that ended before its tests were loaded
        if ($outcome->status() !== Status::NotStarted &&
            $outcome->status() !== Status::EndedPrematurely &&
            $outcome->status() !== Status::Crashed &&
            !$result->hasTests()) {
            $failsRun = $this->failurePolicy->failOnEmptyTestSuite();

            // a test run for which test impact analysis found that no test
            // can be affected by what changed is not unsuccessful because
            // of that, just as it is for the shell exit code
            if ($noTestCanBeAffectedByWhatChanged) {
                $failsRun = false;
            }

            $this->observations[] = [
                'kind'     => 'no-tests',
                'origin'   => 'test-runner',
                'failsRun' => $failsRun,
            ];
        }

        foreach ($result->errors() as $issue) {
            $this->observations[] = $this->issue('triggered-error', $issue, true, false);
        }

        foreach ($result->deprecations() as $issue) {
            $this->observations[] = $this->issue('deprecation', $issue, $this->failsOnDeprecation($issue), true);
        }

        foreach ($result->phpDeprecations() as $issue) {
            $this->observations[] = $this->issue('php-deprecation', $issue, $this->failsOnDeprecation($issue), true);
        }

        foreach ($result->notices() as $issue) {
            $this->observations[] = $this->issue('notice', $issue, $this->failurePolicy->failOnNotice(), false);
        }

        foreach ($result->phpNotices() as $issue) {
            $this->observations[] = $this->issue('php-notice', $issue, $this->failurePolicy->failOnNotice(), false);
        }

        foreach ($result->warnings() as $issue) {
            $this->observations[] = $this->issue('warning', $issue, $this->failurePolicy->failOnWarning(), false);
        }

        foreach ($result->phpWarnings() as $issue) {
            $this->observations[] = $this->issue('php-warning', $issue, $this->failurePolicy->failOnWarning(), false);
        }

        $this->issuesTriggeredByPhpunitForTests('phpunit-error', $result->testTriggeredPhpunitErrorEvents(), true);
        $this->issuesTriggeredByPhpunitForTests('phpunit-deprecation', $result->testTriggeredPhpunitDeprecationEvents(), $this->failurePolicy->failOnPhpunitDeprecation());
        $this->issuesTriggeredByPhpunitForTests('phpunit-notice', $result->testTriggeredPhpunitNoticeEvents(), $this->failurePolicy->failOnPhpunitNotice());
        $this->issuesTriggeredByPhpunitForTests('phpunit-warning', $result->testTriggeredPhpunitWarningEvents(), $this->failurePolicy->failOnPhpunitWarning());

        $this->issuesTriggeredByPhpunitForTestRunner('phpunit-deprecation', $result->testRunnerTriggeredDeprecationEvents(), $this->failurePolicy->failOnPhpunitDeprecation());
        $this->issuesTriggeredByPhpunitForTestRunner('phpunit-notice', $result->testRunnerTriggeredNoticeEvents(), $this->failurePolicy->failOnPhpunitNotice());
        $this->issuesTriggeredByPhpunitForTestRunner('phpunit-warning', $result->testRunnerTriggeredWarningEvents(), $this->failurePolicy->failOnPhpunitWarning());

        foreach ($result->testRunnerTriggeredIssueErrorEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('triggered-error', $event, true);
        }

        foreach ($result->testRunnerTriggeredIssueDeprecationEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('deprecation', $event, $this->failsOnDeprecationTriggeredBy($event->trigger()));
        }

        foreach ($result->testRunnerTriggeredIssuePhpDeprecationEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('php-deprecation', $event, $this->failsOnDeprecationTriggeredBy($event->trigger()));
        }

        foreach ($result->testRunnerTriggeredIssueNoticeEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('notice', $event, $this->failurePolicy->failOnNotice());
        }

        foreach ($result->testRunnerTriggeredIssuePhpNoticeEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('php-notice', $event, $this->failurePolicy->failOnNotice());
        }

        foreach ($result->testRunnerTriggeredIssueWarningEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('warning', $event, $this->failurePolicy->failOnWarning());
        }

        foreach ($result->testRunnerTriggeredIssuePhpWarningEvents() as $event) {
            $this->observations[] = $this->issueTriggeredOutsideOfTest('php-warning', $event, $this->failurePolicy->failOnWarning());
        }
    }

    /**
     * @param non-empty-string $kind
     *
     * @return Observation
     */
    private function issue(string $kind, Issue $issue, bool $failsRun, bool $withTriggers): array
    {
        $observation = [
            'kind'     => $kind,
            'origin'   => 'test',
            'failsRun' => $failsRun,
        ];

        if ($withTriggers) {
            $observation['triggers'] = $this->triggers($issue);
        }

        $observation['count']   = $issue->numberOfTimesTriggered();
        $observation['tests']   = array_keys($issue->triggeringTests());
        $observation['message'] = $issue->description();
        $observation['file']    = $issue->file();
        $observation['line']    = $issue->line();

        return $this->withCallers($observation, $issue->callers());
    }

    /**
     * @param non-empty-string                                                                                                      $kind
     * @param array<string, list<PhpunitDeprecationTriggered|PhpunitErrorTriggered|PhpunitNoticeTriggered|PhpunitWarningTriggered>> $eventsByTest
     */
    private function issuesTriggeredByPhpunitForTests(string $kind, array $eventsByTest, bool $failsRun): void
    {
        foreach ($eventsByTest as $events) {
            foreach ($events as $event) {
                $this->observations[] = [
                    'kind'     => $kind,
                    'origin'   => 'test',
                    'failsRun' => $failsRun,
                    'test'     => $this->test($event->test()),
                    'message'  => $event->message(),
                ];
            }
        }
    }

    /**
     * @param non-empty-string                                                                          $kind
     * @param list<TestRunnerDeprecationTriggered|TestRunnerNoticeTriggered|TestRunnerWarningTriggered> $events
     */
    private function issuesTriggeredByPhpunitForTestRunner(string $kind, array $events, bool $failsRun): void
    {
        foreach ($events as $event) {
            $this->observations[] = [
                'kind'     => $kind,
                'origin'   => 'test-runner',
                'failsRun' => $failsRun,
                'message'  => $event->message(),
            ];
        }
    }

    /**
     * @param non-empty-string $kind
     *
     * @return Observation
     */
    private function issueTriggeredOutsideOfTest(string $kind, TestRunnerIssueDeprecationTriggered|TestRunnerIssueErrorTriggered|TestRunnerIssueNoticeTriggered|TestRunnerIssuePhpDeprecationTriggered|TestRunnerIssuePhpNoticeTriggered|TestRunnerIssuePhpWarningTriggered|TestRunnerIssueWarningTriggered $event, bool $failsRun): array
    {
        $observation = [
            'kind'     => $kind,
            'origin'   => 'test-runner',
            'failsRun' => $failsRun,
        ];

        if ($event instanceof TestRunnerIssueDeprecationTriggered ||
            $event instanceof TestRunnerIssuePhpDeprecationTriggered) {
            $observation['triggers'] = [$this->trigger($event->trigger())];
        }

        $observation['message'] = $event->message();
        $observation['file']    = $event->file();
        $observation['line']    = $event->line();

        if ($event instanceof TestRunnerIssueDeprecationTriggered && $event->trigger()->callerFile() !== null) {
            return $this->withCallers(
                $observation,
                [
                    [
                        'file'  => $event->trigger()->callerFile(),
                        'line'  => $event->trigger()->callerLine(),
                        'count' => 1,
                    ],
                ],
            );
        }

        return $observation;
    }

    /**
     * The file and the line of an observation for a deprecation are those of
     * the code that is deprecated. The code that has to be changed is the code
     * that uses it: this is where the deprecated code was called from.
     *
     * @param Observation                                                                   $observation
     * @param list<array{file: non-empty-string, line: ?positive-int, count: positive-int}> $callers
     *
     * @return Observation
     */
    private function withCallers(array $observation, array $callers): array
    {
        if ($callers === []) {
            return $observation;
        }

        $observation['callers'] = [];

        foreach ($callers as $caller) {
            if ($caller['line'] === null) {
                unset($caller['line']);
            }

            $observation['callers'][] = $caller;
        }

        return $observation;
    }

    private function failsOnDeprecation(Issue $issue): bool
    {
        foreach ($this->triggers($issue) as $trigger) {
            if ($this->failsOnDeprecationWithTrigger($trigger)) {
                return true;
            }
        }

        return false;
    }

    private function failsOnDeprecationTriggeredBy(IssueTrigger $trigger): bool
    {
        return $this->failsOnDeprecationWithTrigger($this->trigger($trigger));
    }

    /**
     * @param 'direct'|'indirect'|'self'|'unknown' $trigger
     */
    private function failsOnDeprecationWithTrigger(string $trigger): bool
    {
        if ($trigger === 'self') {
            return $this->failurePolicy->failOnSelfDeprecation();
        }

        if ($trigger === 'direct') {
            return $this->failurePolicy->failOnDirectDeprecation();
        }

        if ($trigger === 'indirect') {
            return $this->failurePolicy->failOnIndirectDeprecation();
        }

        return $this->failurePolicy->failOnDeprecationWithUnknownTrigger();
    }

    /**
     * @return list<'direct'|'indirect'|'self'|'unknown'>
     */
    private function triggers(Issue $issue): array
    {
        $triggerTypes = $issue->triggerTypes();
        $triggers     = array_keys($triggerTypes);

        if (array_sum($triggerTypes) < $issue->numberOfTimesTriggered()) {
            $triggers[] = 'unknown';
        }

        return $triggers;
    }

    /**
     * @return 'direct'|'indirect'|'self'|'unknown'
     */
    private function trigger(IssueTrigger $trigger): string
    {
        if ($trigger->isSelf()) {
            return 'self';
        }

        if ($trigger->isDirect()) {
            return 'direct';
        }

        if ($trigger->isIndirect()) {
            return 'indirect';
        }

        return 'unknown';
    }

    /**
     * @param Observation       $observation
     * @param 'error'|'failure' $kind
     *
     * @return Observation
     */
    private function withThrowable(array $observation, string $kind, Throwable $throwable, ?ComparisonFailure $comparisonFailure): array
    {
        $type = 'assertion';

        if ($kind === 'error') {
            $type = 'exception';

            if ($throwable->isError()) {
                $type = 'error';
            }

            // PHPUnit ends a test that triggers E_USER_ERROR with a throwable
            // of its own: this is not an error that PHP raised
            if ($throwable->className() === ErrorException::class) {
                $type = 'triggered-error';
            }
        }

        $observation['throwable'] = [
            'class' => $throwable->className(),
            'type'  => $type,
        ];

        $previous = [];
        $current  = $throwable;

        while ($current->hasPrevious()) {
            $current = $current->previous();

            $previous[] = [
                'class'   => $current->className(),
                'message' => $current->message(),
            ];
        }

        if ($previous !== []) {
            $observation['throwable']['previous'] = $previous;
        }

        $observation['message'] = $throwable->message();

        if ($comparisonFailure !== null) {
            $observation['diff'] = $comparisonFailure->diff();
        }

        return $this->withLocation($observation, $throwable);
    }

    /**
     * @param Observation $observation
     *
     * @return Observation
     */
    private function withLocation(array $observation, Throwable $throwable): array
    {
        $trace = [];

        foreach (explode("\n", $throwable->stackTrace()) as $frame) {
            if ($frame === '') {
                continue;
            }

            $trace[] = $frame;
        }

        if ($trace === []) {
            return $observation;
        }

        $separator = strrpos($trace[0], ':');

        if ($separator !== false && is_numeric(substr($trace[0], $separator + 1))) {
            $observation['file'] = substr($trace[0], 0, $separator);
            $observation['line'] = (int) substr($trace[0], $separator + 1);
        }

        $observation['trace'] = $trace;

        return $observation;
    }

    /**
     * @return array{id: non-empty-string, file: string, line?: non-negative-int}
     */
    private function test(Test $test): array
    {
        $result = [
            'id'   => $test->id(),
            'file' => $test->file(),
        ];

        if ($test instanceof TestMethod) {
            $result['line'] = $test->line();
        }

        return $result;
    }

    /**
     * Observations that do not differ in anything but the test, or the test
     * class, they were made for become one observation: the one for the
     * first of these tests or test classes, which then has "count", the
     * number of observations it stands for, and "tests" or "testClasses",
     * the tests or test classes they were made for.
     *
     * Such observations have the same kind, the same phase, the same hook
     * method, the same throwable, the same message, the same diff, and the
     * same stack trace: what they were made for is affected by the same
     * problem, be it the data sets of one test method, the test methods of
     * one test class, or test classes that have something in common, for
     * instance a method that is called before their first test and that
     * they inherit. An observation whose message names the data set it was
     * made for, or whose stack trace has the line of the test method it was
     * made for, is not the same as any other and is listed on its own.
     *
     * What is not kept is where the tests other than the first one are
     * declared: "tests" has their identifiers, which name their test class
     * and their test method. The number of tests of test classes that are
     * skipped as a whole is kept as their sum.
     *
     * @param list<Observation> $observations
     *
     * @return list<Observation>
     */
    private function grouped(array $observations): array
    {
        $groups = [];
        $seen   = [];

        foreach ($observations as $index => $observation) {
            $subject = $this->subjectOf($observation);

            if ($subject === null) {
                // the hash that is the key of a group does not contain this character
                $groups['#' . $index] = ['observation' => $observation, 'count' => 1, 'subject' => '', 'subjects' => []];

                continue;
            }

            $compared = $observation;

            unset($compared[$subject['key']], $compared['numberOfTests']);

            $group = hash('sha256', $subject['key'] . "\0" . serialize($compared));

            if (!isset($groups[$group])) {
                $groups[$group] = ['observation' => $observation, 'count' => 1, 'subject' => $subject['key'], 'subjects' => [$subject['id']]];

                $seen[$group . $subject['id']] = true;

                continue;
            }

            $groups[$group]['count']++;

            if (isset($observation['numberOfTests'], $groups[$group]['observation']['numberOfTests']) &&
                is_int($observation['numberOfTests']) &&
                is_int($groups[$group]['observation']['numberOfTests'])) {
                $groups[$group]['observation']['numberOfTests'] += $observation['numberOfTests'];
            }

            if (!isset($seen[$group . $subject['id']])) {
                $groups[$group]['subjects'][] = $subject['id'];

                $seen[$group . $subject['id']] = true;
            }
        }

        $result = [];

        foreach ($groups as $group) {
            if ($group['count'] === 1) {
                $result[] = $group['observation'];

                continue;
            }

            $subjects = 'tests';

            if ($group['subject'] === 'testClass') {
                $subjects = 'testClasses';
            }

            $observation = [];

            foreach ($group['observation'] as $key => $value) {
                $observation[$key] = $value;

                if ($key === $group['subject']) {
                    $observation['count']   = $group['count'];
                    $observation[$subjects] = $group['subjects'];
                }
            }

            $result[] = $observation;
        }

        return $result;
    }

    /**
     * What an observation was made for: a test or a test class.
     *
     * @param Observation $observation
     *
     * @return ?array{key: 'test'|'testClass', id: non-empty-string}
     */
    private function subjectOf(array $observation): ?array
    {
        if (isset($observation['testClass']) && is_string($observation['testClass']) && $observation['testClass'] !== '') {
            return ['key' => 'testClass', 'id' => $observation['testClass']];
        }

        if (!isset($observation['test']) || !is_array($observation['test'])) {
            return null;
        }

        if (!isset($observation['test']['id']) || !is_string($observation['test']['id'])) {
            return null;
        }

        if ($observation['test']['id'] === '') {
            return null;
        }

        return ['key' => 'test', 'id' => $observation['test']['id']];
    }

    /**
     * The class is the one that declares the method, which is not the test
     * class when the method is inherited: this is where the method is found,
     * and it is the same for every test class that inherits the method.
     *
     * @return non-empty-string
     */
    private function classMethod(ClassMethod $method): string
    {
        $className = $method->className();

        try {
            $className = new ReflectionMethod($className, $method->methodName())->getDeclaringClass()->getName();
        } catch (ReflectionException) {
            // the method is named as it was reported when it cannot be found
        }

        return $className . '::' . $method->methodName();
    }

    private function signature(Throwable $throwable): string
    {
        return $throwable->className() . "\0" . $throwable->message() . "\0" . $throwable->stackTrace();
    }

    /**
     * @return array<non-empty-string, mixed>
     */
    private function invocation(Invocation $invocation): array
    {
        $result = [
            'version'          => $invocation->phpunitVersion(),
            'php'              => $invocation->phpVersion(),
            'workingDirectory' => $invocation->workingDirectory(),
            'time'             => $this->format($invocation->startTime()),
        ];

        $workingDirectory = $invocation->workingDirectory();

        if ($invocation->hasPhar()) {
            $result['phar'] = ['path' => Filesystem::pathRelativeToDirectory($invocation->phar(), $workingDirectory)];

            if ($invocation->hasPharChecksum()) {
                $result['phar']['sha256'] = $invocation->pharChecksum();
            }
        }

        $result['arguments'] = $invocation->arguments();

        if ($invocation->hasConfigurationFile()) {
            $result['configurationFile'] = ['path' => Filesystem::pathRelativeToDirectory($invocation->configurationFile(), $workingDirectory)];

            if ($invocation->hasConfigurationFileChecksum()) {
                $result['configurationFile']['sha256'] = $invocation->configurationFileChecksum();
            }
        }

        $bootstrapScripts = [];

        foreach ($invocation->bootstrapScripts() as $bootstrapScript) {
            $bootstrapScripts[] = Filesystem::pathRelativeToDirectory($bootstrapScript, $workingDirectory);
        }

        $result['bootstrap'] = $bootstrapScripts;

        $extensions = [];

        foreach ($invocation->extensionClasses() as $className) {
            $extensions[] = ['className' => $className];
        }

        $result['extensions'] = $extensions;

        return $result;
    }

    /**
     * The document is a single line, so that a consumer that reads it from a
     * stream that also carries other output can find it as the last line.
     *
     * @param array{schemaVersion: int, invocation: array<non-empty-string, mixed>, outcome: array<non-empty-string, mixed>, tests: array<non-empty-string, int>, observations: list<Observation>} $document
     */
    private function write(array $document): void
    {
        $this->finished = true;

        if ($this->logfile !== null) {
            $this->print($this->logfile, $document);
        }

        if ($this->output === null) {
            return;
        }

        if ($this->detailsLimit !== null) {
            foreach ($document['observations'] as $index => $observation) {
                $document['observations'][$index] = $this->withLimitedDetails($observation, $this->detailsLimit);
            }
        }

        $this->print($this->output, $document);
    }

    /**
     * @param array<non-empty-string, mixed> $document
     */
    private function print(Printer $printer, array $document): void
    {
        $printer->print(
            json_encode(
                $document,
                JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ) . PHP_EOL,
        );

        $printer->flush();
    }

    /**
     * The texts of an observation that the code under test and the tests
     * write, and for the size of which there is no limit, are cut: the
     * message, the diff, the stack trace, and the messages of the previous
     * throwables. The stack trace loses frames from its end, and no frame is
     * cut.
     *
     * "truncated" names what was cut and records how long it was: the number
     * of characters of a text and the number of frames of the stack trace.
     *
     * @param Observation $observation
     *
     * @return Observation
     */
    private function withLimitedDetails(array $observation, DetailsLimit $detailsLimit): array
    {
        $truncated = [];

        foreach (['message', 'diff'] as $key) {
            if (!isset($observation[$key]) || !is_string($observation[$key])) {
                continue;
            }

            $leftOut = $detailsLimit->numberOfCharactersLeftOutOf($observation[$key]);

            if ($leftOut === 0) {
                continue;
            }

            $observation[$key] = $detailsLimit->text($observation[$key]);
            $truncated[$key]   = $detailsLimit->numberOfCharacters() + $leftOut;
        }

        if (isset($observation['trace']) && is_array($observation['trace'])) {
            $trace = [];

            foreach ($observation['trace'] as $frame) {
                if (is_string($frame)) {
                    $trace[] = $frame;
                }
            }

            $frames = $detailsLimit->lines($trace);

            if (count($frames) < count($trace)) {
                $observation['trace'] = $frames;
                $truncated['trace']   = count($trace);
            }
        }

        if (isset($observation['throwable']) &&
            is_array($observation['throwable']) &&
            isset($observation['throwable']['previous']) &&
            is_array($observation['throwable']['previous'])) {
            foreach ($observation['throwable']['previous'] as $index => $previous) {
                if (is_array($previous) && isset($previous['message']) && is_string($previous['message'])) {
                    $leftOut = $detailsLimit->numberOfCharactersLeftOutOf($previous['message']);

                    if ($leftOut > 0) {
                        $previous['message']   = $detailsLimit->text($previous['message']);
                        $previous['truncated'] = ['message' => $detailsLimit->numberOfCharacters() + $leftOut];

                        $observation['throwable']['previous'][$index] = $previous;
                    }
                }
            }
        }

        if ($truncated !== []) {
            $observation['truncated'] = $truncated;
        }

        return $observation;
    }

    private function format(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    /**
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    private function registerSubscribers(Facade $facade): void
    {
        $facade->registerSubscribers(
            new ExecutionStartedSubscriber($this),
            new TestPreparationStartedSubscriber($this),
            new TestPreparedSubscriber($this),
            new TestFinishedSubscriber($this),
            new TestPassedSubscriber($this),
            new TestFailedSubscriber($this),
            new TestErroredSubscriber($this),
            new TestSkippedSubscriber($this),
            new TestSuiteSkippedSubscriber($this),
            new TestMarkedIncompleteSubscriber($this),
            new TestConsideredRiskySubscriber($this),
            new TestTimeLimitExceededSubscriber($this),
            new BeforeFirstTestMethodErroredSubscriber($this),
            new BeforeFirstTestMethodFailedSubscriber($this),
            new AfterLastTestMethodErroredSubscriber($this),
            new AfterLastTestMethodFailedSubscriber($this),
            new BeforeTestMethodCalledSubscriber($this),
            new BeforeTestMethodErroredSubscriber($this),
            new BeforeTestMethodFailedSubscriber($this),
            new PreConditionCalledSubscriber($this),
            new PreConditionErroredSubscriber($this),
            new PreConditionFailedSubscriber($this),
            new PostConditionCalledSubscriber($this),
            new PostConditionErroredSubscriber($this),
            new PostConditionFailedSubscriber($this),
            new PostConditionFinishedSubscriber($this),
            new AfterTestMethodCalledSubscriber($this),
            new AfterTestMethodErroredSubscriber($this),
            new AfterTestMethodFailedSubscriber($this),
            new ChildProcessErroredSubscriber($this),
            new ChildProcessFinishedSubscriber($this),
        );
    }
}
