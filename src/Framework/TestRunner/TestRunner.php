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
use function array_unique;
use function assert;
use function extension_loaded;
use function realpath;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function xdebug_is_debugger_active;
use AssertionError;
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
final class TestRunner
{
    private readonly Configuration $configuration;
    private readonly Emitter $emitter;

    public function __construct(Emitter $emitter)
    {
        $this->configuration = ConfigurationRegistry::get();
        $this->emitter       = $emitter;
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
            ShutdownHandler::setMessage(sprintf('Fatal error: Premature end of PHP process when running %s.', $test->toString()));

            $this->runInProcess($test);
        } finally {
            ShutdownHandler::resetMessage();
        }
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     * @throws UnintentionallyCoveredCodeException
     */
    private function runInProcess(TestCase $test): void
    {
        Assert::resetCount();

        $codeCoverageMetadataApi    = new CodeCoverageMetadataApi;
        $coversTargets              = TargetCollection::fromArray([]);
        $usesTargets                = TargetCollection::fromArray([]);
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

        $error      = false;
        $failure    = false;
        $incomplete = false;
        $risky      = false;
        $skipped    = false;

        if ($this->shouldErrorHandlerBeUsed($test)) {
            $throwableFromDeferredIssue = ErrorHandler::instance()->enable($test);

            if ($throwableFromDeferredIssue !== null) {
                $test->setThrowableFromDeferredIssue($throwableFromDeferredIssue);
            }
        }

        $collectCodeCoverage = CodeCoverage::instance()->isActive() &&
                               $shouldCodeCoverageBeCollected;

        if ($collectCodeCoverage) {
            CodeCoverage::instance()->start($test);
        }

        $reportWhenTestRunIsStopped = null;

        if (TimeLimitHandler::isActive()) {
            $reportWhenTestRunIsStopped = function (TimeLimitExceededException $e) use ($test): void
            {
                $this->reportTestThatWasRunningWhenTestRunWasStopped($test, $e);
            };
        }

        try {
            TimeLimitHandler::enterTest($reportWhenTestRunIsStopped);

            if ($this->canTimeLimitBeEnforced() &&
                $this->shouldTimeLimitBeEnforced($test)) {
                $risky = $this->runTestWithTimeout($test);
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

        if (!$failure &&
            $this->configuration->reportUselessTests() &&
            !$test->doesNotPerformAssertions() &&
            $test->numberOfAssertionsPerformed() === 0) {
            $risky = true;
        }

        if (!$error && !$failure && !$incomplete && !$skipped && !$risky &&
            $this->requiresCoverageMetadata($test) &&
            !$this->hasCoverageMetadata($test::class, $test->name())) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                'This test does not define a code coverage target but is expected to do so',
            );

            $risky = true;
        }

        if ($collectCodeCoverage) {
            $append                 = !$risky && !$incomplete && !$skipped;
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
                    "This test executed code that is not listed as code to be covered or used:\n" .
                    $cce->getMessage(),
                );
            } catch (CodeCoverageException) {
                $error = true;
            }

            if ($append && !$error && !$failure && !$coveredUnintentionally &&
                $this->configuration->requireCoverageContribution() &&
                !CodeCoverage::instance()->lastTestContributedToCoverage()) {
                $this->emitter->testConsideredRisky(
                    $test->valueObjectForEvents(),
                    'This test does not contribute to code coverage',
                );
            }
        }

        ErrorHandler::instance()->disable();

        if (!$error &&
            !$failure &&
            !$incomplete &&
            !$skipped &&
            $this->configuration->reportUselessTests() &&
            !$test->doesNotPerformAssertions() &&
            $test->numberOfAssertionsPerformed() === 0) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                'This test did not perform any assertions',
            );
        }

        if ($test->doesNotPerformAssertions() &&
            $test->numberOfAssertionsPerformed() > 0) {
            $this->emitter->testConsideredRisky(
                $test->valueObjectForEvents(),
                sprintf(
                    'This test is not expected to perform assertions but performed %d assertion%s',
                    $test->numberOfAssertionsPerformed(),
                    $test->numberOfAssertionsPerformed() > 1 ? 's' : '',
                ),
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

        if ($test->wasPrepared()) {
            $this->emitter->testFinished(
                $test->valueObjectForEvents(),
                $test->numberOfAssertionsPerformed(),
            );
        }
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

    private function canTimeLimitBeEnforced(): bool
    {
        return (new Invoker)->canInvokeWithTimeout();
    }

    private function shouldTimeLimitBeEnforced(TestCase $test): bool
    {
        if (!$this->configuration->enforceTimeLimit()) {
            return false;
        }

        if (!(($this->configuration->defaultTimeLimit() > 0 || $test->size()->isKnown()))) {
            return false;
        }

        // The time limit for a test is enforced using the same alarm as the
        // time limit for the test run: when the latter is exceeded first then
        // it is the one that has to be enforced
        if (TimeLimitHandler::isExceededWithin($this->timeLimitFor($test))) {
            return false;
        }

        if (extension_loaded('xdebug') && xdebug_is_debugger_active()) {
            // a debugging session cannot be active while the tests for PHPUnit
            // itself are run
            // @codeCoverageIgnoreStart
            return false;
            // @codeCoverageIgnoreEnd
        }

        return true;
    }

    /**
     * @throws Throwable
     */
    private function runTestWithTimeout(TestCase $test): bool
    {
        $_timeout = $this->timeLimitFor($test);

        try {
            (new Invoker)->invoke($test->runLifecycle(...), [], $_timeout);
        } catch (TimeoutException) {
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
            $throwable = ThrowableBuilder::from($e);

            $test->setStatus(TestStatus::error($e->getMessage()));

            if (!$test->wasPrepared()) {
                $this->emitter->testPreparationErrored(
                    $test->valueObjectForEvents(),
                    $throwable,
                );
            }

            $this->emitter->testErrored(
                $test->valueObjectForEvents(),
                $throwable,
            );
        }

        if ($test->wasPrepared()) {
            $this->emitter->testFinished(
                $test->valueObjectForEvents(),
                $test->numberOfAssertionsPerformed(),
            );
        }
    }

    private function timeLimitFor(TestCase $test): int
    {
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

    private function shouldErrorHandlerBeUsed(TestCase $test): bool
    {
        if (MetadataRegistry::parser()->forMethod($test::class, $test->name())->isWithoutErrorHandler()->isNotEmpty()) {
            return false;
        }

        return true;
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
}
