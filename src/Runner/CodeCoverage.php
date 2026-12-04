<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use const PHP_OS_FAMILY;
use function array_unique;
use function array_values;
use function assert;
use function class_exists;
use function get_included_files;
use function implode;
use function is_subclass_of;
use function sprintf;
use function sys_get_temp_dir;
use DateTimeImmutable;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Api\Fixtures;
use PHPUnit\Runner\TestImpactAnalysis\DefaultTestImpactData;
use PHPUnit\Runner\TestImpactAnalysis\ExecutedFiles;
use PHPUnit\Runner\TestImpactAnalysis\ExecutionOutsideOfTests;
use PHPUnit\Runner\TestImpactAnalysis\NullTestImpactData;
use PHPUnit\Runner\TestImpactAnalysis\TestImpactData;
use PHPUnit\Runner\TestIndex\TestFiles;
use PHPUnit\TextUI\Configuration\CodeCoverageFilterRegistry;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\Util\Filesystem;
use ReflectionClass;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Exception as CodeCoverageException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\FilterProcessor;
use SebastianBergmann\CodeCoverage\Report\Facade as ReportFacade;
use SebastianBergmann\CodeCoverage\Report\Html\Colors;
use SebastianBergmann\CodeCoverage\Report\Html\CustomCssFile;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use SebastianBergmann\CodeCoverage\Report\Thresholds;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ExecutableLinesClassifier;
use SebastianBergmann\CodeCoverage\StaticAnalysis\Registry as StaticAnalysisRegistry;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\Target\ValidationFailure;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\CodeCoverage\Test\TestStatus;
use SebastianBergmann\CodeCoverage\UnintentionallyCoveredCodeException;
use SebastianBergmann\CodeCoverage\Version as CodeCoverageVersion;
use SebastianBergmann\Comparator\Comparator;
use SebastianBergmann\Environment\Runtime;
use SebastianBergmann\Timer\NoActiveTimerException;
use SebastianBergmann\Timer\Timer;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @codeCoverageIgnore
 */
final class CodeCoverage
{
    private static ?self $instance                                      = null;
    private ?\SebastianBergmann\CodeCoverage\CodeCoverage $codeCoverage = null;

    /**
     * @phpstan-ignore property.internalClass
     */
    private ?Driver $driver                     = null;
    private bool $collecting                    = false;
    private ?TestCase $test                     = null;
    private ?Timer $timer                       = null;
    private bool $requireCoverageContribution   = false;
    private bool $lastTestContributedToCoverage = false;

    /**
     * The code coverage data of the examples of a property that passed
     * without performing assertions, by the ID of the property: whether it is
     * appended depends on whether the property as a whole performed
     * assertions, which is only known once all of its examples were checked.
     * Only what is needed to append the data is kept of an example, not the
     * example itself, which would keep its arguments, test doubles, and
     * fixture alive until the property is decided.
     *
     * @var array<string, list<array{test: Test, size: TestSize, data: RawCodeCoverageData, time: float, covers: null|false|TargetCollection, uses: ?TargetCollection}>>
     *
     * @phpstan-ignore property.internalClass
     */
    private array $heldBack              = [];
    private bool $collectsBranchCoverage = false;
    private bool $collectsPathCoverage   = false;

    /**
     * @var ?non-empty-string
     */
    private ?string $reasonForFailedInitialization = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $directoryThatCannotBeUsedToCacheStaticAnalysis = null;
    private readonly Emitter $emitter;
    private bool $recordTestImpactData                        = false;
    private bool $collectForTestImpactDataOnly                = false;
    private ?TestImpactData $testImpactData                   = null;
    private ?ExecutionOutsideOfTests $executionOutsideOfTests = null;
    private bool $testRunConsistsOfASingleTest                = false;

    /**
     * @var ?non-empty-string
     */
    private ?string $propertyWhoseExamplesAreRecorded = null;

    /**
     * @var list<non-empty-string>
     */
    private array $filesOfExamplesRecordedBefore = [];

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(EventFacade::emitter());
        }

        return self::$instance;
    }

    /**
     * @return non-empty-string
     */
    public static function unintentionallyCoveredCodeMessage(UnintentionallyCoveredCodeException $e): string
    {
        return "This test executed code that is not listed as code to be covered or used:\n" .
               $e->getMessage();
    }

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    public function init(Configuration $configuration, CodeCoverageFilterRegistry $codeCoverageFilterRegistry, bool $extensionRequiresCodeCoverageCollection): CodeCoverageInitializationStatus
    {
        /*
         * Recording which source files each test executed needs the code
         * coverage driver, and nothing else: it is a reason of its own for
         * collecting code coverage, and does not require a code coverage
         * report to be generated. It does need somewhere to keep what it
         * records, though, which is why it is only switched on here when there
         * is a cache directory; the test runner warns about the missing cache
         * directory before this is reached.
         *
         * Working out what each test depends on from the code coverage targets
         * it declares needs no driver at all, and must therefore not be a
         * reason for collecting code coverage.
         */
        $this->recordTestImpactData = $configuration->recordTestImpactData() &&
                                      $configuration->hasCacheDirectory() &&
                                      !$configuration->deriveTestImpactDataFromCoverageTargets();

        /*
         * The source filter was initialized before the bootstrap script was
         * loaded when what is executed outside of the tests is recorded, and
         * the code coverage driver that records it uses that filter.
         */
        if ($this->executionOutsideOfTests === null) {
            $codeCoverageFilterRegistry->init(
                $configuration,
                $extensionRequiresCodeCoverageCollection || $this->recordTestImpactData,
            );
        }

        if (!$configuration->hasCoverageReport() && !$extensionRequiresCodeCoverageCollection && !$this->recordTestImpactData) {
            return CodeCoverageInitializationStatus::NOT_REQUESTED;
        }

        $coverageDriver = null;

        if ($configuration->hasCoverageDriver()) {
            $coverageDriver = $configuration->coverageDriver();
        }

        /*
         * Recording which source files each test executed is a reason of its
         * own for collecting code coverage, but it is not a reason for not
         * running the tests: a run that cannot record what the tests executed
         * still has to run them, and is warned that it will not get what it
         * asked for instead of being told about code coverage it never asked
         * for. A run that was asked for a code coverage report, on the other
         * hand, cannot deliver it and fails.
         */
        $onlyRequestedForTestImpactData = $this->recordTestImpactData &&
                                          !$configuration->hasCoverageReport() &&
                                          !$extensionRequiresCodeCoverageCollection;

        $this->activate(
            $codeCoverageFilterRegistry->get(),
            $configuration->branchCoverage(),
            $configuration->pathCoverage(),
            $coverageDriver,
            $onlyRequestedForTestImpactData,
        );

        if (!$this->isActive()) {
            $this->recordTestImpactData = false;

            if ($onlyRequestedForTestImpactData) {
                return CodeCoverageInitializationStatus::NOT_REQUESTED;
            }

            return CodeCoverageInitializationStatus::FAILED;
        }

        $coverageCacheDirectory = $this->coverageCacheDirectory($configuration);

        $this->directoryThatCannotBeUsedToCacheStaticAnalysis = null;

        if ($coverageCacheDirectory !== null && !$this->canBeUsedToCacheStaticAnalysis($coverageCacheDirectory)) {
            $this->directoryThatCannotBeUsedToCacheStaticAnalysis = $coverageCacheDirectory;

            $coverageCacheDirectory = null;
        }

        if ($coverageCacheDirectory !== null) {
            $this->codeCoverage()->cacheStaticAnalysis($coverageCacheDirectory);
        }

        $this->codeCoverage()->excludeSubclassesOfThisClassFromUnintentionallyCoveredCodeCheck(Comparator::class);

        if ($configuration->strictCoverage()) {
            $this->codeCoverage()->enableCheckForUnintentionallyCoveredCode();
        }

        if ($configuration->ignoreDeprecatedCodeUnitsFromCodeCoverage()) {
            $this->codeCoverage()->ignoreDeprecatedCode();
        } else {
            $this->codeCoverage()->doNotIgnoreDeprecatedCode();
        }

        if ($configuration->disableCodeCoverageIgnore()) {
            $this->codeCoverage()->disableAnnotationsForIgnoringCode();
        } else {
            $this->codeCoverage()->enableAnnotationsForIgnoringCode();
        }

        if ($configuration->includeUncoveredFiles()) {
            $this->codeCoverage()->includeUncoveredFiles();
        } else {
            $this->codeCoverage()->excludeUncoveredFiles();
        }

        $this->requireCoverageContribution = $configuration->requireCoverageContribution();

        $this->warnIfFilterIsNotConfigured($codeCoverageFilterRegistry, $configuration, $onlyRequestedForTestImpactData);

        if ($this->isActive() && $coverageCacheDirectory !== null && $configuration->includeUncoveredFiles()) {
            $this->emitter->testRunnerStartedStaticAnalysisForCodeCoverage();

            /** @phpstan-ignore method.internal */
            $statistics = $this->codeCoverage()->warmCache();

            $this->emitter->testRunnerFinishedStaticAnalysisForCodeCoverage(
                $statistics['cacheHits'],
                $statistics['cacheMisses'],
            );
        }

        return CodeCoverageInitializationStatus::SUCCEEDED;
    }

    /**
     * What is executed outside of the tests is recorded from as early as
     * possible: before the bootstrap script is loaded, when the code coverage
     * driver is available then. A code coverage driver that is configured
     * by the name of its class may only be available once the bootstrap
     * script has registered an autoloader, which is why this is tried again
     * after the bootstrap script was loaded.
     *
     * This only ever happens for a test run that records test impact data,
     * and nothing is said about a code coverage driver that is not available
     * or about a source filter that matches no files: init() does that, as it
     * does for a test run that records test impact data without this.
     */
    public function startRecordingWhatIsExecutedOutsideOfTests(Configuration $configuration, CodeCoverageFilterRegistry $codeCoverageFilterRegistry): void
    {
        if ($this->executionOutsideOfTests !== null) {
            return;
        }

        if (!$configuration->recordTestImpactData() ||
            !$configuration->hasCacheDirectory() ||
            $configuration->deriveTestImpactDataFromCoverageTargets()) {
            return;
        }

        if (!$codeCoverageFilterRegistry->configured()) {
            $codeCoverageFilterRegistry->init($configuration, true);
        }

        $filter = $codeCoverageFilterRegistry->get();

        if ($filter->isEmpty()) {
            return;
        }

        $driverClass = null;

        if ($configuration->hasCoverageDriver()) {
            $driverClass = $configuration->coverageDriver();
        }

        try {
            $this->driver = $this->createDriver($filter, $configuration->branchCoverage(), $configuration->pathCoverage(), $driverClass);
        } catch (CodeCoverageDriverException|CodeCoverageException) {
            return;
        }

        $coverageCacheDirectory = $this->coverageCacheDirectory($configuration);

        // the test runner says so, once code coverage is initialized, when
        // the result of the static analysis cannot be cached
        if ($coverageCacheDirectory !== null && !$this->canBeUsedToCacheStaticAnalysis($coverageCacheDirectory)) {
            $coverageCacheDirectory = null;
        }

        /**
         * The static analysis that decides which lines are executable is the
         * one the code coverage report uses, so that what is executed outside
         * of the tests is filtered the way what a test executes is.
         *
         * @phpstan-ignore staticMethod.internalClass
         */
        $analyser = StaticAnalysisRegistry::analyser(
            $coverageCacheDirectory,
            !$configuration->disableCodeCoverageIgnore(),
            $configuration->ignoreDeprecatedCodeUnitsFromCodeCoverage(),
        );

        $this->executionOutsideOfTests = new ExecutionOutsideOfTests(
            $this->driver,
            $filter,
            $analyser,
            !$configuration->disableCodeCoverageIgnore(),
        );

        $this->executionOutsideOfTests->start();
    }

    /**
     * What was executed outside of the tests is added to what the tests
     * executed before what was recorded is persisted, and only when test
     * impact data is recorded: a test run that ends up not recording it, for
     * instance because the source filter matches no files, stops collecting
     * and discards what it collected.
     */
    public function stopRecordingWhatIsExecutedOutsideOfTests(): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->stop();

        if ($this->isRecordingTestImpactData()) {
            $this->executionOutsideOfTests->addTo($this->testImpactData());
        }
    }

    /**
     * What is executed while recording is paused is not recorded for any
     * test, see TestRunner::runExampleOfProperty().
     */
    public function pauseRecordingWhatIsExecutedOutsideOfTests(): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->pause();
    }

    public function resumeRecordingWhatIsExecutedOutsideOfTests(): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->resume();
    }

    /**
     * @param non-empty-string $className
     */
    public function enterTestClass(string $className): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->enterTestClass($className);
    }

    public function leaveTestClass(): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->leaveTestClass();
    }

    /**
     * @param non-empty-string $className
     * @param non-empty-string $methodName the test method the data is provided for
     */
    public function enterDataProvider(string $className, string $methodName): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->enterDataProvider($className, $methodName);
    }

    public function leaveDataProvider(): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->leaveDataProvider();
    }

    /**
     * A test run that consists of a single test gives that test a process of
     * its own, and what that process loaded is then what the test depends on,
     * see recordTestImpactDataFor().
     */
    public function setTestRunConsistsOfASingleTest(bool $testRunConsistsOfASingleTest): void
    {
        $this->testRunConsistsOfASingleTest = $testRunConsistsOfASingleTest;
    }

    public function testRunConsistsOfASingleTest(): bool
    {
        return $this->testRunConsistsOfASingleTest;
    }

    /**
     * What a test that was run in a process of its own executed is recorded
     * in that process, and is recorded here for the test that was run.
     *
     * @param non-empty-string       $recordedTest
     * @param list<non-empty-string> $files
     */
    public function recordTestImpactDataOf(TestCase $test, string $recordedTest, array $files): void
    {
        $this->testImpactData()->record($recordedTest, $files);

        $this->testWasRecorded($test, $recordedTest);
    }

    /**
     * What a test that was run in a worker process of a parallel test run
     * executed is recorded in that process, together with what was executed
     * there for its test class and for its data provider, and is recorded
     * here for the test that was run. What the main process executed for its
     * data provider, when it built the test suite, is added to it as it is
     * added to what a test executed that was run in the main process.
     *
     * @param non-empty-string       $className
     * @param non-empty-string       $methodName
     * @param non-empty-string       $recordedTest
     * @param list<non-empty-string> $files
     */
    public function recordTestImpactDataOfTestRunInWorker(string $className, string $methodName, string $recordedTest, array $files): void
    {
        $this->testImpactData()->record($recordedTest, $files);

        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->testWasRecorded($recordedTest, $className, $methodName);
    }

    /**
     * What a worker process of a parallel test run executed outside of the
     * tests it ran is recorded in that process, and is recorded here as
     * executed outside of the tests.
     *
     * @param list<non-empty-string> $files
     */
    public function recordExecutedOutsideOfTestsInWorker(array $files): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->recordExecutedOutsideOfTestsInWorker($files);
    }

    /**
     * What was recorded since this was last asked for: what the main process
     * records when a worker process of a parallel test run ships it with the
     * result of the tests of a test class it ran.
     *
     * @return array{tests: array<non-empty-string, array{className: non-empty-string, methodName: non-empty-string, files: list<non-empty-string>}>, executedOutsideOfTests: list<non-empty-string>}
     */
    public function collectedTestImpactData(): array
    {
        if ($this->executionOutsideOfTests === null || !$this->isRecordingTestImpactData()) {
            return [
                'tests'                  => [],
                'executedOutsideOfTests' => [],
            ];
        }

        $collected = $this->executionOutsideOfTests->handOver($this->testImpactData());

        $this->testImpactData = new DefaultTestImpactData;

        return $collected;
    }

    /**
     * How the executable lines of a file are determined when code coverage is
     * collected with this configuration: this depends on the driver that is
     * used to collect it.
     *
     * Code coverage cannot be collected when that driver is not available.
     * The cache for static analysis can then still be warmed for a test run
     * for which the driver is available: the lines that the drivers which are
     * selected automatically report depend on how PHP compiled the code.
     *
     * @phpstan-ignore return.internalEnum
     */
    public function executableLinesClassifier(Configuration $configuration, Filter $filter): ExecutableLinesClassifier
    {
        $driverClass = null;

        if ($configuration->hasCoverageDriver()) {
            $driverClass = $configuration->coverageDriver();
        }

        try {
            $driver = $this->createDriver(
                $filter,
                $configuration->branchCoverage(),
                $configuration->pathCoverage(),
                $driverClass,
            );

            /** @phpstan-ignore method.internalClass */
            $linesDependOnCompilation = $driver->linesDependOnCompilation();
        } catch (Throwable) {
            $linesDependOnCompilation = true;
        }

        /** @phpstan-ignore staticMethod.internalEnum */
        return ExecutableLinesClassifier::select($linesDependOnCompilation);
    }

    /**
     * @phpstan-assert-if-true !null $this->codeCoverage
     */
    public function isActive(): bool
    {
        return $this->codeCoverage !== null;
    }

    /**
     * @return ?non-empty-string why code coverage cannot be collected although it was requested, null when it can be collected or was not requested
     */
    public function reasonForFailedInitialization(): ?string
    {
        return $this->reasonForFailedInitialization;
    }

    public function codeCoverage(): \SebastianBergmann\CodeCoverage\CodeCoverage
    {
        assert($this->codeCoverage !== null);

        return $this->codeCoverage;
    }

    /**
     * A code coverage object that holds only the code coverage data that has
     * been collected and the tests it was collected for: what the main
     * process merges into the code coverage that it collects when a parallel
     * worker process ships the code coverage of a unit it ran.
     *
     * The code coverage object of this process itself is not shipped: apart
     * from the collected data, it holds what every process has, such as the
     * filter or the map of the code coverage targets that is built once the
     * first test that declares targets has run, and which can be much larger
     * than the data that was collected.
     */
    public function collectedCodeCoverage(): \SebastianBergmann\CodeCoverage\CodeCoverage
    {
        assert($this->driver !== null);

        $collected = new \SebastianBergmann\CodeCoverage\CodeCoverage($this->driver, new Filter);

        $collected->setData($this->codeCoverage()->getData(true));
        $collected->setTests($this->codeCoverage()->getTests());

        return $collected;
    }

    /**
     * @return non-empty-string
     */
    public function driverNameAndVersion(): string
    {
        assert($this->driver !== null);

        /** @phpstan-ignore method.internalClass */
        $nameAndVersion = $this->driver->nameAndVersion();

        if ($nameAndVersion === '') {
            return 'unknown';
        }

        return $nameAndVersion;
    }

    /**
     * A test that opted out of code coverage is only collected so that the
     * source files it executed can be recorded. Nothing it executed may reach
     * the code coverage report, which is why the driver is used directly for
     * such a test and the code coverage object never sees its data.
     */
    public function start(TestCase $test, bool $forTestImpactDataOnly = false): void
    {
        if ($this->collecting) {
            return;
        }

        if ($this->executionOutsideOfTests !== null) {
            $this->executionOutsideOfTests->pause();
        }

        $this->collectForTestImpactDataOnly = $forTestImpactDataOnly;

        $this->test = $test;

        assert($this->codeCoverage !== null);

        if ($this->collectForTestImpactDataOnly) {
            assert($this->driver !== null);

            /** @phpstan-ignore method.internalClass */
            $this->driver->start();
        } else {
            $this->codeCoverage->start(
                $test->valueObjectForEvents()->id(),
                $this->sizeOf($test),
            );
        }

        $this->collecting = true;

        $this->timer()->start();
    }

    /**
     * What is executed outside of the tests is recorded again once the test
     * is no longer collected for, whatever happened while it was.
     */
    public function stop(bool $append, null|false|TargetCollection $covers = null, ?TargetCollection $uses = null): void
    {
        if (!$this->collecting) {
            return;
        }

        try {
            $this->stopCollecting($append, $covers, $uses);
        } finally {
            if ($this->executionOutsideOfTests !== null) {
                $this->executionOutsideOfTests->resume();
            }
        }
    }

    /**
     * Stops collecting code coverage data for the current test, an example of
     * a property that passed without performing assertions, and holds the
     * data back instead of appending it, see appendHeldBack().
     *
     * What the example executed is recorded all the same: the property
     * depends on it, whether the data ends up in the code coverage report or
     * not.
     */
    public function stopAndHoldBack(null|false|TargetCollection $covers, ?TargetCollection $uses): void
    {
        if (!$this->collecting) {
            return;
        }

        assert($this->codeCoverage !== null);
        assert($this->test !== null);

        $time             = $this->timer()->stop()->asSeconds();
        $this->collecting = false;

        $test = $this->test->valueObjectForEvents();

        $this->heldBack[$test->id()][] = [
            'test'   => $test,
            'size'   => $this->sizeOf($this->test),
            'data'   => $this->codeCoverage->stop(false),
            'time'   => $time,
            'covers' => $covers,
            'uses'   => $uses,
        ];

        if ($this->recordTestImpactData) {
            $this->recordTestImpactDataFor(
                $this->test,
                $this->codeCoverage->dataNotFilteredUsingTargets(),
            );
        }

        $this->test = null;

        if ($this->executionOutsideOfTests !== null) {
            $this->executionOutsideOfTests->resume();
        }
    }

    /**
     * Appends the code coverage data that was held back for the examples of a
     * property, and returns whether it contributed to code coverage, or null
     * when that is not checked because contribution to code coverage is not
     * required or no data was appended.
     *
     * The status and time that are recorded for the property are not changed
     * by this, they are those of the examples that were appended before.
     *
     * @param non-empty-string $id
     */
    public function appendHeldBack(string $id): ?bool
    {
        assert($this->codeCoverage !== null);

        $heldBack    = [];
        $contributed = null;

        if (isset($this->heldBack[$id])) {
            $heldBack = $this->heldBack[$id];
        }

        unset($this->heldBack[$id]);

        foreach ($heldBack as $example) {
            $test = $example['test'];

            if (!$this->targetsAreValid($test, $example['covers'], $example['uses'])) {
                continue;
            }

            $status = TestStatus::Success;
            $time   = $example['time'];
            $tests  = $this->codeCoverage->getTests();

            // the status and the time that the examples that were appended
            // before recorded for the property are kept
            if (isset($tests[$id])) {
                $status = TestStatus::from($tests[$id]['status']);
                $time   = $tests[$id]['time'];
            }

            try {
                $this->codeCoverage->append($example['data'], $id, true, $status, $example['covers'], $example['uses'], $time, $example['size']);
            } catch (UnintentionallyCoveredCodeException $e) {
                $this->emitter->testConsideredRisky(
                    $test,
                    self::unintentionallyCoveredCodeMessage($e),
                );

                continue;
            } catch (CodeCoverageException) {
                continue;
            }

            if ($this->requireCoverageContribution && $contributed !== true) {
                $contributed = $this->contributes($example['data']);
            }
        }

        return $contributed;
    }

    /**
     * Discards the code coverage data that was held back for the examples of a
     * property, like the data of a test that is considered risky because it
     * did not perform any assertions.
     */
    public function discardHeldBack(string $id): void
    {
        unset($this->heldBack[$id]);
    }

    /**
     * Recording depends on the code coverage driver, so it stops when the
     * driver does: the source filter that matches no files, for instance,
     * deactivates code coverage after it was activated.
     */
    public function isRecordingTestImpactData(): bool
    {
        return $this->recordTestImpactData && $this->isActive();
    }

    public function testImpactData(): TestImpactData
    {
        if ($this->testImpactData === null) {
            $this->testImpactData = new NullTestImpactData;
        }

        return $this->testImpactData;
    }

    public function lastTestContributedToCoverage(): bool
    {
        return $this->lastTestContributedToCoverage;
    }

    public function deactivate(): void
    {
        $this->driver                 = null;
        $this->codeCoverage           = null;
        $this->test                   = null;
        $this->collectsBranchCoverage = false;
        $this->collectsPathCoverage   = false;
    }

    public function collectsBranchCoverage(): bool
    {
        return $this->collectsBranchCoverage;
    }

    public function collectsPathCoverage(): bool
    {
        return $this->collectsPathCoverage;
    }

    public function generateReports(Printer $printer, Configuration $configuration): void
    {
        if (!$this->isActive()) {
            return;
        }

        if ($configuration->hasCoveragePhp()) {
            $this->codeCoverageGenerationStart($printer, 'PHP');

            $serializer = new Serializer;

            $serializer->serialize($configuration->coveragePhp(), $this->codeCoverage(), $configuration->includeGitInformation());

            $this->codeCoverageGenerationSucceeded($printer);

            unset($serializer);
        }

        $facade = ReportFacade::fromObject($this->codeCoverage());

        if ($configuration->hasCoverageClover()) {
            $this->codeCoverageGenerationStart($printer, 'Clover XML');

            try {
                $facade->renderClover($configuration->coverageClover(), 'Clover Coverage');

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageJsonl()) {
            $this->codeCoverageGenerationStart($printer, 'JSONL');

            try {
                $facade->renderJsonl($configuration->coverageJsonl(), $configuration->coverageJsonlGapsOnly());

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageOpenClover()) {
            $this->codeCoverageGenerationStart($printer, 'OpenClover XML');

            try {
                $facade->renderOpenClover($configuration->coverageOpenClover(), 'OpenClover Coverage');

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageCobertura()) {
            $this->codeCoverageGenerationStart($printer, 'Cobertura XML');

            try {
                $facade->renderCobertura($configuration->coverageCobertura());

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageCrap4j()) {
            $this->codeCoverageGenerationStart($printer, 'Crap4J XML');

            try {
                $facade->renderCrap4j($configuration->coverageCrap4j(), $configuration->coverageCrap4jThreshold());

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageHtml()) {
            $this->codeCoverageGenerationStart($printer, 'HTML');

            try {
                $customCssFile = CustomCssFile::default();

                if ($configuration->hasCoverageHtmlCustomCssFile()) {
                    $customCssFile = CustomCssFile::from($configuration->coverageHtmlCustomCssFile());
                }

                if ($configuration->coverageHtmlClassView() && $configuration->coverageHtmlFileView()) {
                    $views = Views::FileViewAndClassView;
                } elseif ($configuration->coverageHtmlClassView()) {
                    $views = Views::OnlyClassView;
                } else {
                    $views = Views::OnlyFileView;
                }

                $facade->renderHtml(
                    $configuration->coverageHtml(),
                    sprintf(
                        ' and <a href="https://phpunit.de/">PHPUnit %s</a>',
                        Version::id(),
                    ),
                    Colors::from(
                        $configuration->coverageHtmlColorSuccessLow(),
                        $configuration->coverageHtmlColorSuccessLowDark(),
                        $configuration->coverageHtmlColorSuccessMedium(),
                        $configuration->coverageHtmlColorSuccessMediumDark(),
                        $configuration->coverageHtmlColorSuccessHigh(),
                        $configuration->coverageHtmlColorSuccessHighDark(),
                        $configuration->coverageHtmlColorSuccessBar(),
                        $configuration->coverageHtmlColorSuccessBarDark(),
                        $configuration->coverageHtmlColorWarning(),
                        $configuration->coverageHtmlColorWarningDark(),
                        $configuration->coverageHtmlColorWarningBar(),
                        $configuration->coverageHtmlColorWarningBarDark(),
                        $configuration->coverageHtmlColorDanger(),
                        $configuration->coverageHtmlColorDangerDark(),
                        $configuration->coverageHtmlColorDangerBar(),
                        $configuration->coverageHtmlColorDangerBarDark(),
                        $configuration->coverageHtmlColorBreadcrumbs(),
                        $configuration->coverageHtmlColorBreadcrumbsDark(),
                    ),
                    Thresholds::from(
                        $configuration->coverageHtmlLowUpperBound(),
                        $configuration->coverageHtmlHighLowerBound(),
                    ),
                    $customCssFile,
                    $views,
                );

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }

        if ($configuration->hasCoverageText()) {
            if ($configuration->coverageText() === 'php://stdout') {
                if (!$configuration->noOutput() && !$configuration->debug()) {
                    $printer->print(
                        $facade->renderText(
                            null,
                            Thresholds::default(),
                            $configuration->coverageTextShowUncoveredFiles(),
                            $configuration->coverageTextShowOnlySummary(),
                            $configuration->colors(),
                        ),
                    );
                }
            } else {
                $facade->renderText(
                    $configuration->coverageText(),
                    Thresholds::default(),
                    $configuration->coverageTextShowUncoveredFiles(),
                    $configuration->coverageTextShowOnlySummary(),
                    $configuration->colors(),
                );
            }
        }

        if ($configuration->hasCoverageXml()) {
            $this->codeCoverageGenerationStart($printer, 'PHPUnit XML');

            try {
                /** @phpstan-ignore method.internal */
                $driverInformation = $this->codeCoverage()->driverInformation();

                $facade->renderXml(
                    $configuration->coverageXml(),
                    $configuration->coverageXmlIncludeSource(),
                    new Runtime,
                    new DateTimeImmutable,
                    Version::id(),
                    CodeCoverageVersion::id(),
                    $driverInformation['name'],
                    $driverInformation['version'],
                );

                $this->codeCoverageGenerationSucceeded($printer);
            } catch (CodeCoverageException $e) {
                $this->codeCoverageGenerationFailed($printer, $e);
            }
        }
    }

    /**
     * This is not said by init(): a test that is run in a separate process
     * initializes code coverage in that process, with the same directory,
     * and would say again what the test runner's process has already said.
     */
    public function warnAboutStaticAnalysisThatIsNotCached(): void
    {
        if ($this->directoryThatCannotBeUsedToCacheStaticAnalysis === null) {
            return;
        }

        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'The result of the static analysis for code coverage is not cached: directory "%s" cannot be created or written to',
                $this->directoryThatCannotBeUsedToCacheStaticAnalysis,
            ),
        );
    }

    public function warnAboutFilesThatCouldNotBeParsed(): void
    {
        if (!$this->isActive()) {
            return;
        }

        foreach ($this->codeCoverage->parseErrors() as $file => $message) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Cannot parse %s (%s), code coverage for this file is based on raw data reported by the code coverage driver',
                    $file,
                    $message,
                ),
            );
        }
    }

    /**
     * Which files are first-party code is what test impact analysis records
     * what each test depends on in terms of, just as it is what code coverage
     * is processed for. A run that only needs the source filter for test
     * impact data is therefore told what it will not get, and not told about
     * code coverage it never asked for.
     */
    public function warnIfFilterIsNotConfigured(CodeCoverageFilterRegistry $codeCoverageFilterRegistry, Configuration $configuration, bool $forTestImpactDataOnly = false): void
    {
        if (!$codeCoverageFilterRegistry->get()->isEmpty()) {
            return;
        }

        $consequence = 'code coverage will not be processed';

        if ($forTestImpactDataOnly) {
            $consequence = 'test impact data will not be recorded';
        }

        if (!$codeCoverageFilterRegistry->configured()) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                'No filter is configured, ' . $consequence,
            );

            $this->deactivate();

            return;
        }

        $paths = [];

        foreach ($configuration->source()->includeDirectories() as $directory) {
            $paths[] = $directory->path();
        }

        foreach ($configuration->source()->includeFiles() as $file) {
            $paths[] = $file->path();
        }

        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'Configured source filter (include-path: %s) does not match any files, %s',
                implode(', ', $paths),
                $consequence,
            ),
        );

        $this->deactivate();
    }

    private function stopCollecting(bool $append, null|false|TargetCollection $covers, ?TargetCollection $uses): void
    {
        assert($this->codeCoverage !== null);
        assert($this->test !== null);

        $time             = $this->timer()->stop()->asSeconds();
        $this->collecting = false;

        if ($this->collectForTestImpactDataOnly) {
            $this->stopCollectingForTestImpactDataOnly();

            return;
        }

        if ($this->test->status()->isSuccess()) {
            $status = TestStatus::Success;
        } else {
            $status = TestStatus::Failure;
        }

        if (!$this->targetsAreValid($this->test->valueObjectForEvents(), $covers, $uses)) {
            $append = false;
        }

        $rawData = $this->codeCoverage->stop($append, $status, $covers, $uses, $time);

        if ($this->recordTestImpactData) {
            $this->recordTestImpactDataFor(
                $this->test,
                $this->codeCoverage->dataNotFilteredUsingTargets(),
            );
        }

        if ($this->requireCoverageContribution) {
            $this->lastTestContributedToCoverage = $this->contributes($rawData);
        }

        $this->test = null;
    }

    /**
     * The data of a test that opted out of code coverage must not reach the
     * code coverage report, and not appending it is not enough: the files a
     * test executed are added to the report as files no test covered before
     * the data of a test that covers nothing is discarded. The data is
     * therefore taken from the driver, and only the source filter that the
     * code coverage report is based on is applied to it.
     */
    private function stopCollectingForTestImpactDataOnly(): void
    {
        assert($this->codeCoverage !== null);
        assert($this->driver !== null);
        assert($this->test !== null);

        /** @phpstan-ignore method.internalClass */
        $data = $this->driver->stop();

        /** @phpstan-ignore new.internalClass, method.internalClass */
        (new FilterProcessor)->applyFilter($data, $this->codeCoverage->filter());

        if ($this->recordTestImpactData) {
            $this->recordTestImpactDataFor($this->test, $data);
        }

        $this->test = null;
    }

    /**
     * A test that was skipped, or that was marked incomplete, stopped before
     * it executed the code it would have executed. What was collected for it
     * is not what it depends on, and recording it would make the test look as
     * if it depended on less than it does.
     *
     * @phpstan-ignore parameter.internalClass
     */
    private function recordTestImpactDataFor(TestCase $test, RawCodeCoverageData $data): void
    {
        $status = $test->status();

        if ($status->isSkipped() || $status->isIncomplete()) {
            return;
        }

        foreach ($test->registeredFixturesThatCannotBeResolved() as $path) {
            $this->emitter->testTriggeredPhpunitWarning(
                $test->valueObjectForEvents(),
                sprintf(
                    'Fixture "%s" does not exist, it is ignored',
                    $path,
                ),
            );
        }

        $files = ExecutedFiles::in($data);

        /*
         * Reading a file is not executing code, so what a test declares that
         * it uses as a fixture cannot be observed and has to be added here.
         */
        foreach ((new Fixtures)->for($test::class, $test->name()) as $fixture) {
            $files[] = $fixture;
        }

        /*
         * The same goes for what a test registers as a fixture while it runs:
         * the code a web server loaded while it handled the requests the test
         * sent, for instance, was executed in another process.
         */
        foreach ($test->registeredFixtures() as $fixture) {
            $files[] = $fixture;
        }

        /*
         * PHP loads a file once per process, so the source files a process
         * that ran no other test loaded are source files the test depends on,
         * whether a line of them was executed or not: using a constant or an
         * inherited method of a class, reflecting on it, and creating a test
         * double for it executes no line of the file that declares it. In a
         * process that runs other tests as well, a file is loaded by the first
         * test that needs it, and that it was loaded says nothing about the
         * tests that come after it.
         */
        if ($test->isInIsolation() || $this->testRunConsistsOfASingleTest) {
            assert($this->codeCoverage !== null);

            $filter = $this->codeCoverage->filter();

            foreach (get_included_files() as $file) {
                if ($filter->isExcluded($file)) {
                    continue;
                }

                assert($file !== '');

                $files[] = $file;
            }
        }

        /*
         * A test that changed is a test that has to be run, and the files the
         * test itself is made of are what a change to it is seen in. They
         * cannot be observed: a test file is not code that is subject to code
         * coverage analysis.
         */
        $filesOfTest = TestFiles::of(new ReflectionClass($test));

        if ($filesOfTest === null) {
            return;
        }

        foreach ($filesOfTest as $file) {
            $files[] = $file;
        }

        $recordedTest = $test->valueObjectForEvents()->idWithoutRepetitionAndAttempt();
        $files        = array_values(array_unique($files));

        if ($test->propertyExample() !== null) {
            $files = $this->withFilesOfExamplesRecordedBefore($test, $files);
        }

        $this->testImpactData()->record($recordedTest, $files);

        $this->testWasRecorded($test, $recordedTest);
    }

    /**
     * The examples of a property are recorded as the property, and what a
     * property depends on is what all of its examples executed: an example
     * executes what its arguments lead it to, and the arguments of the next
     * example may lead it somewhere else. What was recorded for the examples
     * that were run before is therefore kept for as long as the examples are
     * those of the same property. A repetition and another attempt start
     * over, as they do for every other test.
     *
     * @param list<non-empty-string> $files
     *
     * @return list<non-empty-string>
     */
    private function withFilesOfExamplesRecordedBefore(TestCase $example, array $files): array
    {
        $property = $example->valueObjectForEvents()->id();

        if ($this->propertyWhoseExamplesAreRecorded !== $property) {
            $this->propertyWhoseExamplesAreRecorded = $property;
            $this->filesOfExamplesRecordedBefore    = [];
        }

        foreach ($files as $file) {
            $this->filesOfExamplesRecordedBefore[] = $file;
        }

        $this->filesOfExamplesRecordedBefore = array_values(array_unique($this->filesOfExamplesRecordedBefore));

        return $this->filesOfExamplesRecordedBefore;
    }

    /**
     * @param non-empty-string $recordedTest
     */
    private function testWasRecorded(TestCase $test, string $recordedTest): void
    {
        if ($this->executionOutsideOfTests === null) {
            return;
        }

        $this->executionOutsideOfTests->testWasRecorded($recordedTest, $test::class, $test->name());
    }

    private function activate(Filter $filter, bool $branchCoverage, bool $pathCoverage, ?string $driverClass, bool $onlyRequestedForTestImpactData): void
    {
        try {
            if ($pathCoverage) {
                $branchCoverage = true;
            }

            /*
             * The code coverage driver that records what is executed outside
             * of the tests is the one that records what the tests execute:
             * code coverage is never collected for two purposes at the same
             * time, and a second driver would not know about the first.
             */
            if ($this->driver === null) {
                $this->driver = $this->createDriver($filter, $branchCoverage, $pathCoverage, $driverClass);
            }

            $this->codeCoverage = new \SebastianBergmann\CodeCoverage\CodeCoverage(
                $this->driver,
                $filter,
            );

            if ($this->recordTestImpactData) {
                $this->codeCoverage->enableCollectionOfDataNotFilteredUsingTargets();

                $this->testImpactData = new DefaultTestImpactData;
            }

            $this->collectsBranchCoverage        = $branchCoverage;
            $this->collectsPathCoverage          = $pathCoverage;
            $this->reasonForFailedInitialization = null;
        } catch (CodeCoverageException $e) {
            $message = $e->getMessage();

            if ($message === '') {
                $message = 'Code coverage cannot be initialized';
            }

            /*
             * A test run that only collects code coverage so that it can
             * record what the tests executed is started without it: there is
             * no failed initialization that is the reason for a test run
             * that is not started.
             */
            if (!$onlyRequestedForTestImpactData) {
                $this->reasonForFailedInitialization = $message;
            }

            /*
             * A run that only collects code coverage so that it can record
             * what the tests executed is told what it will not get, and not
             * told about code coverage it never asked for.
             */
            if ($onlyRequestedForTestImpactData) {
                $message .= ', test impact data will not be recorded';
            }

            $this->emitter->testRunnerTriggeredPhpunitWarning($message);
        }
    }

    /**
     * @throws CodeCoverageDriverException
     * @throws CodeCoverageException
     *
     * @phpstan-ignore return.internalClass
     */
    private function createDriver(Filter $filter, bool $branchCoverage, bool $pathCoverage, ?string $driverClass): Driver
    {
        $granularity = Granularity::Line;

        if ($branchCoverage) {
            $granularity = Granularity::LineAndBranch;
        }

        if ($pathCoverage) {
            $granularity = Granularity::LineBranchAndPath;
        }

        if ($driverClass !== null) {
            return $this->instantiateDriver($driverClass, $filter, $granularity);
        }

        return (new Selector)->select($filter, $granularity);
    }

    /**
     * @phpstan-ignore return.internalClass
     */
    private function instantiateDriver(string $driverClass, Filter $filter, Granularity $granularity): Driver
    {
        if (!class_exists($driverClass)) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" does not exist',
                    $driverClass,
                ),
            );
        }

        /** @phpstan-ignore classConstant.internalClass */
        if (!is_subclass_of($driverClass, Driver::class)) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" does not extend %s',
                    $driverClass,
                    /** @phpstan-ignore classConstant.internalClass */
                    Driver::class,
                ),
            );
        }

        $reflection = new ReflectionClass($driverClass);

        if (!$reflection->isInstantiable()) {
            throw new CodeCoverageDriverException(
                sprintf(
                    'Configured code coverage driver class "%s" is not instantiable',
                    $driverClass,
                ),
            );
        }

        $constructor = $reflection->getConstructor();

        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            $driver = $reflection->newInstance($filter);
        } else {
            $driver = $reflection->newInstance();
        }

        /** @phpstan-ignore instanceof.internalClass */
        assert($driver instanceof Driver);

        /** @phpstan-ignore method.internalClass */
        $driver->setGranularity($granularity);

        return $driver;
    }

    /**
     * The directory below the operating system's path used for temporary
     * files that is used for caching information from static analysis when
     * no cache directory is configured.
     *
     * The path used for temporary files can be shared between users, for
     * instance /tmp on Linux. Another user must not be able to control the
     * cached information, so the directory is specific to the current user
     * and is only used when no other user can write to it.
     *
     * @return false|non-empty-string
     */
    private function temporaryCoverageCacheDirectory(): false|string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            // By default, the path used for temporary files is specific to
            // the current user on Windows
            $directory = sys_get_temp_dir() . '/phpunit-code-coverage-cache';

            if (Filesystem::createDirectory($directory)) {
                return $directory;
            }

            return false;
        }

        $userId = Filesystem::currentUserId();

        if ($userId === false) {
            return false;
        }

        $directory = sys_get_temp_dir() . '/phpunit-code-coverage-cache-' . $userId;

        if (Filesystem::createPrivateDirectory($directory, $userId)) {
            return $directory;
        }

        return false;
    }

    private function codeCoverageGenerationStart(Printer $printer, string $format): void
    {
        $printer->print(
            sprintf(
                "\nGenerating code coverage report in %s format ... ",
                $format,
            ),
        );

        $this->timer()->start();
    }

    /**
     * @throws NoActiveTimerException
     */
    private function codeCoverageGenerationSucceeded(Printer $printer): void
    {
        $printer->print(
            sprintf(
                "done [%s]\n",
                $this->timer()->stop()->asString(),
            ),
        );
    }

    /**
     * @throws NoActiveTimerException
     */
    private function codeCoverageGenerationFailed(Printer $printer, CodeCoverageException $e): void
    {
        $printer->print(
            sprintf(
                "failed [%s]\n%s\n",
                $this->timer()->stop()->asString(),
                $e->getMessage(),
            ),
        );
    }

    /**
     * @return ?non-empty-string
     */
    private function coverageCacheDirectory(Configuration $configuration): ?string
    {
        if ($configuration->hasCoverageCacheDirectory()) {
            return $configuration->coverageCacheDirectory();
        }

        $candidate = $this->temporaryCoverageCacheDirectory();

        if ($candidate !== false) {
            return $candidate;
        }

        return null;
    }

    /**
     * The library that collects code coverage does not expect a directory
     * that it cannot create or write to.
     */
    private function canBeUsedToCacheStaticAnalysis(string $directory): bool
    {
        return Filesystem::createDirectory($directory) && Filesystem::isWritableDirectory($directory);
    }

    private function timer(): Timer
    {
        if ($this->timer === null) {
            $this->timer = new Timer;
        }

        return $this->timer;
    }

    private function sizeOf(TestCase $test): TestSize
    {
        if ($test->size()->isSmall()) {
            return TestSize::Small;
        }

        if ($test->size()->isMedium()) {
            return TestSize::Medium;
        }

        if ($test->size()->isLarge()) {
            return TestSize::Large;
        }

        return TestSize::Unknown;
    }

    /**
     * Emits a warning for each of the targets that are invalid.
     */
    private function targetsAreValid(Test $test, null|false|TargetCollection $covers, ?TargetCollection $uses): bool
    {
        assert($this->codeCoverage !== null);

        $valid = true;

        foreach ([$covers, $uses] as $targets) {
            if (!$targets instanceof TargetCollection) {
                continue;
            }

            $result = $this->codeCoverage->validate($targets);

            if ($result->isFailure()) {
                assert($result instanceof ValidationFailure);

                $this->emitter->testTriggeredPhpunitWarning(
                    $test,
                    $result->message(),
                );

                $valid = false;
            }
        }

        return $valid;
    }

    /**
     * @phpstan-ignore parameter.internalClass
     */
    private function contributes(RawCodeCoverageData $data): bool
    {
        /** @phpstan-ignore method.internalClass */
        foreach ($data->lineCoverage() as $lines) {
            foreach ($lines as $lineStatus) {
                /** @phpstan-ignore classConstant.internalClass */
                if ($lineStatus >= Driver::LINE_EXECUTED) {
                    return true;
                }
            }
        }

        return false;
    }
}
