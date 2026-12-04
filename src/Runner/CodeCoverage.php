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
use function assert;
use function class_exists;
use function implode;
use function is_subclass_of;
use function sprintf;
use function sys_get_temp_dir;
use DateTimeImmutable;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\Configuration\CodeCoverageFilterRegistry;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\Util\Filesystem;
use ReflectionClass;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Exception as CodeCoverageException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\Facade as ReportFacade;
use SebastianBergmann\CodeCoverage\Report\Html\Colors;
use SebastianBergmann\CodeCoverage\Report\Html\CustomCssFile;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use SebastianBergmann\CodeCoverage\Report\Thresholds;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ExecutableLinesClassifier;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\Target\ValidationFailure;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\CodeCoverage\Test\TestStatus;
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
    private bool $collectsBranchCoverage        = false;
    private bool $collectsPathCoverage          = false;

    /**
     * @var ?non-empty-string
     */
    private ?string $reasonForFailedInitialization = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $directoryThatCannotBeUsedToCacheStaticAnalysis = null;
    private readonly Emitter $emitter;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(EventFacade::emitter());
        }

        return self::$instance;
    }

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    public function init(Configuration $configuration, CodeCoverageFilterRegistry $codeCoverageFilterRegistry, bool $extensionRequiresCodeCoverageCollection): CodeCoverageInitializationStatus
    {
        $codeCoverageFilterRegistry->init($configuration, $extensionRequiresCodeCoverageCollection);

        if (!$configuration->hasCoverageReport() && !$extensionRequiresCodeCoverageCollection) {
            return CodeCoverageInitializationStatus::NOT_REQUESTED;
        }

        $coverageDriver = null;

        if ($configuration->hasCoverageDriver()) {
            $coverageDriver = $configuration->coverageDriver();
        }

        $this->activate(
            $codeCoverageFilterRegistry->get(),
            $configuration->branchCoverage(),
            $configuration->pathCoverage(),
            $coverageDriver,
        );

        if (!$this->isActive()) {
            return CodeCoverageInitializationStatus::FAILED;
        }

        if ($configuration->hasCoverageCacheDirectory()) {
            $coverageCacheDirectory = $configuration->coverageCacheDirectory();
        } else {
            $candidate = $this->temporaryCoverageCacheDirectory();

            if ($candidate !== false) {
                $coverageCacheDirectory = $candidate;
            }
        }

        $this->directoryThatCannotBeUsedToCacheStaticAnalysis = null;

        // the library that collects code coverage does not expect a
        // directory that it cannot create or write to
        if (isset($coverageCacheDirectory) &&
            (!Filesystem::createDirectory($coverageCacheDirectory) || !Filesystem::isWritableDirectory($coverageCacheDirectory))) {
            $this->directoryThatCannotBeUsedToCacheStaticAnalysis = $coverageCacheDirectory;

            unset($coverageCacheDirectory);
        }

        if (isset($coverageCacheDirectory)) {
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

        $this->warnIfFilterIsNotConfigured($codeCoverageFilterRegistry, $configuration);

        if ($this->isActive() && isset($coverageCacheDirectory) && $configuration->includeUncoveredFiles()) {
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
                $this->granularity($configuration->branchCoverage(), $configuration->pathCoverage()),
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

    public function start(TestCase $test): void
    {
        if ($this->collecting) {
            return;
        }

        $size = TestSize::Unknown;

        if ($test->size()->isSmall()) {
            $size = TestSize::Small;
        } elseif ($test->size()->isMedium()) {
            $size = TestSize::Medium;
        } elseif ($test->size()->isLarge()) {
            $size = TestSize::Large;
        }

        $this->test = $test;

        assert($this->codeCoverage !== null);

        $this->codeCoverage->start(
            $test->valueObjectForEvents()->id(),
            $size,
        );

        $this->collecting = true;

        $this->timer()->start();
    }

    public function stop(bool $append, null|false|TargetCollection $covers = null, ?TargetCollection $uses = null): void
    {
        if (!$this->collecting) {
            return;
        }

        assert($this->codeCoverage !== null);
        assert($this->test !== null);

        $time             = $this->timer()->stop()->asSeconds();
        $this->collecting = false;

        if ($this->test->status()->isSuccess()) {
            $status = TestStatus::Success;
        } else {
            $status = TestStatus::Failure;
        }

        if ($covers instanceof TargetCollection) {
            $result = $this->codeCoverage->validate($covers);

            if ($result->isFailure()) {
                assert($result instanceof ValidationFailure);

                $this->emitter->testTriggeredPhpunitWarning(
                    $this->test->valueObjectForEvents(),
                    $result->message(),
                );

                $append = false;
            }
        }

        if ($uses instanceof TargetCollection) {
            $result = $this->codeCoverage->validate($uses);

            if ($result->isFailure()) {
                assert($result instanceof ValidationFailure);

                $this->emitter->testTriggeredPhpunitWarning(
                    $this->test->valueObjectForEvents(),
                    $result->message(),
                );

                $append = false;
            }
        }

        $rawData = $this->codeCoverage->stop($append, $status, $covers, $uses, $time);

        if ($this->requireCoverageContribution) {
            $this->lastTestContributedToCoverage = false;

            /** @phpstan-ignore method.internalClass */
            foreach ($rawData->lineCoverage() as $lines) {
                foreach ($lines as $lineStatus) {
                    /** @phpstan-ignore classConstant.internalClass */
                    if ($lineStatus >= Driver::LINE_EXECUTED) {
                        $this->lastTestContributedToCoverage = true;

                        break 2;
                    }
                }
            }
        }

        $this->test = null;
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

    public function warnIfFilterIsNotConfigured(CodeCoverageFilterRegistry $codeCoverageFilterRegistry, Configuration $configuration): void
    {
        if (!$codeCoverageFilterRegistry->get()->isEmpty()) {
            return;
        }

        if (!$codeCoverageFilterRegistry->configured()) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                'No filter is configured, code coverage will not be processed',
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
                'Configured source filter (include-path: %s) does not match any files, code coverage will not be processed',
                implode(', ', $paths),
            ),
        );

        $this->deactivate();
    }

    private function activate(Filter $filter, bool $branchCoverage, bool $pathCoverage, ?string $driverClass = null): void
    {
        try {
            if ($pathCoverage) {
                $branchCoverage = true;
            }

            $this->driver = $this->createDriver(
                $filter,
                $this->granularity($branchCoverage, $pathCoverage),
                $driverClass,
            );

            $this->codeCoverage = new \SebastianBergmann\CodeCoverage\CodeCoverage(
                $this->driver,
                $filter,
            );

            $this->collectsBranchCoverage        = $branchCoverage;
            $this->collectsPathCoverage          = $pathCoverage;
            $this->reasonForFailedInitialization = null;
        } catch (CodeCoverageException $e) {
            $message = $e->getMessage();

            if ($message === '') {
                $message = 'Code coverage cannot be initialized';
            }

            $this->reasonForFailedInitialization = $message;

            $this->emitter->testRunnerTriggeredPhpunitWarning($message);
        }
    }

    private function granularity(bool $branchCoverage, bool $pathCoverage): Granularity
    {
        if ($pathCoverage) {
            return Granularity::LineBranchAndPath;
        }

        if ($branchCoverage) {
            return Granularity::LineAndBranch;
        }

        return Granularity::Line;
    }

    /**
     * @throws CodeCoverageDriverException
     * @throws CodeCoverageException
     *
     * @phpstan-ignore return.internalClass
     */
    private function createDriver(Filter $filter, Granularity $granularity, ?string $driverClass): Driver
    {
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

    private function timer(): Timer
    {
        if ($this->timer === null) {
            $this->timer = new Timer;
        }

        return $this->timer;
    }
}
