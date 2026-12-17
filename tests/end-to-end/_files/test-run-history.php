<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Runner\TestRunHistory\DefaultTestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryDatabase;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;

/**
 * Writes a test run history for the test runner to find.
 *
 * @param array{defects?: array<string, int>, times?: array<string, float|int>, counterexamples?: array<string, non-empty-list<list<non-negative-int>>>} $data
 */
function write_test_run_history(string $file, array $data): void
{
    $id = static function (string $test): TestRunHistoryId
    {
        [$className, $methodName] = \explode('::', $test, 2);

        return TestRunHistoryId::fromTestClassAndMethodName($className, $methodName);
    };

    $data += [
        'defects'         => [],
        'times'           => [],
        'counterexamples' => [],
    ];

    $testRunHistory = new DefaultTestRunHistory($file);

    foreach ($data['defects'] as $test => $status) {
        $testRunHistory->setStatus($id($test), TestStatus::from($status));
    }

    foreach ($data['times'] as $test => $time) {
        $testRunHistory->setTime($id($test), (float) $time);
    }

    foreach ($data['counterexamples'] as $test => $choiceSequences) {
        $testRunHistory->setCounterexamples($id($test), $choiceSequences);
    }

    $testRunHistory->persist();
}

/**
 * Reads everything that a test run would load from a test run history.
 *
 * @return array{defects: array<string, int>, times: array<string, float>, counterexamples: array<string, non-empty-list<list<non-negative-int>>>}
 */
function read_test_run_history(string $file): array
{
    $data = new TestRunHistoryDatabase($file)->load();

    if ($data === null) {
        throw new RuntimeException('There is no test run history that can be used');
    }

    return $data;
}
