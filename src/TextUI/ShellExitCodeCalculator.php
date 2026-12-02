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

use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class ShellExitCodeCalculator
{
    public const int TIMEOUT_EXIT = 124;

    /**
     * The value that a shell reports for a command that was ended by SIGINT (128 + 2).
     */
    public const int INTERRUPTED_EXIT = 130;

    private const int SUCCESS_EXIT   = 0;
    private const int FAILURE_EXIT   = 1;
    private const int EXCEPTION_EXIT = 2;

    /**
     * A test run that was cut short did not run every test that was selected:
     * the tests that were run until then, and that may all have passed, do
     * not make it a successful test run. An exceeded time limit and an
     * interruption by a signal therefore have a shell exit code of their own,
     * no matter what else happened.
     *
     * @param bool $interrupted                      whether a signal ended the test run
     * @param bool $noTestCanBeAffectedByWhatChanged whether test impact analysis selected no test at all
     */
    public function calculate(Configuration $configuration, TestResult $result, bool $interrupted, bool $noTestCanBeAffectedByWhatChanged = false): int
    {
        $policy               = FailurePolicy::from($configuration);
        $failOnEmptyTestSuite = $policy->failOnEmptyTestSuite();

        /*
         * A test run that was asked for the tests that can be affected by what
         * changed, and that found that no test can be, ran no test because
         * there was nothing to run. That is the answer such a test run is for,
         * and not an empty test suite: the tests are there, and what changed
         * cannot affect them.
         */
        if ($noTestCanBeAffectedByWhatChanged) {
            $failOnEmptyTestSuite = false;
        }

        $returnCode = self::FAILURE_EXIT;

        if ($result->wasSuccessful()) {
            $returnCode = self::SUCCESS_EXIT;
        }

        if ($failOnEmptyTestSuite && !$result->hasTests()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnSelfDeprecation() && $result->hasSelfDeprecations()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnDirectDeprecation() && $result->hasDirectDeprecations()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnIndirectDeprecation() && $result->hasIndirectDeprecations()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnDeprecationWithUnknownTrigger() && $result->hasDeprecationsWithUnknownTrigger()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnPhpunitDeprecation() && $result->hasPhpunitDeprecations()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnPhpunitNotice() && $result->hasPhpunitNotices()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnPhpunitWarning() && $result->hasPhpunitWarnings()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnIncomplete() && $result->hasIncompleteTests()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnNotice() && $result->hasNotices()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnRisky() && $result->hasRiskyTests()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnSkipped() && $result->hasSkippedTests()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($policy->failOnWarning() && $result->hasWarnings()) {
            $returnCode = self::FAILURE_EXIT;
        }

        if ($result->hasErrors()) {
            $returnCode = self::EXCEPTION_EXIT;
        }

        if ($interrupted) {
            $returnCode = self::INTERRUPTED_EXIT;
        }

        if ($result->wasTimeLimitExceeded()) {
            $returnCode = self::TIMEOUT_EXIT;
        }

        return $returnCode;
    }
}
