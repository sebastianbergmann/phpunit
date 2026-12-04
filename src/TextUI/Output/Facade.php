<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output;

use const PHP_EOL;
use const PHP_VERSION;
use function assert;
use function sprintf;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Logging\TeamCity\TeamCityLogger;
use PHPUnit\Logging\TestDox\TestResultCollection;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\Extension\ExtensionCapabilities;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\Runner\Version;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\CannotOpenSocketException;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\InvalidSocketException;
use PHPUnit\TextUI\Output\Compact\PrematureEndPrinter as CompactPrematureEndPrinter;
use PHPUnit\TextUI\Output\Compact\ProgressPrinter\ProgressPrinter as CompactProgressPrinter;
use PHPUnit\TextUI\Output\Compact\ReceiptPrinter as CompactReceiptPrinter;
use PHPUnit\TextUI\Output\Compact\ResultPrinter as CompactResultPrinter;
use PHPUnit\TextUI\Output\Default\ProgressPrinter\ProgressPrinter as DefaultProgressPrinter;
use PHPUnit\TextUI\Output\Default\ResultPrinter as DefaultResultPrinter;
use PHPUnit\TextUI\Output\Default\UnexpectedOutputPrinter;
use PHPUnit\TextUI\Output\TestDox\ResultPrinter as TestDoxResultPrinter;
use SebastianBergmann\Timer\Duration;
use SebastianBergmann\Timer\ResourceUsageFormatter;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Facade
{
    private static ?Printer $printer                           = null;
    private static ?CompactResultPrinter $compactResultPrinter = null;
    private static ?DefaultResultPrinter $defaultResultPrinter = null;
    private static ?TestDoxResultPrinter $testDoxResultPrinter = null;
    private static ?SummaryPrinter $summaryPrinter             = null;
    private static bool $defaultProgressPrinter                = false;

    /**
     * The working directory is the one that the receipt of the test run
     * names: the compact output prints the path of a file inside of it
     * relative to it.
     */
    public static function init(Configuration $configuration, ExtensionCapabilities $extensionCapabilities, string $workingDirectory): Printer
    {
        self::createPrinter($configuration);

        $printer = self::$printer;

        assert($printer !== null);

        if ($configuration->debug()) {
            return $printer;
        }

        // the result of the test run in JSON format is the only output
        if ($configuration->outputIsJson()) {
            return $printer;
        }

        if ($configuration->outputIsCompact()) {
            $detailsLimit = self::detailsLimit($configuration);

            self::$compactResultPrinter = new CompactResultPrinter(
                $printer,
                $configuration->displayDetailsOnIncompleteTests() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnSkippedTests() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerDeprecations() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerErrors() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerNotices() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerWarnings() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnPhpunitDeprecations() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnPhpunitNotices() || $configuration->displayDetailsOnAllIssues(),
                $configuration->triggeringTestsLimit(),
                $configuration->displayPropertyStatistics(),
                $detailsLimit,
                $workingDirectory,
            );

            if (!$extensionCapabilities->replacesProgressOutput()) {
                new CompactProgressPrinter(
                    $printer,
                    EventFacade::instance(),
                    !$configuration->disallowTestOutput(),
                    $detailsLimit,
                    $workingDirectory,
                );
            }
        } else {
            self::createUnexpectedOutputPrinter();

            if (!$extensionCapabilities->replacesProgressOutput()) {
                self::createProgressPrinter($configuration);
            }

            self::createResultPrinter($configuration);
            self::createSummaryPrinter($configuration);

            if ($configuration->outputIsTeamCity()) {
                new TeamCityLogger(
                    DefaultPrinter::standardOutput(),
                    EventFacade::instance(),
                );
            }
        }

        assert(self::$printer !== null);

        return self::$printer;
    }

    /**
     * Prints a message about how the test run ended before the result of the
     * test run is printed.
     *
     * The default progress output does not end its last line, and the result
     * is printed after an empty line that follows it. When there is no such
     * progress output, also because no test was run, the message has to be
     * followed by the empty line that separates it from the result.
     */
    public static function printMessageBeforeResult(string $message, bool $testsWereRun): void
    {
        assert(self::$printer !== null);

        if (self::$defaultProgressPrinter && $testsWereRun) {
            self::$printer->print(PHP_EOL . PHP_EOL . $message);

            return;
        }

        self::$printer->print($message . PHP_EOL . PHP_EOL);
    }

    /**
     * @param ?array<class-string, TestResultCollection> $testDoxResult
     */
    public static function printResult(TestResult $result, ?array $testDoxResult, Duration $duration, bool $stackTraceForDeprecations, Status $status): void
    {
        assert(self::$printer !== null);

        if (self::$compactResultPrinter !== null) {
            self::$compactResultPrinter->print($result, $status);

            return;
        }

        if ($result->numberOfTestsRun() > 0) {
            if (self::$defaultProgressPrinter) {
                self::$printer->print(PHP_EOL . PHP_EOL);
            }

            self::$printer->print((new ResourceUsageFormatter)->resourceUsage($duration) . PHP_EOL . PHP_EOL);
        }

        if (self::$testDoxResultPrinter !== null && $testDoxResult !== null) {
            self::$testDoxResultPrinter->print($result, $testDoxResult);
        }

        if (self::$defaultResultPrinter !== null) {
            self::$defaultResultPrinter->print($result, $stackTraceForDeprecations);
        }

        if (self::$summaryPrinter !== null) {
            self::$summaryPrinter->print($result, $status);
        }
    }

    /**
     * A test run that did not reach its end, because the PHP process ended, the
     * test runner crashed, or a second signal ended it at once, has no result
     * that can be printed. The compact output prints what is known about it as
     * records, followed by the receipt of the test run.
     *
     * This also works before init() was called: the PHP process can end while
     * the bootstrap script is loaded.
     *
     * @param bool             $printVersions whether the versions of PHPUnit and PHP, which the output begins with, are not printed yet
     * @param string           $output        what was printed and not yet reported when the test run ended
     * @param non-empty-string $message
     *
     * @return bool false when the output is not the compact output and nothing was printed
     *
     * @codeCoverageIgnore This is called while PHP shuts down, after code coverage data was collected; it is covered by end-to-end tests
     */
    public static function printPrematureEnd(Configuration $configuration, bool $printVersions, string $output, string $message, Invocation $invocation, Outcome $outcome): bool
    {
        if (!$configuration->outputIsCompact()) {
            return false;
        }

        $printer = self::printerForRecords($configuration);

        if ($printVersions) {
            self::printVersions($printer);
        }

        $type = 'ENDED PREMATURELY';

        if ($outcome->status() === Status::Crashed) {
            $type = 'CRASHED';
        }

        if ($outcome->status() === Status::Interrupted) {
            $type = 'INTERRUPTED';
        }

        new CompactPrematureEndPrinter($printer, self::detailsLimit($configuration))->print($type, $output, $message);
        new CompactReceiptPrinter($printer)->print($invocation, $outcome);

        return true;
    }

    /**
     * A test run that the test runner did not start has no result that can be
     * printed either. The compact output prints why it was not started as a
     * record, followed by the receipt of the test run.
     *
     * The records follow the versions of PHPUnit and PHP, as they do when
     * tests are run: the receipt does not repeat them.
     *
     * This also works before init() was called: whether the cache directory
     * can be used is checked, and the bootstrap script is loaded, before that.
     */
    public static function printTestRunThatWasNotStarted(Configuration $configuration, string $message, Invocation $invocation, Outcome $outcome): void
    {
        $printer = self::printerForRecords($configuration);

        self::printVersions($printer);

        new CompactPrematureEndPrinter($printer, self::detailsLimit($configuration))->print('NOT STARTED', '', $message);
        new CompactReceiptPrinter($printer)->print($invocation, $outcome);
    }

    /**
     * The receipt of the test run is part of the compact output, of which it is
     * the last record.
     */
    public static function printReceipt(Invocation $invocation, Outcome $outcome): void
    {
        if (self::$compactResultPrinter === null) {
            return;
        }

        assert(self::$printer !== null);

        new CompactReceiptPrinter(self::$printer)->print($invocation, $outcome);
    }

    /**
     * @throws CannotOpenSocketException
     * @throws DirectoryDoesNotExistException
     * @throws InvalidSocketException
     */
    public static function printerFor(string $target): Printer
    {
        if ($target === 'php://stdout') {
            if (self::$printer !== null && !self::$printer instanceof NullPrinter) {
                return self::$printer;
            }

            return DefaultPrinter::standardOutput();
        }

        return DefaultPrinter::from($target);
    }

    private static function createPrinter(Configuration $configuration): void
    {
        if ($configuration->outputIsJson()) {
            self::$printer = new NullPrinter;

            return;
        }

        $printerNeeded = false;

        if ($configuration->debug()) {
            $printerNeeded = true;
        }

        if ($configuration->outputIsCompact()) {
            $printerNeeded = true;
        }

        if ($configuration->outputIsTeamCity()) {
            $printerNeeded = true;
        }

        if ($configuration->outputIsTestDox()) {
            $printerNeeded = true;
        }

        if (!$configuration->noOutput() && !$configuration->noProgress()) {
            $printerNeeded = true;
        }

        if (!$configuration->noOutput() && !$configuration->noResults()) {
            $printerNeeded = true;
        }

        if ($printerNeeded) {
            if ($configuration->outputToStandardErrorStream()) {
                self::$printer = DefaultPrinter::standardError();

                return;
            }

            self::$printer = DefaultPrinter::standardOutput();

            return;
        }

        self::$printer = new NullPrinter;
    }

    private static function createProgressPrinter(Configuration $configuration): void
    {
        assert(self::$printer !== null);

        if (!self::useDefaultProgressPrinter($configuration)) {
            return;
        }

        new DefaultProgressPrinter(
            self::$printer,
            EventFacade::instance(),
            $configuration->colors(),
            $configuration->columns(),
            $configuration->source(),
        );

        self::$defaultProgressPrinter = true;
    }

    private static function useDefaultProgressPrinter(Configuration $configuration): bool
    {
        if ($configuration->noOutput()) {
            return false;
        }

        if ($configuration->noProgress()) {
            return false;
        }

        if ($configuration->outputIsTeamCity()) {
            return false;
        }

        return true;
    }

    private static function createResultPrinter(Configuration $configuration): void
    {
        assert(self::$printer !== null);

        if ($configuration->outputIsTestDox()) {
            self::$defaultResultPrinter = new DefaultResultPrinter(
                self::$printer,
                $configuration->displayDetailsOnPhpunitDeprecations() || $configuration->displayDetailsOnAllIssues(),
                true,
                $configuration->displayDetailsOnPhpunitNotices() || $configuration->displayDetailsOnAllIssues(),
                true,
                false,
                false,
                true,
                false,
                false,
                $configuration->displayDetailsOnTestsThatTriggerDeprecations() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerErrors() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerNotices() || $configuration->displayDetailsOnAllIssues(),
                $configuration->displayDetailsOnTestsThatTriggerWarnings() || $configuration->displayDetailsOnAllIssues(),
                $configuration->reverseDefectList(),
                $configuration->triggeringTestsLimit(),
                $configuration->displayPropertyStatistics(),
            );
        }

        if ($configuration->outputIsTestDox()) {
            self::$testDoxResultPrinter = new TestDoxResultPrinter(
                self::$printer,
                $configuration->colors(),
                $configuration->columns(),
                $configuration->testDoxOutputWithSummary(),
            );
        }

        if ($configuration->noOutput() || $configuration->noResults()) {
            return;
        }

        if (self::$defaultResultPrinter !== null) {
            return;
        }

        self::$defaultResultPrinter = new DefaultResultPrinter(
            self::$printer,
            $configuration->displayDetailsOnPhpunitDeprecations() || $configuration->displayDetailsOnAllIssues(),
            true,
            $configuration->displayDetailsOnPhpunitNotices() || $configuration->displayDetailsOnAllIssues(),
            true,
            true,
            true,
            true,
            $configuration->displayDetailsOnIncompleteTests() || $configuration->displayDetailsOnAllIssues(),
            $configuration->displayDetailsOnSkippedTests() || $configuration->displayDetailsOnAllIssues(),
            $configuration->displayDetailsOnTestsThatTriggerDeprecations() || $configuration->displayDetailsOnAllIssues(),
            $configuration->displayDetailsOnTestsThatTriggerErrors() || $configuration->displayDetailsOnAllIssues(),
            $configuration->displayDetailsOnTestsThatTriggerNotices() || $configuration->displayDetailsOnAllIssues(),
            $configuration->displayDetailsOnTestsThatTriggerWarnings() || $configuration->displayDetailsOnAllIssues(),
            $configuration->reverseDefectList(),
            $configuration->triggeringTestsLimit(),
            $configuration->displayPropertyStatistics(),
        );
    }

    private static function createSummaryPrinter(Configuration $configuration): void
    {
        assert(self::$printer !== null);

        if (($configuration->noOutput() || $configuration->noResults()) &&
            !($configuration->outputIsTeamCity() || $configuration->outputIsTestDox())) {
            return;
        }

        self::$summaryPrinter = new SummaryPrinter(
            self::$printer,
            $configuration->colors(),
        );
    }

    private static function createUnexpectedOutputPrinter(): void
    {
        assert(self::$printer !== null);

        new UnexpectedOutputPrinter(self::$printer, EventFacade::instance());
    }

    /**
     * What the output begins with when tests are run, as far as it is known
     * before they are: the versions of PHPUnit and PHP. The receipt of the
     * test run does not repeat them.
     */
    private static function printVersions(Printer $printer): void
    {
        $printer->print(
            Version::getVersionString() . PHP_EOL . PHP_EOL .
            sprintf("%-15s%s\n", 'Runtime:', 'PHP ' . PHP_VERSION),
        );
    }

    /**
     * The printer that init() created, or one for the stream that init()
     * would have created it for.
     */
    private static function printerForRecords(Configuration $configuration): Printer
    {
        if (self::$printer !== null) {
            return self::$printer;
        }

        if ($configuration->outputToStandardErrorStream()) {
            return DefaultPrinter::standardError();
        }

        return DefaultPrinter::standardOutput();
    }

    private static function detailsLimit(Configuration $configuration): ?DetailsLimit
    {
        if (!$configuration->hasDetailsLimit()) {
            return null;
        }

        return new DetailsLimit($configuration->detailsLimit());
    }
}
