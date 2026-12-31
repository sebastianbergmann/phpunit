<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI;

use const PHP_EOL;
use const PHP_VERSION;
use const SIGINT;
use function array_reverse;
use function assert;
use function class_exists;
use function count;
use function defined;
use function dirname;
use function explode;
use function function_exists;
use function getmypid;
use function is_array;
use function is_file;
use function is_string;
use function method_exists;
use function ob_get_clean;
use function ob_get_level;
use function pcntl_async_signals;
use function pcntl_signal;
use function realpath;
use function sprintf;
use function str_ends_with;
use function str_starts_with;
use function trim;
use function unlink;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\EventFacadeIsSealedException;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\UnknownSubscriberTypeException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Logging\EventLogger;
use PHPUnit\Logging\Json\JsonLogger;
use PHPUnit\Logging\JUnit\JunitXmlLogger;
use PHPUnit\Logging\OpenTestReporting\CannotOpenUriForWritingException;
use PHPUnit\Logging\OpenTestReporting\OtrXmlLogger;
use PHPUnit\Logging\TeamCity\TeamCityLogger;
use PHPUnit\Logging\TestDox\HtmlRenderer as TestDoxHtmlRenderer;
use PHPUnit\Logging\TestDox\PlainTextRenderer as TestDoxTextRenderer;
use PHPUnit\Logging\TestDox\TestResultCollector as TestDoxResultCollector;
use PHPUnit\Metadata\Api\Groups;
use PHPUnit\Runner\Baseline\CannotLoadBaselineException;
use PHPUnit\Runner\Baseline\Generator as BaselineGenerator;
use PHPUnit\Runner\Baseline\Reader;
use PHPUnit\Runner\Baseline\Writer;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\CodeCoverageInitializationStatus;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\Runner\DeprecationFilter;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\ErrorHandler;
use PHPUnit\Runner\Extension\ExtensionBootstrapper;
use PHPUnit\Runner\Extension\ExtensionCapabilities;
use PHPUnit\Runner\Extension\ExtensionFacade;
use PHPUnit\Runner\Extension\PharLoader;
use PHPUnit\Runner\GarbageCollection\GarbageCollectionHandler;
use PHPUnit\Runner\IssueTriggerResolver\Resolver;
use PHPUnit\Runner\PhpConfiguration\PhpConfigurationChecker;
use PHPUnit\Runner\Phpt\TestCase as PhptTestCase;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\InvocationBuilder;
use PHPUnit\Runner\Receipt\OutcomeBuilder;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\Runner\ShutdownHandler;
use PHPUnit\Runner\TestIndex\DefaultTestFileSkipper;
use PHPUnit\Runner\TestIndex\GroupPruner;
use PHPUnit\Runner\TestIndex\NameFilterPruner;
use PHPUnit\Runner\TestIndex\NullTestFileSkipper;
use PHPUnit\Runner\TestIndex\TestFileSkipper;
use PHPUnit\Runner\TestIndex\TestIndex;
use PHPUnit\Runner\TestRunHistory\DefaultTestRunHistory;
use PHPUnit\Runner\TestRunHistory\NullTestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryHandler;
use PHPUnit\Runner\TestSuiteSorter;
use PHPUnit\Runner\TimeLimit\TimeLimitHandler;
use PHPUnit\Runner\Version;
use PHPUnit\TestRunner\IssueFilter;
use PHPUnit\TestRunner\TestResult\Facade as TestResultFacade;
use PHPUnit\TextUI\CliArguments\Builder;
use PHPUnit\TextUI\CliArguments\Configuration as CliConfiguration;
use PHPUnit\TextUI\CliArguments\Exception as ArgumentsException;
use PHPUnit\TextUI\CliArguments\XmlConfigurationFileFinder;
use PHPUnit\TextUI\Command\AtLeastVersionCommand;
use PHPUnit\TextUI\Command\CheckPhpConfigurationCommand;
use PHPUnit\TextUI\Command\GenerateConfigurationCommand;
use PHPUnit\TextUI\Command\ListGroupsCommand;
use PHPUnit\TextUI\Command\ListTestFilesCommand;
use PHPUnit\TextUI\Command\ListTestIdsCommand;
use PHPUnit\TextUI\Command\ListTestsAsTextCommand;
use PHPUnit\TextUI\Command\ListTestsAsXmlCommand;
use PHPUnit\TextUI\Command\ListTestSuitesCommand;
use PHPUnit\TextUI\Command\MigrateConfigurationCommand;
use PHPUnit\TextUI\Command\Result;
use PHPUnit\TextUI\Command\ShowEffectiveConfigurationCommand;
use PHPUnit\TextUI\Command\ShowHelpCommand;
use PHPUnit\TextUI\Command\ShowVersionCommand;
use PHPUnit\TextUI\Command\ValidateConfigurationCommand;
use PHPUnit\TextUI\Command\VersionCheckCommand;
use PHPUnit\TextUI\Command\WarmCodeCoverageCacheCommand;
use PHPUnit\TextUI\Configuration\BootstrapLoader;
use PHPUnit\TextUI\Configuration\BootstrapScriptDoesNotExistException;
use PHPUnit\TextUI\Configuration\BootstrapScriptException;
use PHPUnit\TextUI\Configuration\CodeCoverageFilterRegistry;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\PhpHandler;
use PHPUnit\TextUI\Configuration\Registry;
use PHPUnit\TextUI\Configuration\TestSuiteBuilder;
use PHPUnit\TextUI\Output\DefaultPrinter;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Facade as OutputFacade;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\TextUI\XmlConfiguration\Configuration as XmlConfiguration;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use PHPUnit\TextUI\XmlConfiguration\Loader;
use PHPUnit\Util\DifferBuilder;
use PHPUnit\Util\ExcludeList;
use PHPUnit\Util\Filesystem;
use PHPUnit\Util\Http\PhpDownloader;
use SebastianBergmann\Timer\Duration;
use SebastianBergmann\Timer\Timer;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Application
{
    private Emitter $emitter;

    public function __construct()
    {
        $this->emitter = EventFacade::emitter();
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        try {
            $this->emitter->applicationStarted();

            $cliConfiguration           = $this->buildCliConfiguration($argv);
            $pathToXmlConfigurationFile = (new XmlConfigurationFileFinder)->find($cliConfiguration);

            $this->executeCommandsThatOnlyRequireCliConfiguration($cliConfiguration, $pathToXmlConfigurationFile);

            // the commands above end the process; preloading is therefore only
            // worthwhile once it is known that tests are going to be run
            $this->preload();

            $xmlConfiguration = $this->loadXmlConfiguration($pathToXmlConfigurationFile);

            $configuration = Registry::init(
                $cliConfiguration,
                $xmlConfiguration,
                $this->emitter,
            );

            $this->executeCommandsThatMustNotExecuteCodeFromTheConfiguration($configuration, $cliConfiguration);

            // the first part of the receipt of the test run is written before
            // the bootstrap script, the extensions, or the tests can end the
            // process: only then does the logfile of a test run that dies say
            // what was run
            $invocation = new InvocationBuilder(
                new BootstrapLoader($this->emitter),
                new PharLoader($this->emitter),
            )->build($configuration, $argv, $this->phar());

            $otrLogger = $this->registerOtrLogfileWriter($configuration, $invocation);

            // the logfile is opened before the bootstrap script, the extensions,
            // or the tests can end the process: a logfile that is left without
            // a document then shows that the test run did not reach its end
            $jsonLogger = $this->registerJsonLogfileWriter($configuration);

            // from here on, and until the second part of the receipt is
            // written or the test runner ends the process on purpose, a
            // test run that does not reach its end is reported as such
            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, false, $configuration, null, null, null, $invocation, $otrLogger, $jsonLogger);

            // this is checked before the bootstrap script, the extensions, or
            // the tests are executed
            if ($this->writesToCacheDirectory($configuration, $cliConfiguration)) {
                $this->exitWhenCacheDirectoryCannotBeUsed($configuration, $invocation, $otrLogger, $jsonLogger);
            }

            DifferBuilder::configureComparatorFactory();

            if ($configuration->hasTimeout()) {
                // a time limit that would only be noticed between two tests
                // does not limit a test that hangs
                if (!TimeLimitHandler::canBeEnforced()) {
                    $this->exitBecauseTestRunCannotBeStarted(
                        'The time limit for the test run that is configured using --timeout cannot be enforced: the pcntl extension is not available, or its functions pcntl_alarm(), pcntl_signal(), and pcntl_async_signals() are disabled',
                        Result::EXCEPTION,
                        true,
                        $configuration,
                        null,
                        $invocation,
                        $otrLogger,
                        $jsonLogger,
                        null,
                    );
                }

                // the time limit covers everything from here on, including
                // bootstrapping and loading the test suite
                TimeLimitHandler::init(EventFacade::instance(), $configuration->timeout());

                // until the tests are run, a test run that has to be stopped
                // because it does not end after its time limit was exceeded
                // is a test run that could not be started
                TimeLimitHandler::stopTestRunUsing(
                    function (string $message) use ($configuration, $invocation, $otrLogger, $jsonLogger): never
                    {
                        $this->exitBecauseTestRunCannotBeStarted($message, ShellExitCodeCalculator::TIMEOUT_EXIT, true, $configuration, null, $invocation, $otrLogger, $jsonLogger, null);
                    },
                );
            }

            new PhpHandler($this->emitter)->handle($configuration->php());

            $this->reportTestRunThatDoesNotReachItsEndUsing(
                'Fatal error: Premature end of PHP process while the bootstrap script was loaded.',
                'bootstrap',
                false,
                $configuration,
                null,
                null,
                null,
                $invocation,
                $otrLogger,
                $jsonLogger,
            );

            try {
                new BootstrapLoader($this->emitter)->handle($configuration);
            } catch (BootstrapScriptDoesNotExistException|BootstrapScriptException $e) {
                $this->exitBecauseTestRunCannotBeStarted($e->getMessage(), Result::EXCEPTION, true, $configuration, null, $invocation, $otrLogger, $jsonLogger, 'bootstrap');
            }

            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, false, $configuration, null, null, null, $invocation, $otrLogger, $jsonLogger);

            $this->executeCommandsThatDoNotRequireTheTestSuite($configuration, $cliConfiguration);

            $pharExtensions        = null;
            $extensionCapabilities = ExtensionCapabilities::none();

            if (!$configuration->noExtensions()) {
                $this->reportTestRunThatDoesNotReachItsEndUsing(
                    'Fatal error: Premature end of PHP process while extensions were loaded.',
                    null,
                    false,
                    $configuration,
                    null,
                    null,
                    null,
                    $invocation,
                    $otrLogger,
                    $jsonLogger,
                );

                if ($configuration->hasPharExtensionDirectory()) {
                    $pharExtensions = new PharLoader($this->emitter)->loadPharExtensionsInDirectory(
                        $configuration->pharExtensionDirectory(),
                    );
                }

                $extensionCapabilities = $this->bootstrapExtensions($configuration);
            }

            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, false, $configuration, $extensionCapabilities, null, null, $invocation, $otrLogger, $jsonLogger);

            $printer = OutputFacade::init(
                $configuration,
                $extensionCapabilities,
                $invocation->workingDirectory(),
            );

            if ($configuration->debug()) {
                EventFacade::instance()->registerTracer(
                    new EventLogger(
                        'php://stdout',
                        $configuration->withTelemetry(),
                    ),
                );
            }

            TestResultFacade::init();
            DeprecationCollector::init();

            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, true, $configuration, $extensionCapabilities, null, null, $invocation, $otrLogger, $jsonLogger);

            $this->registerLogfileWriters($configuration);

            $testDoxResultCollector = $this->testDoxResultCollector($configuration);

            $testRunHistory = $this->initializeTestRunHistory($configuration);

            if ($configuration->controlGarbageCollector()) {
                new GarbageCollectionHandler(
                    EventFacade::instance(),
                    $configuration->numberOfTestsBeforeGarbageCollection(),
                );
            }

            $baselineGenerator = $this->configureBaseline($configuration);

            $this->checkPhpConfiguration($configuration);

            EventFacade::instance()->seal();

            $this->configureDeprecationTriggers($configuration);
            $this->configureIssueTriggerResolvers($configuration);
            $this->configureDeprecationFilters($configuration);

            ErrorHandler::instance()->registerForNonTestCaseContext();

            $this->reportTestRunThatDoesNotReachItsEndUsing(
                'Fatal error: Premature end of PHP process while the test suite was loaded.',
                'test-suite-loading',
                true,
                $configuration,
                $extensionCapabilities,
                null,
                null,
                $invocation,
                $otrLogger,
                $jsonLogger,
            );

            $testSuite = $this->buildTestSuite($configuration, $cliConfiguration, $extensionCapabilities, $invocation, $otrLogger, $jsonLogger);

            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, true, $configuration, $extensionCapabilities, null, null, $invocation, $otrLogger, $jsonLogger);

            if ($configuration->hasTestIdFilterFile() && !is_file($configuration->testIdFilterFile())) {
                $this->exitBecauseTestRunCannotBeStarted(
                    sprintf(
                        'Test ID filter file "%s" not found',
                        $configuration->testIdFilterFile(),
                    ),
                    Result::EXCEPTION,
                    true,
                    $configuration,
                    $extensionCapabilities,
                    $invocation,
                    $otrLogger,
                    $jsonLogger,
                    null,
                );
            }

            ErrorHandler::instance()->restoreForNonTestCaseContext();

            $this->executeCommandsThatRequireTheTestSuite($configuration, $cliConfiguration, $testSuite);

            /*
             * The help is only shown when no tests were selected at all. Tests
             * that were selected but did not end up in the test suite are not
             * the same thing: naming a file that contains no test, or a test
             * file that does not have to be loaded, is not a usage error.
             */
            if ($testSuite->isEmpty() && !$configuration->hasCliArguments() && !$configuration->hasTestFilesFile() && $configuration->testSuite()->isEmpty()) {
                $this->execute(new ShowHelpCommand(Result::FAILURE));
            }

            $coverageInitializationStatus = CodeCoverage::instance()->init(
                $configuration,
                CodeCoverageFilterRegistry::instance(),
                $extensionCapabilities->requiresCodeCoverageCollection(),
            );

            CodeCoverage::instance()->warnAboutStaticAnalysisThatIsNotCached();

            $this->registerInterruptHandler();

            $timer = new Timer;
            $timer->start();

            $started = false;

            if ($coverageInitializationStatus === CodeCoverageInitializationStatus::NOT_REQUESTED ||
                $coverageInitializationStatus === CodeCoverageInitializationStatus::SUCCEEDED) {
                $started = true;

                // from here on, a test run that has to be stopped because it
                // does not end after its time limit was exceeded has a result
                TimeLimitHandler::stopTestRunUsing(
                    /**
                     * @param non-empty-string $message
                     */
                    function (string $message) use ($configuration, $extensionCapabilities, $printer, $testDoxResultCollector, $timer, $baselineGenerator, $invocation, $otrLogger, $jsonLogger): never
                    {
                        ShutdownHandler::doNotReportPrematureEnd();

                        $this->emitter->testRunnerTriggeredPhpunitWarning($message);

                        // what is written when the execution of the tests
                        // ends, for instance logfiles, is also written for
                        // a test run that is stopped
                        $this->emitter->testRunnerExecutionAborted();
                        $this->emitter->testRunnerExecutionFinished();
                        $this->emitter->testRunnerFinished();

                        exit(
                            $this->finish(
                                $configuration,
                                $extensionCapabilities,
                                $printer,
                                $testDoxResultCollector,
                                $timer,
                                $baselineGenerator,
                                $invocation,
                                $otrLogger,
                                $jsonLogger,
                                true,
                                $message,
                            ),
                        );
                    },
                );
            }

            // the runtime information, which begins with the version, is
            // printed next, and the tests are executed after that: from
            // here on, the version is not printed a second time for a test
            // run that does not reach its end, and the time it takes to
            // execute the tests is part of what is reported
            $this->reportTestRunThatDoesNotReachItsEndUsing('', null, true, $configuration, $extensionCapabilities, $timer, null, $invocation, $otrLogger, $jsonLogger);

            if (!$configuration->debug() && !$extensionCapabilities->replacesOutput()) {
                $this->writeRuntimeInformation($printer, $configuration);
                $this->writePharExtensionInformation($printer, $pharExtensions);
                $this->writeRandomSeedInformation($printer, $configuration);

                $printer->print(PHP_EOL);
            }

            if ($started) {
                new TestRunner($this->emitter)->run(
                    $configuration,
                    $testRunHistory,
                    $testSuite,
                );
            }

            return $this->finish(
                $configuration,
                $extensionCapabilities,
                $printer,
                $testDoxResultCollector,
                $timer,
                $baselineGenerator,
                $invocation,
                $otrLogger,
                $jsonLogger,
                $started,
            );
            // @codeCoverageIgnoreStart
        } catch (Throwable $t) {
            $this->exitWithCrashMessage($t);
        }
        // @codeCoverageIgnoreEnd
    }

    /**
     * Ends the test run: prints its result, writes what is written last, and
     * returns the shell exit code.
     *
     * This is also how a test run is ended that has to be stopped because it
     * does not end after its time limit was exceeded.
     *
     * @param ?non-empty-string $reasonForStoppingTestRun why the test run had to be stopped, null for a test run that was not stopped
     */
    private function finish(Configuration $configuration, ExtensionCapabilities $extensionCapabilities, Printer $printer, ?TestDoxResultCollector $testDoxResultCollector, Timer $timer, ?BaselineGenerator $baselineGenerator, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger, bool $started, ?string $reasonForStoppingTestRun = null): int
    {
        // the time limit for the test run does not apply to what follows
        TimeLimitHandler::executionOfTestsHasEnded();

        $duration = $timer->stop();

        // writing a code coverage report can exhaust the memory limit, for
        // instance
        $this->reportTestRunThatDoesNotReachItsEndUsing(
            'Fatal error: Premature end of PHP process while the result of the test run was reported.',
            null,
            true,
            $configuration,
            $extensionCapabilities,
            null,
            $duration,
            $invocation,
            $otrLogger,
            $jsonLogger,
        );

        $testDoxResult = null;

        if ($testDoxResultCollector !== null) {
            $testDoxResult = $testDoxResultCollector->testMethodsGroupedByClass();
        }

        if ($testDoxResult !== null &&
            $configuration->hasLogfileTestdoxHtml()) {
            try {
                OutputFacade::printerFor($configuration->logfileTestdoxHtml())->print(
                    (new TestDoxHtmlRenderer)->render($testDoxResult),
                );
            } catch (CannotOpenSocketException|DirectoryDoesNotExistException|InvalidSocketException $e) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Cannot log test results in TestDox HTML format to "%s": %s',
                        $configuration->logfileTestdoxHtml(),
                        $e->getMessage(),
                    ),
                );
            }
        }

        if ($testDoxResult !== null &&
            $configuration->hasLogfileTestdoxText()) {
            try {
                OutputFacade::printerFor($configuration->logfileTestdoxText())->print(
                    (new TestDoxTextRenderer)->render($testDoxResult),
                );
            } catch (CannotOpenSocketException|DirectoryDoesNotExistException|InvalidSocketException $e) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Cannot log test results in TestDox plain text format to "%s": %s',
                        $configuration->logfileTestdoxText(),
                        $e->getMessage(),
                    ),
                );
            }
        }

        CodeCoverage::instance()->warnAboutFilesThatCouldNotBeParsed();

        $result = TestResultFacade::result();

        $status = (new OutcomeBuilder)->status(
            $result,
            $started,
            TestResultFacade::wasInterrupted(),
        );

        // the compact output prints the interruption and the exceeded time
        // limit as records of their own
        if (TestResultFacade::wasInterrupted() && !$configuration->outputIsCompact()) {
            $this->printAbortMessage($printer, $configuration, $extensionCapabilities, 'Test execution was interrupted by a signal.', $result->numberOfTestsRun() > 0);
        }

        if ($result->wasTimeLimitExceeded() && !$configuration->outputIsCompact()) {
            $timeLimit = $result->timeLimitExceededEvent()->timeLimit();
            $unit      = 'seconds';

            if ($timeLimit === 1) {
                $unit = 'second';
            }

            $this->printAbortMessage(
                $printer,
                $configuration,
                $extensionCapabilities,
                sprintf(
                    'The time limit of %d %s for the test run was exceeded.',
                    $timeLimit,
                    $unit,
                ),
                $result->numberOfTestsRun() > 0,
            );
        }

        $stopCondition = TestResultFacade::stopCondition();

        // a test run that was stopped does not look different from one that
        // ran every selected test when a test failed or errored: the summary
        // then says "FAILURES!" or "ERRORS!" either way. The compact output
        // names the setting in the receipt of the test run. Output that is
        // not PHPUnit's own is left alone: stopping a test run this way is
        // not an exception, as an interruption and an exceeded time limit are
        if ($status === Status::Stopped &&
            $stopCondition !== null &&
            !$configuration->outputIsCompact() &&
            !$extensionCapabilities->replacesResultOutput() &&
            !$configuration->debug()) {
            $this->printAbortMessage(
                $printer,
                $configuration,
                $extensionCapabilities,
                sprintf(
                    'The test run was stopped by --stop-on-%s.',
                    $stopCondition->value,
                ),
                $result->numberOfTestsRun() > 0,
            );
        }

        if (!$extensionCapabilities->replacesResultOutput() && !$configuration->debug()) {
            OutputFacade::printResult(
                $result,
                $testDoxResult,
                $duration,
                $configuration->hasSpecificDeprecationToStopOn(),
                $status,
            );
        }

        if (!TestResultFacade::wasInterrupted() && !$result->wasTimeLimitExceeded()) {
            CodeCoverage::instance()->generateReports($printer, $configuration);

            if ($baselineGenerator !== null) {
                (new Writer)->write(
                    $configuration->generateBaseline(),
                    $baselineGenerator->baseline(),
                );

                $printer->print(
                    sprintf(
                        PHP_EOL . 'Baseline written to %s.' . PHP_EOL,
                        realpath($configuration->generateBaseline()),
                    ),
                );
            }
        }

        $shellExitCode = (new ShellExitCodeCalculator)->calculate(
            $configuration,
            $result,
            TestResultFacade::wasInterrupted(),
        );

        // the test run is about to reach its end
        ShutdownHandler::doNotReportPrematureEnd();

        // the second part of the receipt of the test run is the last thing
        // that is written, after the shell exit code is known
        $outcome = (new OutcomeBuilder)->build(
            $result,
            $shellExitCode,
            $started,
            TestResultFacade::wasInterrupted(),
            TestResultFacade::stopCondition(),
            $duration->asSeconds(),
        );

        if ($otrLogger !== null) {
            $reason = CodeCoverage::instance()->reasonForFailedInitialization();

            // a test run is not started when code coverage was requested
            // and cannot be collected
            if (!$started && $reason !== null) {
                $otrLogger->finishForTestRunThatWasNotStarted($outcome, $reason);
            } elseif ($reasonForStoppingTestRun !== null) {
                // the test suites that were running when the test run was
                // stopped are not finished
                $otrLogger->finishForTestRunThatDidNotReachItsEnd($outcome, $reasonForStoppingTestRun);
            } else {
                $otrLogger->finish($outcome);
            }
        }

        if (!$extensionCapabilities->replacesResultOutput()) {
            OutputFacade::printReceipt($invocation, $outcome);
        }

        $this->emitter->applicationFinished($outcome);

        // the result of the test run is the last thing that is written, so
        // that it is the last line of a stream that also carries other output
        if ($jsonLogger !== null) {
            $jsonLogger->finish($invocation, $outcome, $result);
        }

        return $shellExitCode;
    }

    private function execute(Command\Command $command, bool $requiresResultCollectedFromEvents = false): never
    {
        // a command is executed instead of tests: the test runner ends
        // the process itself when it has done that
        ShutdownHandler::doNotReportPrematureEnd();

        $errored = false;

        if ($requiresResultCollectedFromEvents) {
            try {
                TestResultFacade::init();
                EventFacade::instance()->seal();

                $resultCollectedFromEvents = TestResultFacade::result();

                $errored = $resultCollectedFromEvents->hasTestTriggeredPhpunitErrorEvents();
                // @codeCoverageIgnoreStart
            } catch (EventFacadeIsSealedException|UnknownSubscriberTypeException) {
            }
            // @codeCoverageIgnoreEnd
        }

        print Version::getVersionString() . PHP_EOL . PHP_EOL;

        if (!$errored) {
            $result = $command->execute();

            print $result->output();

            exit($result->shellExitCode());
        }

        print 'There were errors:' . PHP_EOL;

        foreach ($resultCollectedFromEvents->testTriggeredPhpunitErrorEvents() as $events) {
            foreach ($events as $event) {
                print PHP_EOL . trim($event->message()) . PHP_EOL;
            }
        }

        exit(Result::EXCEPTION);
    }

    /**
     * @param list<string> $argv
     */
    private function buildCliConfiguration(array $argv): CliConfiguration
    {
        try {
            $cliConfiguration = new Builder($this->emitter)->fromParameters($argv);
        } catch (ArgumentsException $e) {
            $this->exitWithErrorMessage($e->getMessage());
        }

        return $cliConfiguration;
    }

    private function loadXmlConfiguration(false|string $configurationFile): XmlConfiguration
    {
        if ($configurationFile === false) {
            return DefaultConfiguration::create();
        }

        try {
            return new Loader($this->emitter)->load($configurationFile);
        } catch (Throwable $e) {
            $this->exitWithErrorMessage($e->getMessage());
        }
    }

    private function buildTestSuite(Configuration $configuration, CliConfiguration $cliConfiguration, ExtensionCapabilities $extensionCapabilities, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger): TestSuite
    {
        try {
            return new TestSuiteBuilder($this->emitter, $this->initializeTestIndex($configuration, $cliConfiguration))->build($configuration);
        } catch (TestFileCannotBeLoadedException $e) {
            $this->exitBecauseTestRunCannotBeStarted($e->getMessage(), Result::FAILURE, false, $configuration, $extensionCapabilities, $invocation, $otrLogger, $jsonLogger, 'test-suite-loading');
        } catch (Exception $e) {
            $this->exitBecauseTestRunCannotBeStarted($e->getMessage(), Result::EXCEPTION, true, $configuration, $extensionCapabilities, $invocation, $otrLogger, $jsonLogger, 'test-suite-loading');
        }
    }

    private function bootstrapExtensions(Configuration $configuration): ExtensionCapabilities
    {
        $facade = new ExtensionFacade;

        $extensionBootstrapper = new ExtensionBootstrapper(
            $configuration,
            $facade,
            $this->emitter,
        );

        foreach ($configuration->extensionBootstrappers() as $bootstrapper) {
            $extensionBootstrapper->bootstrap(
                $bootstrapper['className'],
                $bootstrapper['parameters'],
            );
        }

        return $facade->capabilities();
    }

    private function executeCommandsThatOnlyRequireCliConfiguration(CliConfiguration $cliConfiguration, false|string $configurationFile): void
    {
        if ($cliConfiguration->generateConfiguration()) {
            $this->execute(new GenerateConfigurationCommand);
        }

        if ($cliConfiguration->migrateConfiguration()) {
            if ($configurationFile === false) {
                $this->exitWithErrorMessage('No configuration file found to migrate');
            }

            $resolved = realpath($configurationFile);

            // @codeCoverageIgnoreStart
            if ($resolved === false) {
                $this->exitWithErrorMessage('Configuration file cannot be migrated');
            }
            // @codeCoverageIgnoreEnd

            $this->execute(new MigrateConfigurationCommand($resolved));
        }

        if ($cliConfiguration->validateConfiguration()) {
            if ($configurationFile === false) {
                $this->exitWithErrorMessage('No configuration file found to validate');
            }

            $resolved = realpath($configurationFile);

            // @codeCoverageIgnoreStart
            if ($resolved === false) {
                $this->exitWithErrorMessage('Configuration file cannot be validated');
            }
            // @codeCoverageIgnoreEnd

            $this->execute(new ValidateConfigurationCommand($resolved));
        }

        if ($cliConfiguration->hasAtLeastVersion()) {
            $this->execute(new AtLeastVersionCommand($cliConfiguration->atLeastVersion()));
        }

        if ($cliConfiguration->version()) {
            $this->execute(new ShowVersionCommand);
        }

        if ($cliConfiguration->checkPhpConfiguration()) {
            $this->execute(new CheckPhpConfigurationCommand);
        }

        if ($cliConfiguration->checkVersion()) {
            $this->execute(new VersionCheckCommand(new PhpDownloader, Version::majorVersionNumber(), Version::id()));
        }

        if ($cliConfiguration->help()) {
            $this->execute(new ShowHelpCommand(Result::SUCCESS));
        }
    }

    /**
     * These commands run before the configuration is applied, the bootstrap
     * script is included, the extensions are loaded, and the test files are
     * loaded: none of the code that the configuration names is executed.
     */
    private function executeCommandsThatMustNotExecuteCodeFromTheConfiguration(Configuration $configuration, CliConfiguration $cliConfiguration): void
    {
        if ($cliConfiguration->showEffectiveConfiguration()) {
            $this->execute(new ShowEffectiveConfigurationCommand($configuration, $this->emitter));
        }
    }

    private function executeCommandsThatDoNotRequireTheTestSuite(Configuration $configuration, CliConfiguration $cliConfiguration): void
    {
        if ($cliConfiguration->warmCoverageCache()) {
            $this->execute(new WarmCodeCoverageCacheCommand($configuration, CodeCoverageFilterRegistry::instance()));
        }
    }

    private function executeCommandsThatRequireTheTestSuite(Configuration $configuration, CliConfiguration $cliConfiguration, TestSuite $testSuite): void
    {
        if ($cliConfiguration->listSuites()) {
            $this->execute(new ListTestSuitesCommand($testSuite));
        }

        if ($cliConfiguration->listGroups()) {
            $this->execute(
                new ListGroupsCommand(
                    $this->filteredTests(
                        $configuration,
                        $testSuite,
                    ),
                ),
                true,
            );
        }

        if ($cliConfiguration->listTestIds()) {
            $this->execute(
                new ListTestIdsCommand(
                    $this->filteredTests(
                        $configuration,
                        $testSuite,
                    ),
                ),
                true,
            );
        }

        if ($cliConfiguration->listTests()) {
            $this->execute(
                new ListTestsAsTextCommand(
                    $this->filteredTests(
                        $configuration,
                        $testSuite,
                    ),
                ),
                true,
            );
        }

        if ($cliConfiguration->hasListTestsXml()) {
            $this->execute(
                new ListTestsAsXmlCommand(
                    $this->filteredTests(
                        $configuration,
                        $testSuite,
                    ),
                    $cliConfiguration->listTestsXml(),
                ),
                true,
            );
        }

        if ($cliConfiguration->listTestFiles()) {
            $this->execute(
                new ListTestFilesCommand(
                    $this->filteredTests(
                        $configuration,
                        $testSuite,
                    ),
                ),
                true,
            );
        }
    }

    private function writeRuntimeInformation(Printer $printer, Configuration $configuration): void
    {
        $printer->print(Version::getVersionString() . PHP_EOL . PHP_EOL);

        $runtime = 'PHP ' . PHP_VERSION;

        if (CodeCoverage::instance()->isActive()) {
            $runtime .= ' with ' . CodeCoverage::instance()->driverNameAndVersion();
        }

        $this->writeMessage($printer, 'Runtime', $runtime);

        if ($configuration->hasConfigurationFile()) {
            $this->writeMessage(
                $printer,
                'Configuration',
                $configuration->configurationFile(),
            );
        }
    }

    /**
     * @param ?list<string> $pharExtensions
     */
    private function writePharExtensionInformation(Printer $printer, ?array $pharExtensions): void
    {
        if ($pharExtensions === null) {
            return;
        }

        foreach ($pharExtensions as $extension) {
            $this->writeMessage(
                $printer,
                'Extension',
                $extension,
            );
        }
    }

    private function writeMessage(Printer $printer, string $type, string $message): void
    {
        $printer->print(
            sprintf(
                "%-15s%s\n",
                $type . ':',
                $message,
            ),
        );
    }

    private function writeRandomSeedInformation(Printer $printer, Configuration $configuration): void
    {
        // the random seed is needed to run the tests in the same order again,
        // also when no random number generator that is global to the PHP
        // process is seeded with it
        if ($configuration->seedRandomNumberGenerators() ||
            $configuration->executionOrder() === TestSuiteSorter::ORDER_RANDOMIZED) {
            $this->writeMessage(
                $printer,
                'Random Seed',
                (string) $configuration->randomSeed(),
            );
        }
    }

    private function registerLogfileWriters(Configuration $configuration): void
    {
        if ($configuration->hasLogEventsText()) {
            if (is_file($configuration->logEventsText())) {
                unlink($configuration->logEventsText());
            }

            EventFacade::instance()->registerTracer(
                new EventLogger(
                    $configuration->logEventsText(),
                    $configuration->withTelemetry(),
                ),
            );
        }

        if ($configuration->hasLogEventsVerboseText()) {
            $this->emitter->testRunnerTriggeredPhpunitDeprecation(
                'The "--log-events-verbose-text <file>" CLI option is deprecated and will be removed in PHPUnit 14. Use "--log-events-text <file> --with-telemetry" instead.',
            );

            if (is_file($configuration->logEventsVerboseText())) {
                unlink($configuration->logEventsVerboseText());
            }

            EventFacade::instance()->registerTracer(
                new EventLogger(
                    $configuration->logEventsVerboseText(),
                    true,
                ),
            );
        }

        if ($configuration->hasLogfileJunit()) {
            try {
                new JunitXmlLogger(
                    DefaultPrinter::from(
                        $configuration->logfileJunit(),
                    ),
                    EventFacade::instance(),
                );
            } catch (CannotOpenSocketException|DirectoryDoesNotExistException|InvalidSocketException $e) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Cannot log test results in JUnit XML format to "%s": %s',
                        $configuration->logfileJunit(),
                        $e->getMessage(),
                    ),
                );
            }
        }

        if ($configuration->hasLogfileTeamcity()) {
            try {
                new TeamCityLogger(
                    DefaultPrinter::from(
                        $configuration->logfileTeamcity(),
                    ),
                    EventFacade::instance(),
                );
            } catch (CannotOpenSocketException|DirectoryDoesNotExistException|InvalidSocketException $e) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Cannot log test results in TeamCity format to "%s": %s',
                        $configuration->logfileTeamcity(),
                        $e->getMessage(),
                    ),
                );
            }
        }
    }

    private function registerOtrLogfileWriter(Configuration $configuration, Invocation $invocation): ?OtrXmlLogger
    {
        if (!$configuration->hasLogfileOtr()) {
            return null;
        }

        try {
            return new OtrXmlLogger(
                EventFacade::instance(),
                $configuration->logfileOtr(),
                $configuration->includeGitInformationInOtrLogfile(),
                $configuration->randomSeed(),
                $invocation,
            );
        } catch (CannotOpenUriForWritingException $e) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Cannot log test results in Open Test Reporting XML format to "%s": %s',
                    $configuration->logfileOtr(),
                    $e->getMessage(),
                ),
            );
        }

        return null;
    }

    /**
     * With --json, the result of the test run in JSON format is the only
     * output and is written to the standard output stream. It can be logged
     * to a file at the same time. Only the details of what is written to the
     * standard output stream are limited by --details-limit.
     */
    private function registerJsonLogfileWriter(Configuration $configuration): ?JsonLogger
    {
        $logfile      = null;
        $output       = null;
        $detailsLimit = null;

        if ($configuration->hasLogfileJson() &&
            !($configuration->outputIsJson() && $configuration->logfileJson() === 'php://stdout')) {
            try {
                $logfile = DefaultPrinter::from($configuration->logfileJson());
            } catch (CannotOpenSocketException|DirectoryDoesNotExistException|InvalidSocketException $e) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Cannot log result of the test run in JSON format to "%s": %s',
                        $configuration->logfileJson(),
                        $e->getMessage(),
                    ),
                );
            }
        }

        if ($configuration->outputIsJson()) {
            $output = DefaultPrinter::standardOutput();

            if ($configuration->hasDetailsLimit()) {
                $detailsLimit = new DetailsLimit($configuration->detailsLimit());
            }
        }

        if ($logfile === null && $output === null) {
            return null;
        }

        return new JsonLogger(
            EventFacade::instance(),
            $logfile,
            $output,
            $detailsLimit,
            FailurePolicy::from($configuration),
        );
    }

    /**
     * @return ?non-empty-string
     */
    private function phar(): ?string
    {
        // @codeCoverageIgnoreStart
        if (defined('__PHPUNIT_PHAR__') && is_string(__PHPUNIT_PHAR__) && __PHPUNIT_PHAR__ !== '') {
            return __PHPUNIT_PHAR__;
        }
        // @codeCoverageIgnoreEnd

        return null;
    }

    private function testDoxResultCollector(Configuration $configuration): ?TestDoxResultCollector
    {
        if ($configuration->hasLogfileTestdoxHtml() ||
            $configuration->hasLogfileTestdoxText() ||
            $configuration->outputIsTestDox()) {
            return new TestDoxResultCollector(
                EventFacade::instance(),
                new IssueFilter($configuration->source()),
            );
        }

        return null;
    }

    /**
     * The index is only usable when there is somewhere to keep it, and it can
     * only save work when tests are selected by group: it answers whether a
     * test file can contribute a test to the run, which is a question only a
     * selection by group can answer without loading the file.
     */
    private function initializeTestIndex(Configuration $configuration, CliConfiguration $cliConfiguration): TestFileSkipper
    {
        if (!$configuration->cacheTestIndex()) {
            return new NullTestFileSkipper;
        }

        /*
         * --list-suites reports how many tests each test suite has, and does so
         * for every test the suite has: it ignores the options that select
         * tests. Pruning test files by those very options would make it report
         * a different number of tests once the index exists.
         */
        if ($cliConfiguration->listSuites()) {
            return new NullTestFileSkipper;
        }

        if (!$configuration->hasCacheDirectory()) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                'Cannot cache the test index because no cache directory is configured',
            );

            return new NullTestFileSkipper;
        }

        $index = new TestIndex($configuration->cacheDirectory());

        $index->load();

        if ($configuration->hasFilter()) {
            $nameFilterPruner = NameFilterPruner::fromFilter($configuration->filter());
        } else {
            $nameFilterPruner = NameFilterPruner::withoutFilter();
        }

        if ($configuration->hasExcludeGroups()) {
            $excludedGroups = $configuration->excludeGroups();
        } else {
            $excludedGroups = [];
        }

        return new DefaultTestFileSkipper(
            EventFacade::instance(),
            $index,
            new GroupPruner(
                $this->includedGroups($configuration),
                $excludedGroups,
            ),
            $nameFilterPruner,
        );
    }

    /**
     * The groups a test can be in for its test file to be worth loading.
     *
     * TestSuiteFilterProcessor selects by these same groups, but it adds a
     * filter of its own for --group, for --covers, for --uses, and for
     * --requires-php-extension: a test has to be selected by every one of the
     * options that were used. The pruner has them all in one list and asks only
     * whether a test is selected by any of them, so it keeps files that the
     * filters go on to take every test from.
     *
     * A value of --group that names several groups is one entry of that list
     * and keeps requiring all of them, which is what the filter for --group
     * requires as well. The list is therefore no less precise for that option
     * than the filter is, and still less precise than the filters are taken
     * together.
     *
     * That is the direction in which the index has to be wrong: leaving work
     * for the filters costs no more than the time it takes, while pruning a
     * file that has a test the filters would select would change which tests
     * are run.
     *
     * @return list<non-empty-string>
     */
    private function includedGroups(Configuration $configuration): array
    {
        $groups = [];

        if ($configuration->hasGroups()) {
            $groups = $configuration->groups();
        }

        if ($configuration->hasTestsCovering()) {
            foreach ($configuration->testsCovering() as $name) {
                $groups[] = Groups::virtualGroupForCovers($name);
            }
        }

        if ($configuration->hasTestsUsing()) {
            foreach ($configuration->testsUsing() as $name) {
                $groups[] = Groups::virtualGroupForUses($name);
            }
        }

        if ($configuration->hasTestsRequiringPhpExtension()) {
            foreach ($configuration->testsRequiringPhpExtension() as $name) {
                $groups[] = Groups::virtualGroupForRequiredPhpExtension($name);
            }
        }

        return $groups;
    }

    private function initializeTestRunHistory(Configuration $configuration): TestRunHistory
    {
        if ($configuration->recordTestRunHistory()) {
            $testRunHistory = new DefaultTestRunHistory($configuration->testRunHistoryFile());

            new TestRunHistoryHandler(
                $testRunHistory,
                EventFacade::instance(),
                $this->emitter,
                $this->testRunHistoryMayBePruned($configuration),
            );

            return $testRunHistory;
        }

        if ($configuration->executionOrderDefects() === TestSuiteSorter::ORDER_DEFECTS_FIRST) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                'Tests cannot be ordered by defects because recording of the test run history is disabled',
            );
        }

        if ($configuration->executionOrder() === TestSuiteSorter::ORDER_DURATION_ASCENDING ||
            $configuration->executionOrder() === TestSuiteSorter::ORDER_DURATION_DESCENDING) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                'Tests cannot be ordered by duration because recording of the test run history is disabled',
            );
        }

        return new NullTestRunHistory;
    }

    /**
     * Pruning drops all test run history entries that the current test run
     * did not touch, so it is only safe when the current test run executes
     * every test that exists: no test selection or filtering of any kind may
     * be configured.
     */
    private function testRunHistoryMayBePruned(Configuration $configuration): bool
    {
        if ($configuration->hasCliArguments() || $configuration->hasTestFilesFile()) {
            return false;
        }

        if ($configuration->hasFilter() || $configuration->hasExcludeFilter()) {
            return false;
        }

        if ($configuration->hasTestIdFilter() || $configuration->hasTestIdFilterFile()) {
            return false;
        }

        if ($configuration->hasGroups() || $configuration->hasExcludeGroups()) {
            return false;
        }

        if ($configuration->hasTestsCovering() || $configuration->hasTestsUsing() || $configuration->hasTestsRequiringPhpExtension()) {
            return false;
        }

        if ($configuration->includeTestSuites() !== [] || $configuration->excludeTestSuites() !== []) {
            return false;
        }

        // @codeCoverageIgnoreStart
        if ($configuration->hasDefaultTestSuite() && count($configuration->testSuite()) > 1) {
            return false;
        }
        // @codeCoverageIgnoreEnd

        return true;
    }

    private function configureBaseline(Configuration $configuration): ?BaselineGenerator
    {
        if ($configuration->hasGenerateBaseline()) {
            return new BaselineGenerator(
                EventFacade::instance(),
                $configuration->source(),
            );
        }

        if ($configuration->source()->useBaseline()) {
            $baselineFile = $configuration->source()->baseline();
            $baseline     = null;

            try {
                $baseline = (new Reader)->read($baselineFile);
            } catch (CannotLoadBaselineException $e) {
                $message = $e->getMessage();

                // @codeCoverageIgnoreStart
                if ($message === '') {
                    $message = 'Cannot load baseline';
                }
                // @codeCoverageIgnoreEnd

                $this->emitter->testRunnerTriggeredPhpunitWarning($message);
            }

            if ($baseline !== null) {
                ErrorHandler::instance()->useBaseline($baseline);
            }
        }

        return null;
    }

    private function checkPhpConfiguration(Configuration $configuration): void
    {
        if (!$configuration->warnWhenPhpIsNotConfiguredForDevelopment()) {
            return;
        }

        foreach ((new PhpConfigurationChecker)->check() as $result) {
            if ($result->isOk()) {
                continue;
            }

            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'PHP is not configured for development: %s should be %s, but is %s',
                    $result->name(),
                    $result->valueForConfiguration(),
                    $result->actualValue(),
                ),
            );
        }
    }

    private function printAbortMessage(Printer $printer, Configuration $configuration, ExtensionCapabilities $extensionCapabilities, string $message, bool $testsWereRun): void
    {
        if ($extensionCapabilities->replacesResultOutput() || $configuration->debug()) {
            $printer->print($message . PHP_EOL);

            return;
        }

        OutputFacade::printMessageBeforeResult($message, $testsWereRun);
    }

    /**
     * @codeCoverageIgnore
     */
    private function registerInterruptHandler(): void
    {
        if (!function_exists('pcntl_async_signals')) {
            return;
        }

        $pid = getmypid();

        pcntl_async_signals(true);

        pcntl_signal(SIGINT, static function () use ($pid): void
        {
            if (getmypid() !== $pid) {
                return;
            }

            // a second signal ends the test run at once
            if (TestResultFacade::wasInterrupted()) {
                ShutdownHandler::report(Status::Interrupted, 'Test execution was interrupted by a second signal and ended at once.', null);

                exit(ShellExitCodeCalculator::INTERRUPTED_EXIT);
            }

            TestResultFacade::interrupt();
        });
    }

    /**
     * From now on, and until ShutdownHandler::doNotReportPrematureEnd() is
     * called, a test run that does not reach its end is reported as such: the
     * PHP process ends although the test runner did not end it, the test
     * runner crashes, or a second signal ends the test run at once.
     *
     * What is passed here is what is known about the test run right now. It
     * changes while the test run makes progress, which is why this is called
     * more than once.
     *
     * @param string                 $message               how the end of the PHP process is described when code that the configuration names is loaded right now, an empty string otherwise
     * @param ?non-empty-string      $phase                 the phase of the test run when tests are not executed yet, when it is known
     * @param bool                   $hasResult             whether the test runner is prepared to run tests, and to collect their result
     * @param ?ExtensionCapabilities $extensionCapabilities null when the extensions are not loaded yet
     * @param ?Timer                 $timer                 the timer that is running while tests are executed, null before and after that
     * @param ?Duration              $duration              the time it took to execute the tests, null before they have been executed
     */
    private function reportTestRunThatDoesNotReachItsEndUsing(string $message, ?string $phase, bool $hasResult, Configuration $configuration, ?ExtensionCapabilities $extensionCapabilities, ?Timer $timer, ?Duration $duration, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger): void
    {
        ShutdownHandler::resetMessage();

        if ($message !== '') {
            ShutdownHandler::setMessage($message);
        }

        ShutdownHandler::reportPrematureEndUsing(
            /**
             * @param non-empty-string $message
             */
            function (Status $status, string $message, ?Throwable $throwable) use ($phase, $hasResult, $configuration, $extensionCapabilities, $timer, $duration, $invocation, $otrLogger, $jsonLogger): void
            {
                $this->reportTestRunThatDidNotReachItsEnd($status, $message, $throwable, $phase, $hasResult, $configuration, $extensionCapabilities, $timer, $duration, $invocation, $otrLogger, $jsonLogger);
            },
        );
    }

    /**
     * The test run has no result that can be printed, but it has a receipt:
     * what was run, and that it did not reach its end.
     *
     * This is called while PHP shuts down when the PHP process ends although
     * the test runner did not end it, and right before the test runner ends
     * the process when it crashed or when a second signal was received.
     *
     * @param non-empty-string  $message
     * @param ?Throwable        $throwable what made the test runner crash, when it crashed
     * @param ?non-empty-string $phase
     *
     * @codeCoverageIgnore
     */
    private function reportTestRunThatDidNotReachItsEnd(Status $status, string $message, ?Throwable $throwable, ?string $phase, bool $hasResult, Configuration $configuration, ?ExtensionCapabilities $extensionCapabilities, ?Timer $timer, ?Duration $duration, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger): void
    {
        // what was printed and not yet reported is printed before what is
        // printed here, and not after it when the process ends
        $output = '';
        $level  = ob_get_level();

        while ($level > 0) {
            $output = (string) @ob_get_clean() . $output;

            $previousLevel = $level;
            $level         = ob_get_level();

            if ($level >= $previousLevel) {
                break;
            }
        }

        $seconds = 0.0;

        if ($timer !== null) {
            $seconds = $timer->stop()->asSeconds();
        }

        if ($duration !== null) {
            $seconds = $duration->asSeconds();
        }

        $shellExitCode = Result::EXCEPTION;

        if ($status === Status::Crashed) {
            $shellExitCode = Result::CRASH;
        }

        if ($status === Status::Interrupted) {
            $shellExitCode = ShellExitCodeCalculator::INTERRUPTED_EXIT;
        }

        $result = null;

        if ($hasResult) {
            $result = TestResultFacade::result();
        }

        $outcome = (new OutcomeBuilder)->buildForTestRunThatDidNotReachItsEnd($status, $result, $shellExitCode, $seconds);

        $replacesResultOutput = false;

        if ($extensionCapabilities !== null) {
            $replacesResultOutput = $extensionCapabilities->replacesResultOutput();
        }

        // the runtime information, which begins with the version, is
        // printed right after the timer was started
        $versionWasPrinted = $timer !== null || $duration !== null;

        if ($configuration->outputIsJson()) {
            print $output;

            // the message is part of the result of the test run in JSON
            // format, which is a line of its own
            if ($output !== '' && !str_ends_with($output, "\n")) {
                print PHP_EOL;
            }
        } elseif (!$replacesResultOutput && $configuration->outputIsCompact()) {
            $text = trim($message);

            assert($text !== '');

            OutputFacade::printPrematureEnd($configuration, !$versionWasPrinted, $output, $text, $invocation, $outcome);
        } else {
            if (!$versionWasPrinted && $status === Status::EndedPrematurely) {
                print Version::getVersionString() . PHP_EOL . PHP_EOL;
            }

            print $output;

            if ($status === Status::Crashed) {
                // the message begins and ends with line breaks of its own
                print $message;
            } else {
                // the progress that was printed while the tests were
                // executed does not end with a line break
                if ($duration !== null || $status === Status::Interrupted) {
                    print PHP_EOL . PHP_EOL;
                }

                print $message . PHP_EOL;
            }
        }

        if ($otrLogger !== null) {
            $reason = $message;

            if ($throwable !== null) {
                $reason = 'An error occurred inside PHPUnit: ' . $throwable->getMessage();
            }

            $otrLogger->finishForTestRunThatDidNotReachItsEnd($outcome, $reason);
        }

        if ($jsonLogger === null) {
            return;
        }

        if ($status === Status::Crashed && $throwable !== null) {
            $jsonLogger->finishForTestRunThatCrashed($invocation, $outcome, $result, $throwable);

            return;
        }

        if ($status === Status::Interrupted && $result !== null) {
            $jsonLogger->finish($invocation, $outcome, $result);

            return;
        }

        $jsonLogger->finishForTestRunThatEndedPrematurely($invocation, $outcome, $result, $message, $phase);
    }

    private function exitWithCrashMessage(Throwable $t): never
    {
        $throwable = $t;
        $message   = $t->getMessage();

        if (trim($message) === '') {
            $message = '(no message)';
        }

        $text = sprintf(
            '%s%sAn error occurred inside PHPUnit.%s%sMessage:  %s',
            PHP_EOL,
            PHP_EOL,
            PHP_EOL,
            PHP_EOL,
            $message,
        );

        $label = 'Location';

        if ($t->getPrevious() !== null) {
            $t = $t->getPrevious();
        }

        do {
            $text .= sprintf(
                '%s%s: %s:%d%s%s%s%s',
                PHP_EOL,
                $label,
                $t->getFile(),
                $t->getLine(),
                PHP_EOL,
                PHP_EOL,
                $t->getTraceAsString(),
                PHP_EOL,
            );

            $label = 'Caused by';
        } while (($t = $t->getPrevious()) !== null);

        // a test run that crashes has a receipt as well, unless the test
        // runner crashes before it knows what is run or after the receipt
        // was written
        if (!ShutdownHandler::report(Status::Crashed, $text, $throwable)) {
            print $text;
        }

        exit(Result::CRASH);
    }

    private function exitWithErrorMessage(string $message): never
    {
        // the test runner ends the process itself
        ShutdownHandler::doNotReportPrematureEnd();

        print Version::getVersionString() . PHP_EOL . PHP_EOL . $message . PHP_EOL;

        exit(Result::EXCEPTION);
    }

    /**
     * A cache directory that is configured has to be usable. The commands
     * that list what the test suite contains do not write to it, unless
     * they are asked to cache the test index.
     */
    private function writesToCacheDirectory(Configuration $configuration, CliConfiguration $cliConfiguration): bool
    {
        if (!$configuration->hasCacheDirectory()) {
            return false;
        }

        if ($configuration->cacheTestIndex()) {
            return true;
        }

        return !$cliConfiguration->listSuites() &&
               !$cliConfiguration->listGroups() &&
               !$cliConfiguration->listTestIds() &&
               !$cliConfiguration->listTests() &&
               !$cliConfiguration->hasListTestsXml() &&
               !$cliConfiguration->listTestFiles();
    }

    /**
     * A test run is not started when the test run history, the test index,
     * or the cache of the static analysis for code coverage cannot be written
     * to where the configuration says they have to be written to.
     */
    private function exitWhenCacheDirectoryCannotBeUsed(Configuration $configuration, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger): void
    {
        $directory = $configuration->cacheDirectory();

        if (!Filesystem::createDirectory($directory)) {
            $this->exitBecauseTestRunCannotBeStarted(
                sprintf(
                    'Cache directory "%s" cannot be created',
                    $directory,
                ),
                Result::EXCEPTION,
                true,
                $configuration,
                null,
                $invocation,
                $otrLogger,
                $jsonLogger,
                null,
            );
        }

        if (!Filesystem::isWritableDirectory($directory)) {
            $this->exitBecauseTestRunCannotBeStarted(
                sprintf(
                    'Cache directory "%s" cannot be written to',
                    $directory,
                ),
                Result::EXCEPTION,
                true,
                $configuration,
                null,
                $invocation,
                $otrLogger,
                $jsonLogger,
                null,
            );
        }
    }

    /**
     * The compact output ends with the receipt of the test run, unless
     * something else is printed in its place.
     *
     * @param ?ExtensionCapabilities $extensionCapabilities null when the extensions are not loaded yet
     */
    private function receiptIsPrinted(Configuration $configuration, ?ExtensionCapabilities $extensionCapabilities): bool
    {
        if (!$configuration->outputIsCompact() || $configuration->outputIsJson() || $configuration->debug()) {
            return false;
        }

        if ($extensionCapabilities === null) {
            return true;
        }

        return !$extensionCapabilities->replacesResultOutput();
    }

    /**
     * A test run that is not started has no result. It has a receipt: what
     * was to be run, and that no test was run.
     *
     * @param ?ExtensionCapabilities $extensionCapabilities null when the extensions are not loaded yet
     * @param ?non-empty-string      $phase
     */
    private function exitBecauseTestRunCannotBeStarted(string $message, int $shellExitCode, bool $printVersion, Configuration $configuration, ?ExtensionCapabilities $extensionCapabilities, Invocation $invocation, ?OtrXmlLogger $otrLogger, ?JsonLogger $jsonLogger, ?string $phase): never
    {
        // the test runner ends the process itself
        ShutdownHandler::doNotReportPrematureEnd();

        $outcome = (new OutcomeBuilder)->buildForTestRunThatWasNotStarted($shellExitCode);

        if ($this->receiptIsPrinted($configuration, $extensionCapabilities)) {
            OutputFacade::printTestRunThatWasNotStarted(
                $configuration,
                trim($message),
                $invocation,
                $outcome,
            );
        } elseif (!$configuration->outputIsJson()) {
            // the message is part of the result of the test run in JSON
            // format, which is the only output when it was asked for with
            // --json
            if ($printVersion) {
                print Version::getVersionString() . PHP_EOL . PHP_EOL;
            }

            print $message . PHP_EOL;
        }

        // the logfile was opened, and its first part was written, before it
        // was known that the test run is not started: it is a complete
        // document only when its second part is written as well
        if ($otrLogger !== null) {
            $otrLogger->finishForTestRunThatWasNotStarted($outcome, trim($message));
        }

        // the subscribers of extensions are only notified when the
        // extensions were loaded before it was known that the test run is
        // not started: an event that is emitted before that is not delivered
        $this->emitter->applicationFinished($outcome);

        if ($jsonLogger !== null) {
            $jsonLogger->finishForTestRunThatWasNotStarted(
                $invocation,
                $outcome,
                $message,
                $phase,
            );
        }

        exit($shellExitCode);
    }

    /**
     * @return list<PhptTestCase|TestCase>
     */
    private function filteredTests(Configuration $configuration, TestSuite $suite): array
    {
        new TestSuiteFilterProcessor($this->emitter)->process($configuration, $suite);

        return $suite->collect();
    }

    private function configureDeprecationTriggers(Configuration $configuration): void
    {
        $deprecationTriggers = [
            'functions' => [],
            'methods'   => [],
        ];

        $ignoreUndefinedTriggers = $configuration->source()->deprecationTriggers()['ignoreUndefinedTriggers'] ?? false;

        foreach ($configuration->source()->deprecationTriggers()['functions'] as $function) {
            if (!function_exists($function)) {
                if (!$ignoreUndefinedTriggers) {
                    $this->emitter->testRunnerTriggeredPhpunitWarning(
                        sprintf(
                            'Function %s cannot be configured as a deprecation trigger because it is not declared',
                            $function,
                        ),
                    );
                }

                continue;
            }

            $deprecationTriggers['functions'][] = $function;
        }

        foreach ($configuration->source()->deprecationTriggers()['methods'] as $method) {
            $parts = explode('::', $method, 2);

            if (count($parts) !== 2) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        '%s cannot be configured as a deprecation trigger because it is not in ClassName::methodName format',
                        $method,
                    ),
                );

                continue;
            }

            [$className, $methodName] = $parts;

            if ($methodName === '' || !class_exists($className) || !method_exists($className, $methodName)) {
                if (!$ignoreUndefinedTriggers) {
                    $this->emitter->testRunnerTriggeredPhpunitWarning(
                        sprintf(
                            'Method %s::%s cannot be configured as a deprecation trigger because it is not declared',
                            $className,
                            $methodName,
                        ),
                    );
                }

                continue;
            }

            $deprecationTriggers['methods'][] = [
                'className'  => $className,
                'methodName' => $methodName,
            ];
        }

        if ($deprecationTriggers !== ['functions' => [], 'methods' => []]) {
            ErrorHandler::instance()->useDeprecationTriggers($deprecationTriggers);
        }
    }

    private function configureIssueTriggerResolvers(Configuration $configuration): void
    {
        $classNames = $configuration->source()->issueTriggerResolvers();

        foreach (array_reverse($classNames) as $className) {
            if (!class_exists($className)) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Class %s cannot be used as an issue trigger resolver because it does not exist',
                        $className,
                    ),
                );

                continue;
            }

            $resolver = new $className;

            if (!$resolver instanceof Resolver) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Class %s cannot be used as an issue trigger resolver because it does not implement %s',
                        $className,
                        Resolver::class,
                    ),
                );

                continue;
            }

            ErrorHandler::instance()->addIssueTriggerResolver($resolver);
        }
    }

    private function configureDeprecationFilters(Configuration $configuration): void
    {
        foreach ($configuration->source()->deprecationFilters() as $className) {
            if (!class_exists($className)) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Class %s cannot be used as a deprecation filter because it does not exist',
                        $className,
                    ),
                );

                continue;
            }

            $filter = new $className;

            if (!$filter instanceof DeprecationFilter) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Class %s cannot be used as a deprecation filter because it does not implement %s',
                        $className,
                        DeprecationFilter::class,
                    ),
                );

                continue;
            }

            ErrorHandler::instance()->addDeprecationFilter($filter);
        }
    }

    private function preload(): void
    {
        if (!defined('PHPUNIT_COMPOSER_INSTALL')) {
            return;
        }

        $composerInstall = PHPUNIT_COMPOSER_INSTALL;

        // @codeCoverageIgnoreStart
        if (!is_string($composerInstall)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        $classMapFile = dirname($composerInstall) . '/composer/autoload_classmap.php';

        // @codeCoverageIgnoreStart
        if (!is_file($classMapFile)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        $classMap = require $classMapFile;

        // @codeCoverageIgnoreStart
        if (!is_array($classMap)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        $excludeList = new ExcludeList(true);

        foreach ($classMap as $codeUnitName => $sourceCodeFile) {
            // @codeCoverageIgnoreStart
            if (!is_string($codeUnitName) || !is_string($sourceCodeFile)) {
                continue;
            }
            // @codeCoverageIgnoreEnd

            if (!str_starts_with($codeUnitName, 'PHPUnit\\') &&
                !str_starts_with($codeUnitName, 'SebastianBergmann\\')) {
                continue;
            }

            $sourceCodeFile = realpath($sourceCodeFile);

            if ($sourceCodeFile === false) {
                continue;
            }

            // only preload code that belongs to PHPUnit or one of its dependencies
            if (!$excludeList->isExcluded($sourceCodeFile)) {
                continue;
            }

            require_once $sourceCodeFile;
        }
    }
}
