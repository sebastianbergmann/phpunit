<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\XmlConfiguration;

use PHPUnit\Runner\ExecutionOrder\Order;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @immutable
 */
final readonly class PHPUnit
{
    /**
     * @var ?non-empty-string
     */
    private ?string $cacheDirectory;
    private bool $recordTestRunHistory;
    private int|string $columns;

    /**
     * @var non-empty-string
     */
    private string $colors;
    private bool $stderr;
    private bool $displayDetailsOnAllIssues;
    private bool $displayDetailsOnIncompleteTests;
    private bool $displayDetailsOnSkippedTests;
    private bool $displayDetailsOnTestsThatTriggerDeprecations;
    private bool $displayDetailsOnPhpunitDeprecations;
    private bool $displayDetailsOnPhpunitNotices;
    private bool $displayDetailsOnTestsThatTriggerErrors;
    private bool $displayDetailsOnTestsThatTriggerNotices;
    private bool $displayDetailsOnTestsThatTriggerWarnings;
    private bool $displayPropertyStatistics;
    private bool $reverseDefectList;
    private bool $requireCoverageMetadata;
    private bool $requireCoverageMetadataOnSmallTests;
    private bool $requireCoverageMetadataOnMediumTests;
    private bool $requireCoverageMetadataOnLargeTests;
    private bool $requireSealedMockObjects;

    /**
     * @var ?non-empty-string
     */
    private ?string $bootstrap;

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private array $bootstrapForTestSuite;
    private bool $processIsolation;
    private bool $failOnAllIssues;
    private bool $failOnDeprecation;
    private bool $hasFailOnDeprecation;
    private bool $failOnSelfDeprecation;
    private bool $hasFailOnSelfDeprecation;
    private bool $failOnDirectDeprecation;
    private bool $hasFailOnDirectDeprecation;
    private bool $failOnIndirectDeprecation;
    private bool $hasFailOnIndirectDeprecation;
    private bool $failOnPhpunitDeprecation;
    private bool $hasFailOnPhpunitDeprecation;
    private bool $failOnPhpunitNotice;
    private bool $hasFailOnPhpunitNotice;
    private bool $failOnPhpunitWarning;
    private bool $hasFailOnPhpunitWarning;
    private bool $failOnEmptyTestSuite;
    private bool $hasFailOnEmptyTestSuite;
    private bool $failOnIncomplete;
    private bool $hasFailOnIncomplete;
    private bool $failOnNotice;
    private bool $hasFailOnNotice;
    private bool $failOnRisky;
    private bool $hasFailOnRisky;
    private bool $failOnSkipped;
    private bool $hasFailOnSkipped;
    private bool $failOnWarning;
    private bool $hasFailOnWarning;

    /**
     * @var non-negative-int
     */
    private int $stopOnDefect;

    /**
     * @var non-negative-int
     */
    private int $stopOnDeprecation;

    /**
     * @var non-negative-int
     */
    private int $stopOnError;

    /**
     * @var non-negative-int
     */
    private int $stopOnFailure;

    /**
     * @var non-negative-int
     */
    private int $stopOnIncomplete;

    /**
     * @var non-negative-int
     */
    private int $stopOnNotice;

    /**
     * @var non-negative-int
     */
    private int $stopOnRisky;

    /**
     * @var non-negative-int
     */
    private int $stopOnSkipped;

    /**
     * @var non-negative-int
     */
    private int $stopOnWarning;
    private bool $beStrictAboutChangesToGlobalState;
    private bool $beStrictAboutOutputDuringTests;
    private bool $beStrictAboutTestsThatDoNotTestAnything;
    private bool $beStrictAboutCoverageMetadata;
    private bool $requireCoverageContribution;
    private bool $enforceTimeLimit;

    /**
     * @var non-negative-int
     */
    private int $defaultTimeLimit;

    /**
     * @var positive-int
     */
    private int $timeoutForSmallTests;

    /**
     * @var positive-int
     */
    private int $timeoutForMediumTests;

    /**
     * @var positive-int
     */
    private int $timeoutForLargeTests;

    /**
     * @var ?non-empty-string
     */
    private ?string $defaultTestSuite;

    /**
     * @var list<Order>
     */
    private array $executionOrder;
    private bool $resolveDependencies;
    private bool $backupGlobals;
    private bool $backupStaticProperties;
    private bool $testdoxPrinter;
    private bool $testdoxPrinterSummary;
    private bool $controlGarbageCollector;

    /**
     * @var positive-int
     */
    private int $numberOfTestsBeforeGarbageCollection;

    /**
     * @var positive-int
     */
    private int $diffContext;

    /**
     * @var non-negative-int
     */
    private int $triggeringTestsLimit;

    /**
     * @var non-negative-int
     */
    private int $shortenArraysForExportThreshold;
    private bool $warnWhenPhpIsNotConfiguredForDevelopment;
    private bool $cacheTestIndex;
    private bool $recordTestImpactData;
    private bool $deriveTestImpactDataFromCoverageTargets;

    /**
     * @var non-negative-int
     */
    private int $numberOfTestClassesBeforeWorkerRecycling;
    private ?bool $reseedRandomNumberGenerators;

    /**
     * @param ?non-empty-string                         $cacheDirectory
     * @param non-empty-string                          $colors
     * @param ?non-empty-string                         $bootstrap
     * @param array<non-empty-string, non-empty-string> $bootstrapForTestSuite
     * @param non-negative-int                          $stopOnDefect
     * @param non-negative-int                          $stopOnDeprecation
     * @param non-negative-int                          $stopOnError
     * @param non-negative-int                          $stopOnFailure
     * @param non-negative-int                          $stopOnIncomplete
     * @param non-negative-int                          $stopOnNotice
     * @param non-negative-int                          $stopOnRisky
     * @param non-negative-int                          $stopOnSkipped
     * @param non-negative-int                          $stopOnWarning
     * @param non-negative-int                          $defaultTimeLimit
     * @param positive-int                              $timeoutForSmallTests
     * @param positive-int                              $timeoutForMediumTests
     * @param positive-int                              $timeoutForLargeTests
     * @param ?non-empty-string                         $defaultTestSuite
     * @param list<Order>                               $executionOrder
     * @param positive-int                              $numberOfTestsBeforeGarbageCollection
     * @param non-negative-int                          $shortenArraysForExportThreshold
     * @param positive-int                              $diffContext
     * @param non-negative-int                          $triggeringTestsLimit
     * @param non-negative-int                          $numberOfTestClassesBeforeWorkerRecycling
     */
    public function __construct(?string $cacheDirectory, bool $recordTestRunHistory, int|string $columns, string $colors, bool $stderr, bool $displayDetailsOnAllIssues, bool $displayDetailsOnIncompleteTests, bool $displayDetailsOnSkippedTests, bool $displayDetailsOnTestsThatTriggerDeprecations, bool $displayDetailsOnPhpunitDeprecations, bool $displayDetailsOnPhpunitNotices, bool $displayDetailsOnTestsThatTriggerErrors, bool $displayDetailsOnTestsThatTriggerNotices, bool $displayDetailsOnTestsThatTriggerWarnings, bool $displayPropertyStatistics, bool $reverseDefectList, bool $requireCoverageMetadata, bool $requireCoverageMetadataOnSmallTests, bool $requireCoverageMetadataOnMediumTests, bool $requireCoverageMetadataOnLargeTests, bool $requireSealedMockObjects, ?string $bootstrap, array $bootstrapForTestSuite, bool $processIsolation, bool $failOnAllIssues, bool $failOnDeprecation, bool $hasFailOnDeprecation, bool $failOnSelfDeprecation, bool $hasFailOnSelfDeprecation, bool $failOnDirectDeprecation, bool $hasFailOnDirectDeprecation, bool $failOnIndirectDeprecation, bool $hasFailOnIndirectDeprecation, bool $failOnPhpunitDeprecation, bool $hasFailOnPhpunitDeprecation, bool $failOnPhpunitNotice, bool $hasFailOnPhpunitNotice, bool $failOnPhpunitWarning, bool $hasFailOnPhpunitWarning, bool $failOnEmptyTestSuite, bool $hasFailOnEmptyTestSuite, bool $failOnIncomplete, bool $hasFailOnIncomplete, bool $failOnNotice, bool $hasFailOnNotice, bool $failOnRisky, bool $hasFailOnRisky, bool $failOnSkipped, bool $hasFailOnSkipped, bool $failOnWarning, bool $hasFailOnWarning, int $stopOnDefect, int $stopOnDeprecation, int $stopOnError, int $stopOnFailure, int $stopOnIncomplete, int $stopOnNotice, int $stopOnRisky, int $stopOnSkipped, int $stopOnWarning, bool $beStrictAboutChangesToGlobalState, bool $beStrictAboutOutputDuringTests, bool $beStrictAboutTestsThatDoNotTestAnything, bool $beStrictAboutCoverageMetadata, bool $requireCoverageContribution, bool $enforceTimeLimit, int $defaultTimeLimit, int $timeoutForSmallTests, int $timeoutForMediumTests, int $timeoutForLargeTests, ?string $defaultTestSuite, array $executionOrder, bool $resolveDependencies, bool $backupGlobals, bool $backupStaticProperties, bool $testdoxPrinter, bool $testdoxPrinterSummary, bool $controlGarbageCollector, int $numberOfTestsBeforeGarbageCollection, int $shortenArraysForExportThreshold, int $diffContext, int $triggeringTestsLimit, bool $warnWhenPhpIsNotConfiguredForDevelopment, bool $cacheTestIndex, bool $recordTestImpactData, bool $deriveTestImpactDataFromCoverageTargets, int $numberOfTestClassesBeforeWorkerRecycling, ?bool $reseedRandomNumberGenerators)
    {
        $this->cacheDirectory                               = $cacheDirectory;
        $this->recordTestRunHistory                         = $recordTestRunHistory;
        $this->columns                                      = $columns;
        $this->colors                                       = $colors;
        $this->stderr                                       = $stderr;
        $this->displayDetailsOnAllIssues                    = $displayDetailsOnAllIssues;
        $this->displayDetailsOnIncompleteTests              = $displayDetailsOnIncompleteTests;
        $this->displayDetailsOnSkippedTests                 = $displayDetailsOnSkippedTests;
        $this->displayDetailsOnTestsThatTriggerDeprecations = $displayDetailsOnTestsThatTriggerDeprecations;
        $this->displayDetailsOnPhpunitDeprecations          = $displayDetailsOnPhpunitDeprecations;
        $this->displayDetailsOnPhpunitNotices               = $displayDetailsOnPhpunitNotices;
        $this->displayDetailsOnTestsThatTriggerErrors       = $displayDetailsOnTestsThatTriggerErrors;
        $this->displayDetailsOnTestsThatTriggerNotices      = $displayDetailsOnTestsThatTriggerNotices;
        $this->displayDetailsOnTestsThatTriggerWarnings     = $displayDetailsOnTestsThatTriggerWarnings;
        $this->displayPropertyStatistics                    = $displayPropertyStatistics;
        $this->reverseDefectList                            = $reverseDefectList;
        $this->requireCoverageMetadata                      = $requireCoverageMetadata;
        $this->requireCoverageMetadataOnSmallTests          = $requireCoverageMetadataOnSmallTests;
        $this->requireCoverageMetadataOnMediumTests         = $requireCoverageMetadataOnMediumTests;
        $this->requireCoverageMetadataOnLargeTests          = $requireCoverageMetadataOnLargeTests;
        $this->requireSealedMockObjects                     = $requireSealedMockObjects;
        $this->bootstrap                                    = $bootstrap;
        $this->bootstrapForTestSuite                        = $bootstrapForTestSuite;
        $this->processIsolation                             = $processIsolation;
        $this->failOnAllIssues                              = $failOnAllIssues;
        $this->failOnDeprecation                            = $failOnDeprecation;
        $this->hasFailOnDeprecation                         = $hasFailOnDeprecation;
        $this->failOnSelfDeprecation                        = $failOnSelfDeprecation;
        $this->hasFailOnSelfDeprecation                     = $hasFailOnSelfDeprecation;
        $this->failOnDirectDeprecation                      = $failOnDirectDeprecation;
        $this->hasFailOnDirectDeprecation                   = $hasFailOnDirectDeprecation;
        $this->failOnIndirectDeprecation                    = $failOnIndirectDeprecation;
        $this->hasFailOnIndirectDeprecation                 = $hasFailOnIndirectDeprecation;
        $this->failOnPhpunitDeprecation                     = $failOnPhpunitDeprecation;
        $this->hasFailOnPhpunitDeprecation                  = $hasFailOnPhpunitDeprecation;
        $this->failOnPhpunitNotice                          = $failOnPhpunitNotice;
        $this->hasFailOnPhpunitNotice                       = $hasFailOnPhpunitNotice;
        $this->failOnPhpunitWarning                         = $failOnPhpunitWarning;
        $this->hasFailOnPhpunitWarning                      = $hasFailOnPhpunitWarning;
        $this->failOnEmptyTestSuite                         = $failOnEmptyTestSuite;
        $this->hasFailOnEmptyTestSuite                      = $hasFailOnEmptyTestSuite;
        $this->failOnIncomplete                             = $failOnIncomplete;
        $this->hasFailOnIncomplete                          = $hasFailOnIncomplete;
        $this->failOnNotice                                 = $failOnNotice;
        $this->hasFailOnNotice                              = $hasFailOnNotice;
        $this->failOnRisky                                  = $failOnRisky;
        $this->hasFailOnRisky                               = $hasFailOnRisky;
        $this->failOnSkipped                                = $failOnSkipped;
        $this->hasFailOnSkipped                             = $hasFailOnSkipped;
        $this->failOnWarning                                = $failOnWarning;
        $this->hasFailOnWarning                             = $hasFailOnWarning;
        $this->stopOnDefect                                 = $stopOnDefect;
        $this->stopOnDeprecation                            = $stopOnDeprecation;
        $this->stopOnError                                  = $stopOnError;
        $this->stopOnFailure                                = $stopOnFailure;
        $this->stopOnIncomplete                             = $stopOnIncomplete;
        $this->stopOnNotice                                 = $stopOnNotice;
        $this->stopOnRisky                                  = $stopOnRisky;
        $this->stopOnSkipped                                = $stopOnSkipped;
        $this->stopOnWarning                                = $stopOnWarning;
        $this->beStrictAboutChangesToGlobalState            = $beStrictAboutChangesToGlobalState;
        $this->beStrictAboutOutputDuringTests               = $beStrictAboutOutputDuringTests;
        $this->beStrictAboutTestsThatDoNotTestAnything      = $beStrictAboutTestsThatDoNotTestAnything;
        $this->beStrictAboutCoverageMetadata                = $beStrictAboutCoverageMetadata;
        $this->requireCoverageContribution                  = $requireCoverageContribution;
        $this->enforceTimeLimit                             = $enforceTimeLimit;
        $this->defaultTimeLimit                             = $defaultTimeLimit;
        $this->timeoutForSmallTests                         = $timeoutForSmallTests;
        $this->timeoutForMediumTests                        = $timeoutForMediumTests;
        $this->timeoutForLargeTests                         = $timeoutForLargeTests;
        $this->defaultTestSuite                             = $defaultTestSuite;
        $this->executionOrder                               = $executionOrder;
        $this->resolveDependencies                          = $resolveDependencies;
        $this->backupGlobals                                = $backupGlobals;
        $this->backupStaticProperties                       = $backupStaticProperties;
        $this->testdoxPrinter                               = $testdoxPrinter;
        $this->testdoxPrinterSummary                        = $testdoxPrinterSummary;
        $this->controlGarbageCollector                      = $controlGarbageCollector;
        $this->numberOfTestsBeforeGarbageCollection         = $numberOfTestsBeforeGarbageCollection;
        $this->shortenArraysForExportThreshold              = $shortenArraysForExportThreshold;
        $this->diffContext                                  = $diffContext;
        $this->triggeringTestsLimit                         = $triggeringTestsLimit;
        $this->warnWhenPhpIsNotConfiguredForDevelopment     = $warnWhenPhpIsNotConfiguredForDevelopment;
        $this->cacheTestIndex                               = $cacheTestIndex;
        $this->recordTestImpactData                         = $recordTestImpactData;
        $this->deriveTestImpactDataFromCoverageTargets      = $deriveTestImpactDataFromCoverageTargets;
        $this->numberOfTestClassesBeforeWorkerRecycling     = $numberOfTestClassesBeforeWorkerRecycling;
        $this->reseedRandomNumberGenerators                 = $reseedRandomNumberGenerators;
    }

    /**
     * @phpstan-assert-if-true !null $this->cacheDirectory
     */
    public function hasCacheDirectory(): bool
    {
        return $this->cacheDirectory !== null;
    }

    /**
     * @throws Exception
     *
     * @return non-empty-string
     */
    public function cacheDirectory(): string
    {
        if (!$this->hasCacheDirectory()) {
            throw new Exception('Cache directory is not configured');
        }

        return $this->cacheDirectory;
    }

    public function recordTestRunHistory(): bool
    {
        return $this->recordTestRunHistory;
    }

    public function cacheTestIndex(): bool
    {
        return $this->cacheTestIndex;
    }

    public function recordTestImpactData(): bool
    {
        return $this->recordTestImpactData;
    }

    public function deriveTestImpactDataFromCoverageTargets(): bool
    {
        return $this->deriveTestImpactDataFromCoverageTargets;
    }

    /**
     * @return non-negative-int
     */
    public function numberOfTestClassesBeforeWorkerRecycling(): int
    {
        return $this->numberOfTestClassesBeforeWorkerRecycling;
    }

    public function columns(): int|string
    {
        return $this->columns;
    }

    /**
     * @return non-empty-string
     */
    public function colors(): string
    {
        return $this->colors;
    }

    public function stderr(): bool
    {
        return $this->stderr;
    }

    public function displayDetailsOnAllIssues(): bool
    {
        return $this->displayDetailsOnAllIssues;
    }

    public function displayDetailsOnIncompleteTests(): bool
    {
        return $this->displayDetailsOnIncompleteTests;
    }

    public function displayDetailsOnSkippedTests(): bool
    {
        return $this->displayDetailsOnSkippedTests;
    }

    public function displayDetailsOnTestsThatTriggerDeprecations(): bool
    {
        return $this->displayDetailsOnTestsThatTriggerDeprecations;
    }

    public function displayDetailsOnPhpunitDeprecations(): bool
    {
        return $this->displayDetailsOnPhpunitDeprecations;
    }

    public function displayDetailsOnPhpunitNotices(): bool
    {
        return $this->displayDetailsOnPhpunitNotices;
    }

    public function displayDetailsOnTestsThatTriggerErrors(): bool
    {
        return $this->displayDetailsOnTestsThatTriggerErrors;
    }

    public function displayDetailsOnTestsThatTriggerNotices(): bool
    {
        return $this->displayDetailsOnTestsThatTriggerNotices;
    }

    public function displayDetailsOnTestsThatTriggerWarnings(): bool
    {
        return $this->displayDetailsOnTestsThatTriggerWarnings;
    }

    public function displayPropertyStatistics(): bool
    {
        return $this->displayPropertyStatistics;
    }

    public function reverseDefectList(): bool
    {
        return $this->reverseDefectList;
    }

    public function requireCoverageMetadata(): bool
    {
        return $this->requireCoverageMetadata;
    }

    public function requireCoverageMetadataOnSmallTests(): bool
    {
        return $this->requireCoverageMetadataOnSmallTests;
    }

    public function requireCoverageMetadataOnMediumTests(): bool
    {
        return $this->requireCoverageMetadataOnMediumTests;
    }

    public function requireCoverageMetadataOnLargeTests(): bool
    {
        return $this->requireCoverageMetadataOnLargeTests;
    }

    public function requireSealedMockObjects(): bool
    {
        return $this->requireSealedMockObjects;
    }

    /**
     * @phpstan-assert-if-true !null $this->bootstrap
     */
    public function hasBootstrap(): bool
    {
        return $this->bootstrap !== null;
    }

    /**
     * @throws Exception
     *
     * @return non-empty-string
     */
    public function bootstrap(): string
    {
        if (!$this->hasBootstrap()) {
            throw new Exception('Bootstrap script is not configured');
        }

        return $this->bootstrap;
    }

    /**
     * @return array<non-empty-string, non-empty-string>
     */
    public function bootstrapForTestSuite(): array
    {
        return $this->bootstrapForTestSuite;
    }

    public function processIsolation(): bool
    {
        return $this->processIsolation;
    }

    public function failOnAllIssues(): bool
    {
        return $this->failOnAllIssues;
    }

    public function failOnDeprecation(): bool
    {
        return $this->failOnDeprecation;
    }

    public function hasFailOnDeprecation(): bool
    {
        return $this->hasFailOnDeprecation;
    }

    public function failOnSelfDeprecation(): bool
    {
        return $this->failOnSelfDeprecation;
    }

    public function hasFailOnSelfDeprecation(): bool
    {
        return $this->hasFailOnSelfDeprecation;
    }

    public function failOnDirectDeprecation(): bool
    {
        return $this->failOnDirectDeprecation;
    }

    public function hasFailOnDirectDeprecation(): bool
    {
        return $this->hasFailOnDirectDeprecation;
    }

    public function failOnIndirectDeprecation(): bool
    {
        return $this->failOnIndirectDeprecation;
    }

    public function hasFailOnIndirectDeprecation(): bool
    {
        return $this->hasFailOnIndirectDeprecation;
    }

    public function failOnPhpunitDeprecation(): bool
    {
        return $this->failOnPhpunitDeprecation;
    }

    public function hasFailOnPhpunitDeprecation(): bool
    {
        return $this->hasFailOnPhpunitDeprecation;
    }

    public function failOnPhpunitNotice(): bool
    {
        return $this->failOnPhpunitNotice;
    }

    public function hasFailOnPhpunitNotice(): bool
    {
        return $this->hasFailOnPhpunitNotice;
    }

    public function failOnPhpunitWarning(): bool
    {
        return $this->failOnPhpunitWarning;
    }

    public function hasFailOnPhpunitWarning(): bool
    {
        return $this->hasFailOnPhpunitWarning;
    }

    public function failOnEmptyTestSuite(): bool
    {
        return $this->failOnEmptyTestSuite;
    }

    public function hasFailOnEmptyTestSuite(): bool
    {
        return $this->hasFailOnEmptyTestSuite;
    }

    public function failOnIncomplete(): bool
    {
        return $this->failOnIncomplete;
    }

    public function hasFailOnIncomplete(): bool
    {
        return $this->hasFailOnIncomplete;
    }

    public function failOnNotice(): bool
    {
        return $this->failOnNotice;
    }

    public function hasFailOnNotice(): bool
    {
        return $this->hasFailOnNotice;
    }

    public function failOnRisky(): bool
    {
        return $this->failOnRisky;
    }

    public function hasFailOnRisky(): bool
    {
        return $this->hasFailOnRisky;
    }

    public function failOnSkipped(): bool
    {
        return $this->failOnSkipped;
    }

    public function hasFailOnSkipped(): bool
    {
        return $this->hasFailOnSkipped;
    }

    public function failOnWarning(): bool
    {
        return $this->failOnWarning;
    }

    public function hasFailOnWarning(): bool
    {
        return $this->hasFailOnWarning;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnDefect(): int
    {
        return $this->stopOnDefect;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnDeprecation(): int
    {
        return $this->stopOnDeprecation;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnError(): int
    {
        return $this->stopOnError;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnFailure(): int
    {
        return $this->stopOnFailure;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnIncomplete(): int
    {
        return $this->stopOnIncomplete;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnNotice(): int
    {
        return $this->stopOnNotice;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnRisky(): int
    {
        return $this->stopOnRisky;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnSkipped(): int
    {
        return $this->stopOnSkipped;
    }

    /**
     * @return non-negative-int
     */
    public function stopOnWarning(): int
    {
        return $this->stopOnWarning;
    }

    public function beStrictAboutChangesToGlobalState(): bool
    {
        return $this->beStrictAboutChangesToGlobalState;
    }

    public function beStrictAboutOutputDuringTests(): bool
    {
        return $this->beStrictAboutOutputDuringTests;
    }

    public function beStrictAboutTestsThatDoNotTestAnything(): bool
    {
        return $this->beStrictAboutTestsThatDoNotTestAnything;
    }

    public function beStrictAboutCoverageMetadata(): bool
    {
        return $this->beStrictAboutCoverageMetadata;
    }

    public function requireCoverageContribution(): bool
    {
        return $this->requireCoverageContribution;
    }

    public function enforceTimeLimit(): bool
    {
        return $this->enforceTimeLimit;
    }

    /**
     * @return non-negative-int
     */
    public function defaultTimeLimit(): int
    {
        return $this->defaultTimeLimit;
    }

    /**
     * @return positive-int
     */
    public function timeoutForSmallTests(): int
    {
        return $this->timeoutForSmallTests;
    }

    /**
     * @return positive-int
     */
    public function timeoutForMediumTests(): int
    {
        return $this->timeoutForMediumTests;
    }

    /**
     * @return positive-int
     */
    public function timeoutForLargeTests(): int
    {
        return $this->timeoutForLargeTests;
    }

    /**
     * @phpstan-assert-if-true !null $this->defaultTestSuite
     */
    public function hasDefaultTestSuite(): bool
    {
        return $this->defaultTestSuite !== null;
    }

    /**
     * @throws Exception
     *
     * @return non-empty-string
     */
    public function defaultTestSuite(): string
    {
        if (!$this->hasDefaultTestSuite()) {
            throw new Exception('Default test suite is not configured');
        }

        return $this->defaultTestSuite;
    }

    /**
     * @return list<Order>
     */
    public function executionOrder(): array
    {
        return $this->executionOrder;
    }

    public function resolveDependencies(): bool
    {
        return $this->resolveDependencies;
    }

    public function backupGlobals(): bool
    {
        return $this->backupGlobals;
    }

    public function backupStaticProperties(): bool
    {
        return $this->backupStaticProperties;
    }

    public function testdoxPrinter(): bool
    {
        return $this->testdoxPrinter;
    }

    public function testdoxPrinterSummary(): bool
    {
        return $this->testdoxPrinterSummary;
    }

    public function controlGarbageCollector(): bool
    {
        return $this->controlGarbageCollector;
    }

    /**
     * @return positive-int
     */
    public function numberOfTestsBeforeGarbageCollection(): int
    {
        return $this->numberOfTestsBeforeGarbageCollection;
    }

    /**
     * @return non-negative-int
     */
    public function shortenArraysForExportThreshold(): int
    {
        return $this->shortenArraysForExportThreshold;
    }

    /**
     * @return positive-int
     */
    public function diffContext(): int
    {
        return $this->diffContext;
    }

    /**
     * @return non-negative-int
     */
    public function triggeringTestsLimit(): int
    {
        return $this->triggeringTestsLimit;
    }

    public function warnWhenPhpIsNotConfiguredForDevelopment(): bool
    {
        return $this->warnWhenPhpIsNotConfiguredForDevelopment;
    }

    /**
     * @phpstan-assert-if-true !null $this->reseedRandomNumberGenerators
     */
    public function hasReseedRandomNumberGenerators(): bool
    {
        return $this->reseedRandomNumberGenerators !== null;
    }

    /**
     * @throws Exception
     */
    public function reseedRandomNumberGenerators(): bool
    {
        if (!$this->hasReseedRandomNumberGenerators()) {
            throw new Exception('Whether random number generators are reseeded is not configured');
        }

        return $this->reseedRandomNumberGenerators;
    }
}
