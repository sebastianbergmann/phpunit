<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestRunHistory;

use const DIRECTORY_SEPARATOR;
use function is_dir;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Runner\Exception;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class DefaultTestRunHistory implements TestRunHistory
{
    /**
     * This filename is only used when no cache directory is configured. It is
     * intentionally not renamed along with the feature: it is commonly listed
     * in .gitignore files and renaming it would leave an untracked file behind.
     */
    private const string DEFAULT_FILENAME = '.phpunit.result.cache';
    private readonly TestRunHistoryDatabase $database;

    /**
     * @var array<string, TestStatus>
     */
    private array $defects = [];

    /**
     * @var array<string, float>
     */
    private array $times = [];

    /**
     * The choice sequences of the counterexamples of properties that were
     * falsified, one for each way in which a property was falsified.
     *
     * @var array<string, non-empty-list<list<non-negative-int>>>
     */
    private array $counterexamples = [];

    /**
     * The status of each test for which this test run recorded one, including
     * the tests that passed.
     *
     * @var array<string, int>
     */
    private array $recordedStatuses = [];

    /**
     * @var array<string, float>
     */
    private array $recordedTimes = [];

    /**
     * The choice sequences of the counterexamples of each property for which
     * this test run recorded them, an empty list when they are no longer
     * needed.
     *
     * @var array<string, list<list<non-negative-int>>>
     */
    private array $recordedCounterexamples = [];

    public function __construct(string $filepath)
    {
        if (is_dir($filepath)) {
            $filepath .= DIRECTORY_SEPARATOR . self::DEFAULT_FILENAME;
        }

        $this->database = new TestRunHistoryDatabase($filepath);
    }

    public function setStatus(TestRunHistoryId $id, TestStatus $status): void
    {
        if ($status->isSuccess()) {
            return;
        }

        $this->defects[$id->asString()]          = $status;
        $this->recordedStatuses[$id->asString()] = $status->asInt();
    }

    public function remove(TestRunHistoryId $id): void
    {
        unset($this->defects[$id->asString()]);

        $this->recordedStatuses[$id->asString()] = TestStatus::success()->asInt();
    }

    public function status(TestRunHistoryId $id): TestStatus
    {
        return $this->defects[$id->asString()] ?? TestStatus::unknown();
    }

    public function setTime(TestRunHistoryId $id, float $time): void
    {
        $this->times[$id->asString()]         = $time;
        $this->recordedTimes[$id->asString()] = $time;
    }

    public function time(TestRunHistoryId $id): float
    {
        return $this->times[$id->asString()] ?? 0.0;
    }

    public function hasTime(TestRunHistoryId $id): bool
    {
        return isset($this->times[$id->asString()]);
    }

    /**
     * @param non-empty-list<list<non-negative-int>> $choiceSequences
     */
    public function setCounterexamples(TestRunHistoryId $id, array $choiceSequences): void
    {
        $this->counterexamples[$id->asString()]         = $choiceSequences;
        $this->recordedCounterexamples[$id->asString()] = $choiceSequences;
    }

    public function removeCounterexamples(TestRunHistoryId $id): void
    {
        unset($this->counterexamples[$id->asString()]);

        $this->recordedCounterexamples[$id->asString()] = [];
    }

    public function counterexamples(TestRunHistoryId $id): array
    {
        if (!isset($this->counterexamples[$id->asString()])) {
            return [];
        }

        return $this->counterexamples[$id->asString()];
    }

    public function load(): void
    {
        $data = $this->database->load();

        if ($data === null) {
            return;
        }

        $this->defects = [];

        foreach ($data['defects'] as $test => $status) {
            $this->defects[$test] = TestStatus::from($status);
        }

        $this->times           = $data['times'];
        $this->counterexamples = $data['counterexamples'];

        $this->forgetWhatWasRecorded();
    }

    /**
     * @throws Exception
     */
    public function persist(): void
    {
        $this->addToDatabase(false);
    }

    /**
     * Persists what was recorded by a test run that ran every test there is.
     * The tests for which nothing was recorded no longer exist.
     *
     * @throws Exception
     */
    public function persistAndPrune(): void
    {
        $this->addToDatabase(true);
    }

    /**
     * @throws Exception
     */
    private function addToDatabase(bool $complete): void
    {
        if ($this->recordedStatuses === [] && $this->recordedTimes === [] && $this->recordedCounterexamples === []) {
            return;
        }

        $this->database->add(
            $this->recordedStatuses,
            $this->recordedTimes,
            $this->recordedCounterexamples,
            $complete,
        );

        $this->forgetWhatWasRecorded();
    }

    private function forgetWhatWasRecorded(): void
    {
        $this->recordedStatuses        = [];
        $this->recordedTimes           = [];
        $this->recordedCounterexamples = [];
    }
}
