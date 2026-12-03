<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Receipt;

use function count;
use DateTimeImmutable;
use PHPUnit\TestRunner\TestResult\TestResult;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class OutcomeBuilder
{
    /**
     * The numbers come from the result that the shell exit code is calculated
     * from, so that the receipt and the shell exit code cannot disagree about
     * what happened.
     *
     * @param bool           $started       whether the test runner got to the point at which it runs tests
     * @param bool           $interrupted   whether a signal ended the test run
     * @param ?StopCondition $stopCondition the stopOn* setting that was satisfied, if any
     * @param float          $duration      the time it took to run the tests, in seconds
     */
    public function build(TestResult $result, int $shellExitCode, bool $started, bool $interrupted, ?StopCondition $stopCondition, float $duration): Outcome
    {
        $status = $this->status($result, $started, $interrupted);

        // a stopOn* setting can be satisfied by a test run that ended for
        // another reason, for instance because its time limit was exceeded
        if ($status !== Status::Stopped) {
            $stopCondition = null;
        }

        return $this->outcome($result, $status, $shellExitCode, $stopCondition, $duration);
    }

    /**
     * The order mirrors the precedence of the shell exit code: an exceeded
     * time limit ends the test run no matter what else happened.
     *
     * @param bool $started     whether the test runner got to the point at which it runs tests
     * @param bool $interrupted whether a signal ended the test run
     */
    public function status(TestResult $result, bool $started, bool $interrupted): Status
    {
        if ($result->wasTimeLimitExceeded()) {
            return Status::TimeLimitExceeded;
        }

        if (!$started) {
            return Status::NotStarted;
        }

        if ($interrupted) {
            return Status::Interrupted;
        }

        if ($result->wasExecutionAborted()) {
            return Status::Stopped;
        }

        return Status::Completed;
    }

    /**
     * A test run that did not reach its end: the PHP process ended although
     * the test runner did not end it, the test runner crashed, or a second
     * signal ended the test run at once.
     *
     * The numbers are those of the tests that had ended by then: a test that
     * was running is not one of them. There is no result to take numbers
     * from when the test runner was not yet prepared to run tests, for
     * instance while the bootstrap script was loaded.
     *
     * @param ?TestResult $result   null when the test runner was not yet prepared to run tests
     * @param float       $duration the time it took to run the tests, in seconds
     */
    public function buildForTestRunThatDidNotReachItsEnd(Status $status, ?TestResult $result, int $shellExitCode, float $duration): Outcome
    {
        if ($result !== null) {
            return $this->outcome($result, $status, $shellExitCode, null, $duration);
        }

        return $this->outcomeWithoutResult($status, $shellExitCode, $duration);
    }

    /**
     * A test run that the test runner did not start, and that it ended
     * itself: the cache directory cannot be written to, or the bootstrap
     * script cannot be loaded, for instance.
     *
     * There is no result to take numbers from: no test was run.
     */
    public function buildForTestRunThatWasNotStarted(int $shellExitCode): Outcome
    {
        return $this->outcomeWithoutResult(Status::NotStarted, $shellExitCode, 0.0);
    }

    private function outcomeWithoutResult(Status $status, int $shellExitCode, float $duration): Outcome
    {
        return new Outcome(
            new DateTimeImmutable,
            $status,
            $shellExitCode,
            0,
            0,
            0,
            0,
            0,
            0,
            0,
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            new IssueCounts(0, 0, 0, 0, 0, 0, 0, 0),
            null,
            $duration,
        );
    }

    private function outcome(TestResult $result, Status $status, int $shellExitCode, ?StopCondition $stopCondition, float $duration): Outcome
    {
        return new Outcome(
            new DateTimeImmutable,
            $status,
            $shellExitCode,
            $result->numberOfTestsRun(),
            $result->numberOfAssertions(),
            $result->numberOfTestErroredEvents(),
            $result->numberOfTestFailedEvents(),
            $result->numberOfTestSkippedByTestSuiteSkippedEvents() + $result->numberOfTestSkippedEvents(),
            $result->numberOfTestMarkedIncompleteEvents(),
            $result->numberOfTestsWithTestConsideredRiskyEvents(),
            new IssueCounts(
                count($result->errors()),
                count($result->deprecations()) + count($result->phpDeprecations()),
                count($result->notices()) + count($result->phpNotices()),
                count($result->warnings()) + count($result->phpWarnings()),
                $result->numberOfTestsWithTestTriggeredPhpunitErrorEvents(),
                $result->numberOfTestsWithTestTriggeredPhpunitDeprecationEvents(),
                $result->numberOfTestsWithTestTriggeredPhpunitNoticeEvents(),
                $result->numberOfTestsWithTestTriggeredPhpunitWarningEvents(),
            ),
            new IssueCounts(
                count($result->testRunnerTriggeredIssueErrorEvents()),
                count($result->testRunnerTriggeredIssueDeprecationEvents()) + count($result->testRunnerTriggeredIssuePhpDeprecationEvents()),
                count($result->testRunnerTriggeredIssueNoticeEvents()) + count($result->testRunnerTriggeredIssuePhpNoticeEvents()),
                count($result->testRunnerTriggeredIssueWarningEvents()) + count($result->testRunnerTriggeredIssuePhpWarningEvents()),
                0,
                $result->numberOfTestRunnerTriggeredDeprecationEvents(),
                $result->numberOfTestRunnerTriggeredNoticeEvents(),
                $result->numberOfTestRunnerTriggeredWarningEvents(),
            ),
            $stopCondition,
            $duration,
        );
    }
}
