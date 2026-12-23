<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestRunner\TestResult;

use function array_filter;
use function count;
use function str_contains;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollectorFacade;
use PHPUnit\Runner\Receipt\StopCondition;
use PHPUnit\Runner\TimeLimit\TimeLimitHandler;
use PHPUnit\TestRunner\IssueFilter;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Facade
{
    private static ?Collector $collector         = null;
    private static bool $interrupted             = false;
    private static ?StopCondition $stopCondition = null;

    public static function init(): void
    {
        self::collector();
    }

    public static function interrupt(): void
    {
        self::$interrupted = true;
    }

    public static function wasInterrupted(): bool
    {
        return self::$interrupted;
    }

    public static function result(): TestResult
    {
        return self::collector()->result();
    }

    public static function shouldStop(): bool
    {
        if (self::$interrupted) {
            return true;
        }

        // the time limit is not only exceeded by tests: it can also be
        // exceeded by code that is run between two tests
        TimeLimitHandler::check();

        return self::shouldStopForWhatWasCollected();
    }

    /**
     * Whether the test run should stop for what was collected so far, without
     * checking whether the time limit for the test run was exceeded since.
     *
     * The parallel test runner checks the time limit itself while it waits
     * for its worker processes: the tests that are running in them have to be
     * reported as aborted before the event is emitted that stops the test run.
     */
    public static function shouldStopForWhatWasCollected(): bool
    {
        if (self::$interrupted) {
            return true;
        }

        $configuration = ConfigurationRegistry::get();
        $collector     = self::collector();

        if ($collector->wasTimeLimitExceeded()) {
            return true;
        }

        $stopCondition = self::stopConditionThatIsMet($configuration, $collector);

        if ($stopCondition === null) {
            return false;
        }

        self::$stopCondition = $stopCondition;

        return true;
    }

    /**
     * The stopOn* setting that made shouldStop() return true, or null when
     * no such setting ended the test run.
     */
    public static function stopCondition(): ?StopCondition
    {
        return self::$stopCondition;
    }

    private static function stopConditionThatIsMet(Configuration $configuration, Collector $collector): ?StopCondition
    {
        $numberOfErrors   = $collector->numberOfErroredTests();
        $numberOfFailures = $collector->numberOfFailedTests();
        $numberOfWarnings = $collector->numberOfWarnings();
        $numberOfRisky    = $collector->numberOfRiskyTests();

        $stopOnDefect = $configuration->stopOnDefectThreshold();

        if ($stopOnDefect > 0 && ($numberOfErrors + $numberOfFailures + $numberOfWarnings + $numberOfRisky) >= $stopOnDefect) {
            return StopCondition::Defect;
        }

        $stopOnError = $configuration->stopOnErrorThreshold();

        if ($stopOnError > 0 && $numberOfErrors >= $stopOnError) {
            return StopCondition::Error;
        }

        $stopOnFailure = $configuration->stopOnFailureThreshold();

        if ($stopOnFailure > 0 && $numberOfFailures >= $stopOnFailure) {
            return StopCondition::Failure;
        }

        $stopOnWarning = $configuration->stopOnWarningThreshold();

        if ($stopOnWarning > 0 && $numberOfWarnings >= $stopOnWarning) {
            return StopCondition::Warning;
        }

        $stopOnRisky = $configuration->stopOnRiskyThreshold();

        if ($stopOnRisky > 0 && $numberOfRisky >= $stopOnRisky) {
            return StopCondition::Risky;
        }

        if (self::stopOnDeprecation($configuration)) {
            return StopCondition::Deprecation;
        }

        $stopOnNotice = $configuration->stopOnNoticeThreshold();

        if ($stopOnNotice > 0 && $collector->numberOfNotices() >= $stopOnNotice) {
            return StopCondition::Notice;
        }

        $stopOnIncomplete = $configuration->stopOnIncompleteThreshold();

        if ($stopOnIncomplete > 0 && $collector->numberOfIncompleteTests() >= $stopOnIncomplete) {
            return StopCondition::Incomplete;
        }

        $stopOnSkipped = $configuration->stopOnSkippedThreshold();

        if ($stopOnSkipped > 0 && $collector->numberOfSkippedTests() >= $stopOnSkipped) {
            return StopCondition::Skipped;
        }

        return null;
    }

    private static function collector(): Collector
    {
        if (self::$collector === null) {
            $configuration = ConfigurationRegistry::get();

            self::$collector = new Collector(
                EventFacade::instance(),
                new IssueFilter($configuration->source()),
            );
        }

        return self::$collector;
    }

    private static function stopOnDeprecation(Configuration $configuration): bool
    {
        $threshold = $configuration->stopOnDeprecationThreshold();

        if ($threshold === 0) {
            return false;
        }

        $deprecations = DeprecationCollectorFacade::filteredDeprecations();

        if ($configuration->hasSpecificDeprecationToStopOn()) {
            $deprecations = array_filter(
                $deprecations,
                static fn (string $deprecation): bool => str_contains(
                    $deprecation,
                    $configuration->specificDeprecationToStopOn(),
                ),
            );
        }

        return count($deprecations) >= $threshold;
    }
}
