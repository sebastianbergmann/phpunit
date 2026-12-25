<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework\TestRunner;

use const DIRECTORY_SEPARATOR;
use function array_diff_assoc;
use function array_intersect;
use function array_keys;
use function array_unique;
use function assert;
use function extension_loaded;
use function realpath;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function xdebug_is_debugger_active;
use AssertionError;
use Closure;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\ProcessIsolationException;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Metadata\Api\CodeCoverage as CodeCoverageMetadataApi;
use PHPUnit\Metadata\Api\Fixtures;
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\ErrorHandler;
use PHPUnit\Runner\Exception;
use PHPUnit\Runner\ShutdownHandler;
use PHPUnit\Runner\TimeLimit\TimeLimitExceededException;
use PHPUnit\Runner\TimeLimit\TimeLimitHandler;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use PHPUnit\TextUI\Configuration\SourceFilter;
use SebastianBergmann\CodeCoverage\Exception as CodeCoverageException;
use SebastianBergmann\CodeCoverage\InvalidArgumentException;
use SebastianBergmann\CodeCoverage\Test\Target\Target;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\UnintentionallyCoveredCodeException;
use SebastianBergmann\Invoker\Invoker;
use SebastianBergmann\Invoker\TimeoutException;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestRunner
{
    private Configuration $configuration;
    private Emitter $emitter;
    private RiskyTestChecks $riskyTestChecks;

    /**
     * Whether PHPUnit's error handler handles the issues that are triggered
     * by the test, which it does unless #[WithoutErrorHandler] is used.
     */
    public static function shouldErrorHandlerBeUsed(TestCase $test): bool
    {
        if (MetadataRegistry::parser()->forMethod($test::class, $test->name())->isWithoutErrorHandler()->isNotEmpty()) {
            return false;
        }

        return true;
    }

    /**
     * A time limit cannot be enforced without the pcntl extension, and it is
     * not enforced while a debugger is active, whether it is the configured
     * time limit or the one of an example of a property that is passed.
     */
    public static function canTimeLimitBeEnforced(): bool
    {
        if (extension_loaded('xdebug') && xdebug_is_debugger_active()) {
            // a debugging session cannot be active while the tests for PHPUnit
            // itself are run
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return (new Invoker)->canInvokeWithTimeout();
    }

    /**
     * The message that is printed when the PHP process ends while the test is
     * run.
     */
    public static function messageForPrematureEndOfProcess(TestCase $test): string
    {
        return sprintf('Fatal error: Premature end of PHP process when running %s.', $test->toString());
    }

    public function __construct(Emitter $emitter)
    {
        $this->configuration   = ConfigurationRegistry::get();
        $this->emitter         = $emitter;
        $this->riskyTestChecks = new RiskyTestChecks($this->configuration->reportUselessTests());
    }

    /**
     * @throws \PHPUnit\Framework\Exception
     * @throws \PHPUnit\Util\Exception
     * @throws \SebastianBergmann\Template\InvalidArgumentException
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws NoPreviousThrowableException
     * @throws ProcessIsolationException
     * @throws UnintentionallyCoveredCodeException
     */
    public function run(TestCase $test): void
    {
        if (new ProcessIsolation($this->emitter)->shouldBeUsedFor($test)) {
            new SeparateProcessTestRunner($this->emitter)->run($test);

            return;
        }

        try {
            ShutdownHandler::setMessage(self::messageForPrematureEndOfProcess($test), null, $test->valueObjectForEvents());

            $this->runInProcess($test, false, true);
        } finally {
            ShutdownHandler::resetMessage();
        }
    }

    /**
     * Runs an example of a property, in the process that runs the property.
     * Whether the property is risky for the assertions that its examples
     * performed, for their contribution to code coverage, or because one of
     * them exceeded its time limit, is decided on all of its examples rather
     * than on this one.
     *
     * The message that is printed when the PHP process ends prematurely is
     * not reset once the example has been run, only the description of the
     * example is: the process can also end between the examples of a
     * property, while the arguments of the next one are generated. It is
     * reset by the caller, once the property has been checked or the example
     * has been run on its own.
     *
     * @param bool                             $collectCodeCoverage whether code coverage is collected for the example, if it is collected at all: it is not for the shrinking attempts and the final replay of the minimal counterexample
     * @param ?positive-int                    $timeLimit           the time limit of the example in seconds, which is enforced instead of the configured one whenever a time limit can be enforced, or null for the configured one
     * @param ?Closure(bool): iterable<string> $describe            describes the example when the PHP process ends while the example is run, with or without calling the counterexample formatter
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws UnintentionallyCoveredCodeException
     */
    public function runExampleOfProperty(TestCase $example, bool $collectCodeCoverage, ?int $timeLimit = null, ?Closure $describe = null): ExampleRun
    {
        /*
         * What an example executes for which no code coverage is collected is
         * not recorded for test impact analysis, neither for the property nor
         * as something that is executed outside of the tests: a property that
         * was falsified is run again whatever changed, and what it depends on
         * is what the examples that were checked executed.
         */
        if (!$collectCodeCoverage) {
            CodeCoverage::instance()->pauseRecordingWhatIsExecutedOutsideOfTests();
        }

        try {
            ShutdownHandler::setMessage(self::messageForPrematureEndOfProcess($example), $describe, $example->valueObjectForEvents());

            $contributedToCodeCoverage = $this->runInProcess($example, true, $collectCodeCoverage, $timeLimit);
        } finally {
            ShutdownHandler::setMessage(self::messageForPrematureEndOfProcess($example), null, $example->valueObjectForEvents());

            if (!$collectCodeCoverage) {
                CodeCoverage::instance()->resumeRecordingWhatIsExecutedOutsideOfTests();
            }
        }

        return new ExampleRun(
            $example->numberOfAssertionsPerformed(),
            $example->doesNotPerformAssertions(),
            $contributedToCodeCoverage,
        );
    }

    /**
     * @param ?positive-int $timeLimit the time limit in seconds, null for the configured one
     *
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws UnintentionallyCoveredCodeException
     *
     * @return ?bool whether the test contributed to code coverage, null when this was not checked
     */
    private function runInProcess(TestCase $test, bool $exampleOfProperty, bool $collectCodeCoverageForTest, ?int $timeLimit = null): ?bool
    {
        Assert::resetCount();

        $codeCoverageMetadataApi       = new CodeCoverageMetadataApi;
        $coversTargets                 = TargetCollection::fromArray([]);
        $usesTargets                   = TargetCollection::fromArray([]);
        $shouldCodeCoverageBeCollected = false;

        // the code coverage metadata of a test for which no code coverage data
        // is collected is not looked at: this is an example of a property
        // that is run while the property is shrunk, or for the final replay of
        // its minimal counterexample, and the examples of the property that
        // were checked before report the issues with this metadata, and the
        // deprecated attributes that are used
        if ($collectCodeCoverageForTest) {
            $coversNothingContradiction = false;

            if ($this->configuration->disableCoverageTargeting()) {
                $shouldCodeCoverageBeCollected = true;
            } else {
                $coversTargets = $codeCoverageMetadataApi->coversTargets(
                    $test::class,
                    $test->name(),
                );

                $usesTargets = $codeCoverageMetadataApi->usesTargets(
                    $test::class,
                    $test->name(),
                );

                $coversTargets = $this->removeFilesystemTargetsThatAreNotFirstPartyCode($test, $coversTargets);
                $usesTargets   = $this->removeFilesystemTargetsThatAreNotFirstPartyCode($test, $usesTargets);

                $shouldCodeCoverageBeCollected = $codeCoverageMetadataApi->shouldCodeCoverageBeCollectedFor($test);

                $coversNothingContradiction = $codeCoverageMetadataApi->coversNothingContradictsCoversOrUses(
                    $test::class,
                );
            }

            $this->performSanityChecks($test, $coversTargets, $usesTargets, $coversNothingContradiction);
            $this->warnAboutFixturesThatCannotBeUsed($test);
            $this->reportDeprecatedAttributes($test);
        }

        $error      = false;
        $failure    = false;
        $incomplete = false;
        $risky      = false;
        $skipped    = false;

        if (self::shouldErrorHandlerBeUsed($test)) {
            if ($exampleOfProperty) {
                // the issues that were triggered in the test case context of
                // a property are reported once for the property rather than
                // for each of its examples, see PropertyTestSuite
                ErrorHandler::instance()->enableForTestNotOnCallStack($test->valueObjectForEvents());
            } else {
                $throwableFromDeferredIssue = ErrorHandler::instance()->enable($test);

                if ($throwableFromDeferredIssue !== null) {
                    $test->setThrowableFromDeferredIssue($throwableFromDeferredIssue);
                }
            }
        }

        $contributedToCodeCoverage = null;
        $collectCodeCoverage       = CodeCoverage::instance()->isActive() &&
                               $shouldCodeCoverageBeCollected &&
                               $collectCodeCoverageForTest;

        /*
         * A test that declares that it covers nothing still executes code, and
         * what it executed is what test impact analysis has to know about.
         * What is collected for it must not reach the code coverage report,
         * though, which is what passing false instead of the code coverage
         * targets of the test achieves.
         *
         * Nothing is collected for an example of a property that is run while
         * the property is shrunk, or for the final replay of its minimal
         * counterexample, see runExampleOfProperty().
         */
        $collectCodeCoverageForTestImpactDataOnly = false;

        if (!$collectCodeCoverage &&
            $collectCodeCoverageForTest &&
            CodeCoverage::instance()->isActive() &&
            CodeCoverage::instance()->isRecordingTestImpactData()) {
            $collectCodeCoverage                      = true;
            $collectCodeCoverageForTestImpactDataOnly = true;
            $coversTargets                            = false;
            $usesTargets                              = null;
        }

        if ($collectCodeCoverage) {
            CodeCoverage::instance()->start($test, $collectCodeCoverageForTestImpactDataOnly);
        }

        $reportWhenTestRunIsStopped = null;

        // the events of an example of a property are collected and not
        // dispatched: a test run that is stopped while an example is running
        // is reported with where it was instead
        if (TimeLimitHandler::isActive() && !$exampleOfProperty) {
            $reportWhenTestRunIsStopped = function (TimeLimitExceededException $e) use ($test): void
            {
                $this->reportTestThatWasRunningWhenTestRunWasStopped($test, $e);
            };
        }

        try {
            if ($exampleOfProperty) {
                TimeLimitHandler::enterExampleOfProperty();
            } else {
                TimeLimitHandler::enterTest($reportWhenTestRunIsStopped);
            }

            // The time limit for a test is enforced using the same alarm as the
            // time limit for the test run: when the latter is exceeded first then
            // it is the one that has to be enforced
            if (self::canTimeLimitBeEnforced() &&
                ($timeLimit !== null || $this->shouldTimeLimitBeEnforced($test)) &&
                !TimeLimitHandler::isExceededWithin($this->timeLimitFor($test, $timeLimit))) {
                $risky = $this->runTestWithTimeout($test, $exampleOfProperty, $timeLimit);
            } else {
                $test->runLifecycle();
            }
        } catch (AssertionFailedError $e) {
            $failure = true;

            if ($e instanceof IncompleteTestError) {
                $incomplete = true;
            } elseif ($e instanceof SkippedTest) {
                $skipped = true;
            }
        } catch (AssertionError) {
            $test->addToAssertionCount(1);

            $failure = true;
        } catch (Throwable) {
            $error = true;
        } finally {
            TimeLimitHandler::leave();
        }

        // TestCase::runLifecycle() does not pass on an exception of a registered failure type
        if ($test->status()->isFailure()) {
            $failure = true;
        }

        $test->addToAssertionCount(Assert::getCount());

        $riskyBecauseOfNoAssertions = null;

        if (!$failure) {
            $riskyBecauseOfNoAssertions = $this->riskyTestChecks->performedNoAssertions(
                $test->numberOfAssertionsPerformed(),
                $test->doesNotPerformAssertions(),
            );
        }

        // the code coverage data of an example of a property that passed
        // without performing assertions is held back, because whether the
        // property performed assertions, and therefore whether the data is
        // appended, is decided on all of its examples; it is not held back
        // when the example would be considered risky for lacking code
        // coverage metadata had it performed assertions, and it is not held
        // back when it is only collected so that what the example executed
        // can be recorded: nothing of it reaches the code coverage report,
        // so there is nothing to decide
        $holdBackCodeCoverage = $collectCodeCoverage &&
                                !$collectCodeCoverageForTestImpactDataOnly &&
                                $riskyBecauseOfNoAssertions !== null &&
                                $exampleOfProperty &&
                                $test->status()->isSuccess() &&
                                !$this->lacksRequiredCoverageMetadata($test);

        if ($riskyBecauseOfNoAssertions !== null) {
            $risky = true;
        }

        if (!$error && !$failure && !$incomplete && !$skipped && !$risky &&
            $this->lacksRequiredCoverageMetadata($test)) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                'This test does not define a code coverage target but is expected to do so',
            );

            $risky = true;
        }

        if ($holdBackCodeCoverage) {
            CodeCoverage::instance()->stopAndHoldBack($coversTargets, $usesTargets);
        } elseif ($collectCodeCoverage) {
            $append                 = !$risky && !$incomplete && !$skipped && !self::wasRejected($test);
            $coveredUnintentionally = false;

            if (!$append) {
                $coversTargets = false;
                $usesTargets   = null;
            }

            try {
                CodeCoverage::instance()->stop(
                    $append,
                    $coversTargets,
                    $usesTargets,
                );
            } catch (UnintentionallyCoveredCodeException $cce) {
                $coveredUnintentionally = true;

                $this->emitter->testConsideredRisky(
                    $test->valueObjectForEvents(),
                    CodeCoverage::unintentionallyCoveredCodeMessage($cce),
                );
            } catch (CodeCoverageException) {
                $error = true;
            }

            /*
             * A test that is only collected so that what it executed can be
             * recorded is a test that opted out of code coverage. Whether it
             * contributes to code coverage is not asked of such a test: it did
             * not contribute before test impact data was recorded either.
             */
            if ($append && !$error && !$failure && !$coveredUnintentionally &&
                !$collectCodeCoverageForTestImpactDataOnly &&
                $this->configuration->requireCoverageContribution()) {
                $contributedToCodeCoverage = CodeCoverage::instance()->lastTestContributedToCoverage();

                $riskyBecauseOfNoContribution = $this->riskyTestChecks->didNotContributeToCodeCoverage($contributedToCodeCoverage);

                // whether a property contributes to code coverage is decided
                // on all of its examples
                if ($riskyBecauseOfNoContribution !== null && !$exampleOfProperty) {
                    $this->emitter->testConsideredRisky(
                        $test->valueObjectForEvents(),
                        $riskyBecauseOfNoContribution,
                    );
                }
            }
        }

        ErrorHandler::instance()->disable();

        // whether a property performs assertions is decided on all of its
        // examples
        if (!$error &&
            !$failure &&
            !$incomplete &&
            !$skipped &&
            !$exampleOfProperty &&
            $riskyBecauseOfNoAssertions !== null) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                $riskyBecauseOfNoAssertions,
            );
        }

        $riskyBecauseOfUnexpectedAssertions = $this->riskyTestChecks->performedUnexpectedAssertions(
            $test->numberOfAssertionsPerformed(),
            $test->doesNotPerformAssertions(),
        );

        if (!$exampleOfProperty && $riskyBecauseOfUnexpectedAssertions !== null) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                $riskyBecauseOfUnexpectedAssertions,
            );
        }

        if ($test->hasUnexpectedOutput()) {
            $this->emitter->testPrintedUnexpectedOutput($test->output());
        }

        if ($this->configuration->disallowTestOutput() && $test->hasUnexpectedOutput()) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                sprintf(
                    'Test code or tested code printed unexpected output: %s',
                    rtrim($test->output(), "\r\n"),
                ),
            );
        }

        $this->emitter->testFinished(
            $test->valueObjectForEvents(),
            $test->numberOfAssertionsPerformed(),
        );

        return $contributedToCodeCoverage;
    }

    private function lacksRequiredCoverageMetadata(TestCase $test): bool
    {
        return $this->requiresCoverageMetadata($test) &&
               !$this->hasCoverageMetadata($test::class, $test->name());
    }

    private function requiresCoverageMetadata(TestCase $test): bool
    {
        $size = $test->size();

        if ($size->isSmall()) {
            return $this->configuration->requireCoverageMetadataOnSmallTests();
        }

        if ($size->isMedium()) {
            return $this->configuration->requireCoverageMetadataOnMediumTests();
        }

        if ($size->isLarge()) {
            return $this->configuration->requireCoverageMetadataOnLargeTests();
        }

        return $this->configuration->requireCoverageMetadata();
    }

    /**
     * A fixture that is not there cannot be compared to what it will be later,
     * and the attribute that names it is therefore ignored, just as a code
     * coverage target that cannot be used is ignored.
     *
     * What a test declares that it uses is only looked at when the run records
     * test impact data, which is why the metadata of a test is not parsed for
     * fixtures when that is switched off.
     */
    private function warnAboutFixturesThatCannotBeUsed(TestCase $test): void
    {
        if (!$this->configuration->recordTestImpactData()) {
            return;
        }

        foreach ((new Fixtures)->thatCannotBeResolved($test::class, $test->name()) as $path) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                sprintf(
                    'Fixture "%s" does not exist, the attribute is ignored',
                    $path,
                ),
            );
        }
    }

    /**
     * An attribute that is used on both the test class and the test method, or
     * that is repeated, is reported once for the test.
     */
    private function reportDeprecatedAttributes(TestCase $test): void
    {
        $deprecatedAttributes = [];

        foreach (MetadataRegistry::parser()->forClassAndMethod($test::class, $test->name()) as $metadata) {
            if ($metadata->isBackupGlobals()) {
                $deprecatedAttributes['BackupGlobals'] = true;
            } elseif ($metadata->isBackupStaticProperties()) {
                $deprecatedAttributes['BackupStaticProperties'] = true;
            } elseif ($metadata->isExcludeGlobalVariableFromBackup()) {
                $deprecatedAttributes['ExcludeGlobalVariableFromBackup'] = true;
            } elseif ($metadata->isExcludeStaticPropertyFromBackup()) {
                $deprecatedAttributes['ExcludeStaticPropertyFromBackup'] = true;
            } elseif ($metadata->isPreserveGlobalState()) {
                $deprecatedAttributes['PreserveGlobalState'] = true;
            }
        }

        foreach (array_keys($deprecatedAttributes) as $deprecatedAttribute) {
            $this->emitter->testTriggeredPhpunitDeprecation(
                $test->valueObjectForEvents(),
                sprintf(
                    'The #[%s] attribute is deprecated and will be removed in PHPUnit 15.',
                    $deprecatedAttribute,
                ),
            );
        }
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    private function hasCoverageMetadata(string $className, string $methodName): bool
    {
        if (MetadataRegistry::parser()->forClassAndMethod($className, $methodName)->isCoversNothing()->isNotEmpty()) {
            return true;
        }

        return (new CodeCoverageMetadataApi)->coversTargets($className, $methodName)->isNotEmpty();
    }

    private function shouldTimeLimitBeEnforced(TestCase $test): bool
    {
        if (!$this->configuration->enforceTimeLimit()) {
            return false;
        }

        if (!(($this->configuration->defaultTimeLimit() > 0 || $test->size()->isKnown()))) {
            return false;
        }

        return true;
    }

    /**
     * @param ?positive-int $timeLimit the time limit in seconds, null for the configured one
     *
     * @throws Throwable
     */
    private function runTestWithTimeout(TestCase $test, bool $exampleOfProperty, ?int $timeLimit): bool
    {
        $_timeout = $this->timeLimitFor($test, $timeLimit);

        try {
            (new Invoker)->invoke($test->runLifecycle(...), [], $_timeout);
        } catch (TimeoutException) {
            // an example of a property that exceeds its time limit falsifies
            // the property, which is reported as an error
            if (!$exampleOfProperty) {
                assert($_timeout > 0);

                // tells consumers why the test is considered risky without them
                // having to interpret the message of the event that follows
                $this->emitter->testExceededTimeLimit(
                    $test->valueObjectForEvents(),
                    $_timeout,
                );

                $this->emitter->testConsideredRisky(
                    $test->valueObjectForEvents(),
                    sprintf(
                        'This test was aborted after %d second%s',
                        $_timeout,
                        $_timeout !== 1 ? 's' : '',
                    ),
                );
            }

            return true;
        }

        return false;
    }

    /**
     * A test run that does not end after its time limit was exceeded is
     * stopped while a test is running: the test did not let itself be aborted
     * or the code that is run after it to clean up does not end.
     *
     * @codeCoverageIgnore
     */
    private function reportTestThatWasRunningWhenTestRunWasStopped(TestCase $test, TimeLimitExceededException $e): void
    {
        if ($test->status()->isUnknown()) {
            $test->setStatus(TestStatus::error($e->getMessage()));

            if (!$test->wasPrepared()) {
                $this->emitter->testPreparationErrored(
                    $test->valueObjectForEvents(),
                    $e,
                );
            }

            $this->emitter->testErrored(
                $test->valueObjectForEvents(),
                ThrowableBuilder::from($e),
            );
        }

        // a test that is started is also finished
        $this->emitter->testFinished(
            $test->valueObjectForEvents(),
            $test->numberOfAssertionsPerformed(),
        );
    }

    /**
     * @param ?positive-int $timeLimit the time limit in seconds, null for the configured one
     */
    private function timeLimitFor(TestCase $test, ?int $timeLimit): int
    {
        if ($timeLimit !== null) {
            return $timeLimit;
        }

        $testSize = $test->size();

        if ($testSize->isSmall()) {
            return $this->configuration->timeoutForSmallTests();
        }

        if ($testSize->isMedium()) {
            return $this->configuration->timeoutForMediumTests();
        }

        if ($testSize->isLarge()) {
            return $this->configuration->timeoutForLargeTests();
        }

        return $this->configuration->defaultTimeLimit();
    }

    private function performSanityChecks(TestCase $test, TargetCollection $coversTargets, TargetCollection $usesTargets, bool $coversNothingContradiction): void
    {
        if ($coversNothingContradiction) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                '#[Covers*] and #[Uses*] attributes do not have an effect when the #[CoversNothing] attribute is used',
            );
        }

        $coversAsString = [];
        $usesAsString   = [];

        foreach ($coversTargets as $coversTarget) {
            $coversAsString[] = $coversTarget->description();
        }

        foreach ($usesTargets as $usesTarget) {
            $usesAsString[] = $usesTarget->description();
        }

        $coversDuplicates = array_unique(array_diff_assoc($coversAsString, array_unique($coversAsString)));
        $usesDuplicates   = array_unique(array_diff_assoc($usesAsString, array_unique($usesAsString)));
        $coversAndUses    = array_intersect($coversAsString, $usesAsString);

        foreach ($coversDuplicates as $target) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                sprintf(
                    '%s is targeted multiple times by the same "Covers" attribute',
                    $target,
                ),
            );
        }

        foreach ($usesDuplicates as $target) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                sprintf(
                    '%s is targeted multiple times by the same "Uses" attribute',
                    $target,
                ),
            );
        }

        foreach ($coversAndUses as $target) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                sprintf(
                    '%s is targeted by both "Covers" and "Uses" attributes',
                    $target,
                ),
            );
        }
    }

    private function removeFilesystemTargetsThatAreNotFirstPartyCode(TestCase $test, TargetCollection $targets): TargetCollection
    {
        if (!$this->configuration->source()->notEmpty()) {
            return $targets;
        }

        $filteredTargets = [];
        $warnings        = [];

        foreach ($targets as $target) {
            if ($this->isFilesystemTargetThatIsNotFirstPartyCode($target)) {
                $warnings[] = sprintf(
                    '%s is outside of the code that is configured to be first-party code using <source>, the attribute is ignored',
                    $target->description(),
                );

                continue;
            }

            $filteredTargets[] = $target;
        }

        foreach (array_unique($warnings) as $warning) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                $warning,
            );
        }

        return TargetCollection::fromArray($filteredTargets);
    }

    private function isFilesystemTargetThatIsNotFirstPartyCode(Target $target): bool
    {
        if (!$target->isFile() && !$target->isDirectory() && !$target->isDirectoryRecursively()) {
            return false;
        }

        $path = realpath($target->target());

        if ($path === false) {
            // paths that cannot be resolved are reported by phpunit/php-code-coverage's target validation
            return false;
        }

        if ($target->isFile()) {
            return !SourceFilter::instance()->includes($path);
        }

        return !$this->isDirectoryConfiguredAsFirstPartyCode($path);
    }

    private function isDirectoryConfiguredAsFirstPartyCode(string $directory): bool
    {
        foreach ($this->configuration->source()->includeDirectories() as $includeDirectory) {
            $includeDirectoryPath = realpath($includeDirectory->path());

            if ($includeDirectoryPath === false) {
                continue;
            }

            if ($directory === $includeDirectoryPath) {
                return true;
            }

            if (str_starts_with($directory, $includeDirectoryPath . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the test is an example of a property that was rejected.
     */
    private static function wasRejected(TestCase $test): bool
    {
        $propertyExample = $test->propertyExample();

        if ($propertyExample === null) {
            return false;
        }

        return $propertyExample->wasRejected();
    }
}
