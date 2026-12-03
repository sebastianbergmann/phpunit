<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output\Compact;

use const PHP_EOL;
use function assert;
use function implode;
use function ksort;
use function rtrim;
use function sprintf;
use function trim;
use function usort;
use PHPUnit\Event\Test\PhpunitDeprecationTriggered;
use PHPUnit\Event\Test\PhpunitErrorTriggered;
use PHPUnit\Event\Test\PhpunitNoticeTriggered;
use PHPUnit\Event\Test\PhpunitWarningTriggered;
use PHPUnit\Event\TestRunner\DeprecationTriggered;
use PHPUnit\Event\TestRunner\ErrorTriggered;
use PHPUnit\Event\TestRunner\NoticeTriggered;
use PHPUnit\Event\TestRunner\PhpDeprecationTriggered;
use PHPUnit\Event\TestRunner\PhpNoticeTriggered;
use PHPUnit\Event\TestRunner\PhpWarningTriggered;
use PHPUnit\Event\TestRunner\WarningTriggered;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\TestRunner\TestResult\Issues\Issue;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\TextUI\Output\TriggeringTestsSummary;
use PHPUnit\Util\PropertyCheckedToStringMapper;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class ResultPrinter
{
    private Printer $printer;
    private Renderer $renderer;
    private bool $displayDetailsOnIncompleteTests;
    private bool $displayDetailsOnSkippedTests;
    private bool $displayDetailsOnTestsThatTriggerDeprecations;
    private bool $displayDetailsOnTestsThatTriggerErrors;
    private bool $displayDetailsOnTestsThatTriggerNotices;
    private bool $displayDetailsOnTestsThatTriggerWarnings;
    private bool $displayDetailsOnPhpunitDeprecations;
    private bool $displayDetailsOnPhpunitNotices;
    private bool $displayPropertyStatistics;

    /**
     * @var non-negative-int
     */
    private int $triggeringTestsLimit;

    /**
     * @param non-negative-int $triggeringTestsLimit
     */
    public function __construct(Printer $printer, bool $displayDetailsOnIncompleteTests, bool $displayDetailsOnSkippedTests, bool $displayDetailsOnTestsThatTriggerDeprecations, bool $displayDetailsOnTestsThatTriggerErrors, bool $displayDetailsOnTestsThatTriggerNotices, bool $displayDetailsOnTestsThatTriggerWarnings, bool $displayDetailsOnPhpunitDeprecations, bool $displayDetailsOnPhpunitNotices, int $triggeringTestsLimit, bool $displayPropertyStatistics, ?DetailsLimit $detailsLimit, string $workingDirectory)
    {
        $this->printer                                      = $printer;
        $this->renderer                                     = new Renderer($printer, $detailsLimit, $workingDirectory);
        $this->displayDetailsOnIncompleteTests              = $displayDetailsOnIncompleteTests;
        $this->displayDetailsOnSkippedTests                 = $displayDetailsOnSkippedTests;
        $this->displayDetailsOnTestsThatTriggerDeprecations = $displayDetailsOnTestsThatTriggerDeprecations;
        $this->displayDetailsOnTestsThatTriggerErrors       = $displayDetailsOnTestsThatTriggerErrors;
        $this->displayDetailsOnTestsThatTriggerNotices      = $displayDetailsOnTestsThatTriggerNotices;
        $this->displayDetailsOnTestsThatTriggerWarnings     = $displayDetailsOnTestsThatTriggerWarnings;
        $this->displayDetailsOnPhpunitDeprecations          = $displayDetailsOnPhpunitDeprecations;
        $this->displayDetailsOnPhpunitNotices               = $displayDetailsOnPhpunitNotices;
        $this->triggeringTestsLimit                         = $triggeringTestsLimit;
        $this->displayPropertyStatistics                    = $displayPropertyStatistics;
    }

    /**
     * @param Status $status how the test run ended
     */
    public function print(TestResult $result, Status $status): void
    {
        if ($result->numberOfTestsRun() === 0) {
            $this->printer->print('No tests executed!' . PHP_EOL);
        } else {
            $this->printSummaryLine($result, $status);
        }

        $this->printInterruption($status);
        $this->printTimeLimitExceeded($result);
        $this->printPhpunitErrors($result);
        $this->printTestRunnerWarnings($result);

        if ($this->displayDetailsOnPhpunitDeprecations) {
            $this->printTestRunnerDeprecations($result);
        }

        if ($this->displayDetailsOnPhpunitNotices) {
            $this->printTestRunnerNotices($result);
        }

        $this->printPhpunitWarnings($result);

        if ($this->displayDetailsOnPhpunitDeprecations) {
            $this->printPhpunitDeprecations($result);
        }

        if ($this->displayDetailsOnPhpunitNotices) {
            $this->printPhpunitNotices($result);
        }

        if ($this->displayDetailsOnTestsThatTriggerDeprecations) {
            $this->printDeprecations($result);
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssuePhpDeprecationEvents(), 'PHP DEPRECATION');
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssueDeprecationEvents(), 'DEPRECATION');
        }

        if ($this->displayDetailsOnTestsThatTriggerWarnings) {
            $this->printWarnings($result);
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssuePhpWarningEvents(), 'PHP WARNING');
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssueWarningEvents(), 'WARNING');
        }

        if ($this->displayDetailsOnTestsThatTriggerNotices) {
            $this->printNotices($result);
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssuePhpNoticeEvents(), 'PHP NOTICE');
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssueNoticeEvents(), 'NOTICE');
        }

        if ($this->displayDetailsOnTestsThatTriggerErrors) {
            $this->printTestTriggeredErrors($result);
            $this->printIssuesTriggeredOutsideOfTests($result->testRunnerTriggeredIssueErrorEvents(), 'ERROR');
        }

        $this->printRiskyTests($result);

        if ($this->displayDetailsOnIncompleteTests) {
            $this->printIncompleteTests($result);
        }

        if ($this->displayDetailsOnSkippedTests) {
            $this->printSkippedTests($result);
        }

        if ($this->displayPropertyStatistics) {
            $this->printPropertyStatistics($result);
        }
    }

    private function printSummaryLine(TestResult $result, Status $status): void
    {
        $counts = [];

        $counts[] = sprintf(
            '%d test%s',
            $result->numberOfTestsRun(),
            $result->numberOfTestsRun() === 1 ? '' : 's',
        );

        $counts[] = sprintf(
            '%d assertion%s',
            $result->numberOfAssertions(),
            $result->numberOfAssertions() === 1 ? '' : 's',
        );

        if ($result->numberOfErrors() > 0) {
            $counts[] = sprintf('%d error%s', $result->numberOfErrors(), $result->numberOfErrors() === 1 ? '' : 's');
        }

        if ($result->numberOfTestFailedEvents() > 0) {
            $counts[] = sprintf('%d failure%s', $result->numberOfTestFailedEvents(), $result->numberOfTestFailedEvents() === 1 ? '' : 's');
        }

        if ($result->numberOfPhpOrUserDeprecations() > 0) {
            $counts[] = sprintf('%d deprecation%s', $result->numberOfPhpOrUserDeprecations(), $result->numberOfPhpOrUserDeprecations() === 1 ? '' : 's');
        }

        if ($result->numberOfPhpunitDeprecations() > 0) {
            $counts[] = sprintf('%d PHPUnit deprecation%s', $result->numberOfPhpunitDeprecations(), $result->numberOfPhpunitDeprecations() === 1 ? '' : 's');
        }

        if ($result->numberOfWarnings() > 0) {
            $counts[] = sprintf('%d warning%s', $result->numberOfWarnings(), $result->numberOfWarnings() === 1 ? '' : 's');
        }

        if ($result->numberOfPhpunitWarnings() > 0) {
            $counts[] = sprintf('%d PHPUnit warning%s', $result->numberOfPhpunitWarnings(), $result->numberOfPhpunitWarnings() === 1 ? '' : 's');
        }

        if ($result->numberOfNotices() > 0) {
            $counts[] = sprintf('%d notice%s', $result->numberOfNotices(), $result->numberOfNotices() === 1 ? '' : 's');
        }

        if ($result->numberOfPhpunitNotices() > 0) {
            $counts[] = sprintf('%d PHPUnit notice%s', $result->numberOfPhpunitNotices(), $result->numberOfPhpunitNotices() === 1 ? '' : 's');
        }

        $skipped = $result->numberOfTestSkippedByTestSuiteSkippedEvents() + $result->numberOfTestSkippedEvents();

        if ($skipped > 0) {
            $counts[] = sprintf('%d skipped', $skipped);
        }

        if ($result->numberOfTestMarkedIncompleteEvents() > 0) {
            $counts[] = sprintf('%d incomplete', $result->numberOfTestMarkedIncompleteEvents());
        }

        if ($result->numberOfTestsWithTestConsideredRiskyEvents() > 0) {
            $counts[] = sprintf('%d risky', $result->numberOfTestsWithTestConsideredRiskyEvents());
        }

        $countString = implode(', ', $counts);

        if ($result->wasSuccessful()) {
            $this->printer->print(sprintf('%s (%s)' . PHP_EOL, $this->summaryOfSuccessfulResult($status), $countString));
        } elseif ($result->hasTestErroredEvents() || $result->hasTestTriggeredPhpunitErrorEvents()) {
            $this->printer->print(sprintf('ERRORS (%s)' . PHP_EOL, $countString));
        } else {
            $this->printer->print(sprintf('FAILURES (%s)' . PHP_EOL, $countString));
        }
    }

    /**
     * "OK" says that the tests that were selected were run and that none of
     * them failed or errored. It is not what the summary line begins with
     * when the test run was cut short: the tests that were run until then
     * say nothing about the tests that were not run.
     *
     * @return non-empty-string
     */
    private function summaryOfSuccessfulResult(Status $status): string
    {
        if ($status === Status::Stopped) {
            return 'STOPPED';
        }

        if ($status === Status::Interrupted) {
            return 'INTERRUPTED';
        }

        if ($status === Status::TimeLimitExceeded) {
            return 'TIME LIMIT EXCEEDED';
        }

        if ($status === Status::NotStarted) {
            return 'NOT STARTED';
        }

        if ($status === Status::EndedPrematurely) {
            return 'ENDED PREMATURELY';
        }

        return 'OK';
    }

    private function printInterruption(Status $status): void
    {
        if ($status !== Status::Interrupted) {
            return;
        }

        $this->printer->print(PHP_EOL . '--- INTERRUPTED' . PHP_EOL);

        $this->renderer->printBody('Test execution was interrupted by a signal.');
    }

    private function printDeprecations(TestResult $result): void
    {
        $this->printIssueList('DEPRECATION', $result->phpDeprecations());
        $this->printIssueList('DEPRECATION', $result->deprecations());
    }

    private function printWarnings(TestResult $result): void
    {
        $this->printIssueList('WARNING', $result->phpWarnings());
        $this->printIssueList('WARNING', $result->warnings());
    }

    private function printNotices(TestResult $result): void
    {
        $this->printIssueList('NOTICE', $result->phpNotices());
        $this->printIssueList('NOTICE', $result->notices());
    }

    private function printTestTriggeredErrors(TestResult $result): void
    {
        $this->printIssueList('ERROR', $result->errors());
    }

    private function printPhpunitErrors(TestResult $result): void
    {
        if (!$result->hasTestTriggeredPhpunitErrorEvents()) {
            return;
        }

        foreach ($result->testTriggeredPhpunitErrorEvents() as $events) {
            assert(isset($events[0]));

            $this->renderer->printHeader('PHPUNIT ERROR', $this->renderer->nameOfTest($events[0]->test()));

            foreach ($events as $event) {
                assert($event instanceof PhpunitErrorTriggered);

                $this->renderer->printBody(trim($event->message()));
            }
        }
    }

    private function printPhpunitWarnings(TestResult $result): void
    {
        if (!$result->hasTestTriggeredPhpunitWarningEvents()) {
            return;
        }

        foreach ($result->testTriggeredPhpunitWarningEvents() as $events) {
            assert(isset($events[0]));

            $this->renderer->printHeader('PHPUNIT WARNING', $this->renderer->nameOfTest($events[0]->test()));

            foreach ($events as $event) {
                assert($event instanceof PhpunitWarningTriggered);

                $this->renderer->printBody(trim($event->message()));
            }
        }
    }

    private function printPhpunitDeprecations(TestResult $result): void
    {
        if (!$result->hasTestTriggeredPhpunitDeprecationEvents()) {
            return;
        }

        foreach ($result->testTriggeredPhpunitDeprecationEvents() as $events) {
            assert(isset($events[0]));

            $this->renderer->printHeader('PHPUNIT DEPRECATION', $this->renderer->nameOfTest($events[0]->test()));

            foreach ($events as $event) {
                assert($event instanceof PhpunitDeprecationTriggered);

                $this->renderer->printBody(trim($event->message()));
            }
        }
    }

    private function printPhpunitNotices(TestResult $result): void
    {
        if (!$result->hasTestTriggeredPhpunitNoticeEvents()) {
            return;
        }

        foreach ($result->testTriggeredPhpunitNoticeEvents() as $events) {
            assert(isset($events[0]));

            $this->renderer->printHeader('PHPUNIT NOTICE', $this->renderer->nameOfTest($events[0]->test()));

            foreach ($events as $event) {
                assert($event instanceof PhpunitNoticeTriggered);

                $this->renderer->printBody(trim($event->message()));
            }
        }
    }

    private function printTimeLimitExceeded(TestResult $result): void
    {
        if (!$result->wasTimeLimitExceeded()) {
            return;
        }

        $timeLimit = $result->timeLimitExceededEvent()->timeLimit();
        $unit      = 'seconds';

        if ($timeLimit === 1) {
            $unit = 'second';
        }

        $this->printer->print(PHP_EOL . '--- TIME LIMIT EXCEEDED' . PHP_EOL);

        $this->renderer->printBody(
            sprintf(
                'The time limit of %d %s for the test run was exceeded.',
                $timeLimit,
                $unit,
            ),
        );
    }

    private function printTestRunnerWarnings(TestResult $result): void
    {
        if (!$result->hasTestRunnerTriggeredWarningEvents()) {
            return;
        }

        $seen = [];

        foreach ($result->testRunnerTriggeredWarningEvents() as $event) {
            $message = $event->message();

            if (isset($seen[$message])) {
                continue;
            }

            $seen[$message] = true;

            $this->printer->print(PHP_EOL . '--- PHPUNIT TEST RUNNER WARNING' . PHP_EOL);
            $this->renderer->printBody(trim($message));
        }
    }

    private function printTestRunnerDeprecations(TestResult $result): void
    {
        if (!$result->hasTestRunnerTriggeredDeprecationEvents()) {
            return;
        }

        foreach ($result->testRunnerTriggeredDeprecationEvents() as $event) {
            $this->printer->print(PHP_EOL . '--- PHPUNIT TEST RUNNER DEPRECATION' . PHP_EOL);
            $this->renderer->printBody(trim($event->message()));
        }
    }

    private function printTestRunnerNotices(TestResult $result): void
    {
        if (!$result->hasTestRunnerTriggeredNoticeEvents()) {
            return;
        }

        $seen = [];

        foreach ($result->testRunnerTriggeredNoticeEvents() as $event) {
            $message = $event->message();

            if (isset($seen[$message])) {
                continue;
            }

            $seen[$message] = true;

            $this->printer->print(PHP_EOL . '--- PHPUNIT TEST RUNNER NOTICE' . PHP_EOL);
            $this->renderer->printBody(trim($message));
        }
    }

    /**
     * @param list<DeprecationTriggered|ErrorTriggered|NoticeTriggered|PhpDeprecationTriggered|PhpNoticeTriggered|PhpWarningTriggered|WarningTriggered> $events
     */
    private function printIssuesTriggeredOutsideOfTests(array $events, string $type): void
    {
        $seen = [];

        foreach ($events as $event) {
            $key = $event->file() . ':' . $event->line() . ':' . $event->message();

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $this->renderer->printHeader($type, $this->renderer->location($event->file(), $event->line()));

            $this->renderer->printBody(trim($event->message()));
        }
    }

    private function printPropertyStatistics(TestResult $result): void
    {
        foreach ($result->propertyCheckedEvents() as $event) {
            $this->renderer->printHeader('STATISTICS', $this->renderer->nameOfTest($event->test()));
            $this->renderer->printBody(rtrim(PropertyCheckedToStringMapper::map($event)));
        }
    }

    private function printRiskyTests(TestResult $result): void
    {
        if (!$result->hasTestConsideredRiskyEvents()) {
            return;
        }

        foreach ($result->testConsideredRiskyEvents() as $reasons) {
            assert(isset($reasons[0]));

            $test = $reasons[0]->test();

            $this->renderer->printHeader('RISKY', $this->renderer->nameOfTest($test));

            foreach ($reasons as $reason) {
                $this->renderer->printBody($reason->message());
            }
        }
    }

    private function printIncompleteTests(TestResult $result): void
    {
        if (!$result->hasTestMarkedIncompleteEvents()) {
            return;
        }

        foreach ($result->testMarkedIncompleteEvents() as $event) {
            $this->renderer->printHeader('INCOMPLETE', $this->renderer->nameOfTest($event->test()));
            $this->renderer->printBody(trim($event->throwable()->description()));
        }
    }

    private function printSkippedTests(TestResult $result): void
    {
        if (!$result->hasTestSkippedEvents()) {
            return;
        }

        foreach ($result->testSkippedEvents() as $event) {
            $this->renderer->printHeader('SKIPPED', $this->renderer->nameOfTest($event->test()));

            if ($event->message() !== '') {
                $this->renderer->printBody($event->message());
            }
        }
    }

    /**
     * @param list<Issue> $issues
     */
    private function printIssueList(string $type, array $issues): void
    {
        if ($this->triggeringTestsLimit > 0) {
            usort($issues, static fn (Issue $a, Issue $b): int => $b->numberOfTimesTriggered() <=> $a->numberOfTimesTriggered());
        }

        foreach ($issues as $issue) {
            $this->renderer->printHeader($type, $this->renderer->location($issue->file(), $issue->line()));

            $this->renderer->printBody(trim($issue->description()));

            if (!$issue->triggeredInTest() && $this->triggeringTestsLimit > 0) {
                $summary = TriggeringTestsSummary::from($issue, $this->triggeringTestsLimit);

                $this->renderer->printBody($summary->description());

                foreach ($summary->entries() as $entry) {
                    $this->renderer->printBody('Triggered by: ' . $entry);
                }
            } elseif (!$issue->triggeredInTest()) {
                $triggeringTests = $issue->triggeringTests();

                ksort($triggeringTests);

                foreach ($triggeringTests as $triggeringTest) {
                    $location = $triggeringTest['test']->id();

                    if ($triggeringTest['test']->isTestMethod()) {
                        $location .= ' (' . $this->renderer->location($triggeringTest['test']->file(), $triggeringTest['test']->line()) . ')';
                    }

                    $this->renderer->printBody('Triggered by: ' . $location);
                }
            }
        }
    }
}
