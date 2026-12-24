<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event;

use PHPUnit\Event\Code\ComparisonFailure;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\TestRunner\ChildProcessReason;
use PHPUnit\Event\TestSuite\TestSuite;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite as FrameworkTestSuite;
use PHPUnit\Metadata\DataProvider;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\TextUI\Configuration\Configuration;
use SebastianBergmann\Comparator\Comparator;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This interface is not covered by the backward compatibility promise for PHPUnit
 */
interface Emitter
{
    public function applicationStarted(): void;

    public function testRunnerStarted(): void;

    public function testRunnerConfigured(Configuration $configuration): void;

    /**
     * @param non-empty-string $filename
     */
    public function testRunnerBootstrapFinished(string $filename): void;

    /**
     * @param class-string          $className
     * @param array<string, string> $parameters
     */
    public function testRunnerBootstrappedExtension(string $className, array $parameters): void;

    /**
     * @param class-string     $testClassName
     * @param non-empty-string $testMethodName
     */
    public function dataProviderMethodCalled(string $testClassName, string $testMethodName, DataProvider $dataProvider): void;

    /**
     * @param class-string     $testClassName
     * @param non-empty-string $testMethodName
     */
    public function dataProviderMethodFinished(string $testClassName, string $testMethodName, DataProvider ...$calledDataProviders): void;

    public function testSuiteLoaded(TestSuite $testSuite): void;

    public function testSuiteFiltered(FrameworkTestSuite $testSuite): void;

    /**
     * @param list<non-empty-string> $pipeline
     */
    public function testSuiteSorted(array $pipeline): void;

    public function testRunnerEventFacadeSealed(): void;

    public function testRunnerExecutionStarted(TestSuite $testSuite): void;

    public function testRunnerDisabledGarbageCollection(): void;

    public function testRunnerTriggeredGarbageCollection(): void;

    /**
     * @param non-empty-string $message
     */
    public function testSuiteSkipped(TestSuite $testSuite, string $message): void;

    public function testSuiteStarted(TestSuite $testSuite): void;

    public function testPreparationStarted(Code\Test $test): void;

    public function testPreparationErrored(Code\Test $test, \Throwable $throwable): void;

    public function testPreparationFailed(Code\Test $test, \Throwable $throwable): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function beforeFirstTestMethodCalled(string $testClassName, string $calledMethodName): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function beforeFirstTestMethodErrored(string $testClassName, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function beforeFirstTestMethodFailed(string $testClassName, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       ...$calledMethodNames
     */
    public function beforeFirstTestMethodFinished(string $testClassName, string ...$calledMethodNames): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function beforeTestMethodCalled(TestMethod $test, string $calledMethodName): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function beforeTestMethodErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function beforeTestMethodFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string ...$calledMethodNames
     */
    public function beforeTestMethodFinished(TestMethod $test, string ...$calledMethodNames): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function preConditionCalled(TestMethod $test, string $calledMethodName): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function preConditionErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function preConditionFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string ...$calledMethodNames
     */
    public function preConditionFinished(TestMethod $test, string ...$calledMethodNames): void;

    public function testPrepared(Code\Test $test): void;

    /**
     * @param class-string<Comparator> $className
     */
    public function testRegisteredComparator(string $className): void;

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    public function testUsedCustomMethodInvocation(TestMethod $test, string $className, string $methodName): void;

    /**
     * @param class-string $className
     */
    public function testCreatedMockObject(string $className): void;

    /**
     * @param list<class-string> $interfaces
     */
    public function testCreatedMockObjectForIntersectionOfInterfaces(array $interfaces): void;

    /**
     * @param class-string $className
     */
    public function testCreatedPartialMockObject(string $className, string ...$methodNames): void;

    /**
     * @param class-string $className
     */
    public function testCreatedStub(string $className): void;

    /**
     * @param list<class-string> $interfaces
     */
    public function testCreatedStubForIntersectionOfInterfaces(array $interfaces): void;

    public function testErrored(Code\Test $test, Throwable $throwable): void;

    public function testFailed(Code\Test $test, Throwable $throwable, ?ComparisonFailure $comparisonFailure): void;

    public function testAttemptErrored(Code\Test $test, Throwable $throwable, Telemetry\Duration $duration): void;

    public function testAttemptFailed(Code\Test $test, Throwable $throwable, ?ComparisonFailure $comparisonFailure, Telemetry\Duration $duration): void;

    public function testPassed(Code\Test $test): void;

    /**
     * @param non-negative-int          $seed
     * @param non-negative-int          $numberOfExamplesChecked
     * @param non-negative-int          $numberOfExplicitExamplesChecked
     * @param non-negative-int          $numberOfExamplesRejected
     * @param list<Code\Classification> $classifications
     * @param list<Code\ObservedValues> $observations
     * @param list<Code\TargetedScore>  $targets
     */
    public function testPropertyChecked(Code\Test $test, int $seed, int $numberOfExamplesChecked, int $numberOfExplicitExamplesChecked, int $numberOfExamplesRejected, array $classifications, array $observations, array $targets): void;

    /**
     * @param non-negative-int              $seed
     * @param non-negative-int              $numberOfExamplesChecked
     * @param non-negative-int              $numberOfShrinkingAttempts
     * @param non-negative-int              $numberOfShrinkingSteps
     * @param list<Code\OtherFalsification> $otherFalsifications
     * @param non-negative-int              $numberOfReplays
     * @param non-negative-int              $numberOfReproductions
     */
    public function testPropertyFalsified(Code\Test $test, int $seed, int $numberOfExamplesChecked, int $numberOfShrinkingAttempts, int $numberOfShrinkingSteps, bool $shrinkingBudgetExhausted, bool $shrinkingInterrupted, Code\Counterexample $counterexample, array $otherFalsifications, int $numberOfReplays, int $numberOfReproductions): void;

    /**
     * @param non-empty-string $message
     */
    public function testConsideredRisky(Code\Test $test, string $message): void;

    /**
     * @param positive-int $timeLimit
     */
    public function testExceededTimeLimit(Code\Test $test, int $timeLimit): void;

    public function testMarkedAsIncomplete(Code\Test $test, Throwable $throwable): void;

    /**
     * @param non-empty-string $message
     */
    public function testSkipped(Code\Test $test, string $message): void;

    /**
     * @param non-empty-string $message
     */
    public function testTriggeredPhpunitDeprecation(?Code\Test $test, string $message): void;

    /**
     * @param non-empty-string $message
     */
    public function testTriggeredPhpunitNotice(Code\Test $test, string $message): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredPhpDeprecation(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByTest, bool $ignoredByFilter, IssueTrigger $trigger): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $stackTrace
     */
    public function testTriggeredDeprecation(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByTest, bool $ignoredByFilter, IssueTrigger $trigger, string $stackTrace): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredError(Code\Test $test, string $message, string $file, int $line, bool $suppressed): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredNotice(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredPhpNotice(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredWarning(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testTriggeredPhpWarning(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     */
    public function testTriggeredPhpunitError(Code\Test $test, string $message): void;

    /**
     * @param non-empty-string $message
     */
    public function testTriggeredPhpunitWarning(Code\Test $test, string $message): void;

    /**
     * @param non-empty-string $output
     */
    public function testPrintedUnexpectedOutput(string $output): void;

    /**
     * @param non-empty-string $additionalInformation
     */
    public function testProvidedAdditionalInformation(TestMethod $test, string $additionalInformation): void;

    /**
     * @param non-negative-int $numberOfAssertionsPerformed
     */
    public function testFinished(Code\Test $test, int $numberOfAssertionsPerformed): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function postConditionCalled(TestMethod $test, string $calledMethodName): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function postConditionErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function postConditionFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string ...$calledMethodNames
     */
    public function postConditionFinished(TestMethod $test, string ...$calledMethodNames): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function afterTestMethodCalled(TestMethod $test, string $calledMethodName): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function afterTestMethodErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string $calledMethodName
     */
    public function afterTestMethodFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param non-empty-string ...$calledMethodNames
     */
    public function afterTestMethodFinished(TestMethod $test, string ...$calledMethodNames): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function afterLastTestMethodCalled(string $testClassName, string $calledMethodName): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function afterLastTestMethodErrored(string $testClassName, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     */
    public function afterLastTestMethodFailed(string $testClassName, string $calledMethodName, \Throwable $throwable): void;

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       ...$calledMethodNames
     */
    public function afterLastTestMethodFinished(string $testClassName, string ...$calledMethodNames): void;

    public function testSuiteFinished(TestSuite $testSuite): void;

    public function childProcessStarted(ChildProcessReason $reason): void;

    /**
     * @param non-empty-string $message
     */
    public function childProcessErrored(ChildProcessReason $reason, string $message, ?int $exitCode, ?int $signal): void;

    public function childProcessFinished(ChildProcessReason $reason, string $stdout, string $stderr, ?int $exitCode, ?int $signal): void;

    public function testRunnerStartedStaticAnalysisForCodeCoverage(): void;

    /**
     * @param non-negative-int $cacheHits
     * @param non-negative-int $cacheMisses
     */
    public function testRunnerFinishedStaticAnalysisForCodeCoverage(int $cacheHits, int $cacheMisses): void;

    /**
     * @param non-empty-string $message
     */
    public function testRunnerTriggeredPhpunitDeprecation(string $message): void;

    /**
     * @param non-empty-string $message
     */
    public function testRunnerTriggeredPhpunitNotice(string $message): void;

    /**
     * @param non-empty-string $message
     */
    public function testRunnerTriggeredPhpunitWarning(string $message): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredPhpNotice(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredNotice(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredPhpWarning(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredWarning(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredPhpDeprecation(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByFilter, IssueTrigger $trigger): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $stackTrace
     */
    public function testRunnerTriggeredDeprecation(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByFilter, IssueTrigger $trigger, string $stackTrace): void;

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     */
    public function testRunnerTriggeredError(string $message, string $file, int $line, bool $suppressed): void;

    public function testRunnerEnabledGarbageCollection(): void;

    public function testRunnerExecutionAborted(): void;

    public function testRunnerExecutionFinished(): void;

    public function testRunnerFinished(): void;

    /**
     * @param positive-int $timeLimit
     */
    public function testRunnerTimeLimitExceeded(int $timeLimit): void;

    public function applicationFinished(Outcome $outcome): void;
}
