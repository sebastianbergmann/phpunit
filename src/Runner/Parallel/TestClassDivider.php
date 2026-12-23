<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Parallel;

use function array_key_last;
use function array_sum;
use function assert;
use function count;
use function floor;
use function max;
use function min;
use function spl_object_id;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\TestSuite\TestSuite as TestSuiteValue;
use PHPUnit\Event\TestSuite\TestSuiteBuilder;
use PHPUnit\Framework\DataProviderTestSuite;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\Test;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Metadata\Api\Dependencies;
use PHPUnit\Runner\TestRunHistory\TestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;

/**
 * Divides the tests of a test class that is attributed with
 * #[RunTestsInParallel] into parts that are run by different workers.
 *
 * The tests are divided wherever a test ends: between two test methods as well
 * as between two data sets of a data provider. The repetitions and the
 * attempts of a test, and the examples of a property, are orchestrated by the
 * test suite that aggregates them and are therefore not divided. Neither are
 * tests that are connected by a dependency, as a test can only use the result
 * of a test that was run by the same worker.
 *
 * Each part is a section of the test class in the order in which its tests are
 * reported. This is what allows the ResultAggregator to release the results of
 * one part after the other, the way it releases those of whole test classes.
 *
 * There are never more parts than workers: the methods that are called before
 * the first test and after the last test of a test class are called for each
 * part, and what they do may be expensive. The parts are made to take about
 * the same time, going by the durations that a previous test run recorded.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-type Item array{test: IterativeTestSuite|TestCase, member: DataProviderTestSuite|IterativeTestSuite|TestCase}
 */
final readonly class TestClassDivider
{
    private TestRunHistory $testRunHistory;
    private Emitter $emitter;

    /**
     * @var positive-int
     */
    private int $numberOfWorkers;

    /**
     * @param positive-int $numberOfWorkers
     */
    public function __construct(TestRunHistory $testRunHistory, Emitter $emitter, int $numberOfWorkers)
    {
        $this->testRunHistory  = $testRunHistory;
        $this->emitter         = $emitter;
        $this->numberOfWorkers = $numberOfWorkers;
    }

    /**
     * The first part has the index of the given unit, and the parts that
     * follow have the indexes that follow it: the units that come after the
     * given one have to make room for them. A unit that cannot be divided is
     * returned as it is.
     *
     * @return non-empty-list<TestClassWorkUnit>
     */
    public function divide(TestClassWorkUnit $unit): array
    {
        $items    = $this->itemsOf($unit);
        $sections = $this->sectionsOf($this->blocksOf($unit, $items));

        if (count($sections) < 2) {
            return [$unit];
        }

        $testSuites   = $this->testSuitesOf($unit);
        $parts        = [];
        $lastPosition = count($sections) - 1;

        foreach ($sections as $position => $section) {
            $continuedTestSuites = [];

            if ($position < $lastPosition) {
                $continuedTestSuites[$unit->className()] = true;

                $member = $section[array_key_last($section)]['member'];

                assert(isset($sections[$position + 1]));

                if ($member instanceof DataProviderTestSuite && $member === $sections[$position + 1][0]['member']) {
                    $continuedTestSuites[$member->name()] = true;
                }
            }

            $parts[] = new TestClassWorkUnit(
                $unit->index() + $position,
                $unit->className(),
                $this->membersOf($section),
                new TestClassPart(
                    $testSuites,
                    $continuedTestSuites,
                    $position === 0,
                    $position === $lastPosition,
                ),
            );
        }

        return $parts;
    }

    /**
     * The tests of the unit that are not divided any further, each with the
     * member of the unit that it is, or that it belongs to.
     *
     * @return list<Item>
     */
    private function itemsOf(TestClassWorkUnit $unit): array
    {
        $items = [];

        foreach ($unit->tests() as $member) {
            if (!$member instanceof DataProviderTestSuite) {
                $items[] = ['test' => $member, 'member' => $member];

                continue;
            }

            // The suite is iterated, not asked for its tests: iterating applies
            // the filter that test selection (--filter, --group, …) injected
            // into it. The filter accepts every suite, so a member suite that
            // the selection has emptied is still yielded.
            foreach ($member as $test) {
                assert($test instanceof TestCase || $test instanceof IterativeTestSuite);

                if ($test instanceof IterativeTestSuite && $test->isEmpty()) {
                    continue;
                }

                $items[] = ['test' => $test, 'member' => $member];
            }
        }

        return $items;
    }

    /**
     * The items, grouped so that a test is in the same block as the tests it
     * depends on, and as everything that is between them.
     *
     * @param list<Item> $items
     *
     * @return list<non-empty-list<Item>>
     */
    private function blocksOf(TestClassWorkUnit $unit, array $items): array
    {
        $lastItems = $this->lastItemsOfBlocks($unit, $items);
        $blocks    = [];
        $block     = [];
        $end       = 0;

        foreach ($items as $position => $item) {
            $block[] = $item;

            if (isset($lastItems[$position])) {
                $end = max($end, $lastItems[$position]);
            }

            if ($position >= $end) {
                $blocks[] = $block;
                $block    = [];
            }
        }

        assert($block === []);

        return $blocks;
    }

    /**
     * For each item that starts a range of items that must stay together, the
     * position of the last item of the longest of these ranges.
     *
     * @param list<Item> $items
     *
     * @return array<non-negative-int, non-negative-int>
     */
    private function lastItemsOfBlocks(TestClassWorkUnit $unit, array $items): array
    {
        /** @var array<non-empty-string, array{methodName: non-empty-string, first: non-negative-int, last: non-negative-int}> $ranges */
        $ranges = [];

        foreach ($items as $position => $item) {
            $methodName = $this->methodNameOf($item['test']);
            $target     = $unit->className() . '::' . $methodName;

            if (!isset($ranges[$target])) {
                $ranges[$target] = [
                    'methodName' => $methodName,
                    'first'      => $position,
                    'last'       => $position,
                ];

                continue;
            }

            $ranges[$target]['last'] = $position;
        }

        $lastItems = [];

        foreach ($ranges as $range) {
            foreach (Dependencies::dependencies($unit->className(), $range['methodName']) as $dependency) {
                if (!$dependency->isValid() || $dependency->getTargetClassName() !== $unit->className()) {
                    continue;
                }

                $first = $range['first'];
                $last  = $range['last'];

                if ($dependency->targetIsClass()) {
                    $first = 0;
                } else {
                    $target = $dependency->getTarget();

                    // The test that is depended upon was not selected
                    if (!isset($ranges[$target])) {
                        continue;
                    }

                    $first = min($first, $ranges[$target]['first']);
                    $last  = max($last, $ranges[$target]['last']);
                }

                if (!isset($lastItems[$first]) || $lastItems[$first] < $last) {
                    $lastItems[$first] = $last;
                }
            }
        }

        return $lastItems;
    }

    /**
     * The blocks, combined into at most as many sections as there are workers.
     *
     * The time that all blocks take is divided into as many equal slots as
     * there are workers, and a block belongs to the section of the slot in
     * which half of it is done. A block that takes longer than a slot leaves
     * slots without a block, and thus results in fewer sections.
     *
     * @param list<non-empty-list<Item>> $blocks
     *
     * @return list<non-empty-list<Item>>
     */
    private function sectionsOf(array $blocks): array
    {
        $durations = $this->durationsOf($blocks);
        $total     = array_sum($durations);
        $elapsed   = 0.0;
        $sections  = [];
        $section   = [];
        $slot      = 0;

        foreach ($blocks as $position => $block) {
            assert(isset($durations[$position]));

            $slotOfBlock = (int) min(
                $this->numberOfWorkers - 1,
                floor(($elapsed + $durations[$position] / 2) / $total * $this->numberOfWorkers),
            );

            if ($slotOfBlock !== $slot && $section !== []) {
                $sections[] = $section;
                $section    = [];
            }

            foreach ($block as $item) {
                $section[] = $item;
            }

            $slot = $slotOfBlock;
            $elapsed += $durations[$position];
        }

        if ($section !== []) {
            $sections[] = $section;
        }

        return $sections;
    }

    /**
     * How long each of the blocks is expected to take. A test for which no
     * duration was recorded is expected to take as long as the tests of the
     * test class for which one was recorded take on average. When none was
     * recorded, all tests are expected to take the same time.
     *
     * @param list<non-empty-list<Item>> $blocks
     *
     * @return list<float>
     */
    private function durationsOf(array $blocks): array
    {
        $recorded         = [];
        $unknown          = [];
        $sum              = 0.0;
        $numberOfRecorded = 0;

        foreach ($blocks as $position => $block) {
            $recorded[$position] = 0.0;
            $unknown[$position]  = 0;

            foreach ($block as $item) {
                $duration = $this->recordedDurationOf($item['test']);

                if ($duration === null) {
                    $unknown[$position]++;

                    continue;
                }

                $recorded[$position] += $duration;
                $sum                 += $duration;
                $numberOfRecorded++;
            }
        }

        $average = 1.0;

        if ($numberOfRecorded > 0) {
            $average = $sum / $numberOfRecorded;
        }

        $durations = [];

        foreach ($recorded as $position => $duration) {
            assert(isset($unknown[$position]));

            $durations[] = $duration + $unknown[$position] * $average;
        }

        return $durations;
    }

    private function recordedDurationOf(IterativeTestSuite|TestCase $test): ?float
    {
        if ($test instanceof TestCase) {
            $id = TestRunHistoryId::fromReorderable($test);

            if (!$this->testRunHistory->hasTime($id)) {
                return null;
            }

            return max($this->testRunHistory->time($id), WorkUnit::DURATION_OF_A_TEST_RECORDED_AS_ZERO);
        }

        $duration = null;

        foreach ($test as $aggregated) {
            assert($aggregated instanceof TestCase);

            $durationOfAggregated = $this->recordedDurationOf($aggregated);

            if ($durationOfAggregated === null) {
                continue;
            }

            if ($duration === null) {
                $duration = 0.0;
            }

            $duration += $durationOfAggregated;
        }

        return $duration;
    }

    /**
     * The members of the unit that the items are, or belong to. A data
     * provider test suite is replaced with one of the same name that has only
     * those of its tests that are among the items.
     *
     * @param non-empty-list<Item> $items
     *
     * @return non-empty-list<DataProviderTestSuite|IterativeTestSuite|TestCase>
     */
    private function membersOf(array $items): array
    {
        /** @var array<int, array{member: DataProviderTestSuite|IterativeTestSuite|TestCase, tests: non-empty-list<IterativeTestSuite|TestCase>}> $testsByMember */
        $testsByMember = [];

        foreach ($items as $item) {
            $id = spl_object_id($item['member']);

            if (!isset($testsByMember[$id])) {
                $testsByMember[$id] = ['member' => $item['member'], 'tests' => [$item['test']]];

                continue;
            }

            $testsByMember[$id]['tests'][] = $item['test'];
        }

        $members = [];

        foreach ($testsByMember as ['member' => $member, 'tests' => $tests]) {
            if (!$member instanceof DataProviderTestSuite) {
                $members[] = $member;

                continue;
            }

            // The tests are set, not added: adding a test to a test suite
            // replaces the groups that the test belongs to.
            $testSuite = DataProviderTestSuite::empty($member->name(), $this->emitter);

            $testSuite->setTests($tests);

            $members[] = $testSuite;
        }

        return $members;
    }

    /**
     * @return array<non-empty-string, TestSuiteValue>
     */
    private function testSuitesOf(TestClassWorkUnit $unit): array
    {
        $testSuite = TestSuite::forTestClass($unit->className(), $this->emitter);

        $testSuite->setTests($unit->tests());

        $testSuites = [$unit->className() => TestSuiteBuilder::from($testSuite)];

        foreach ($unit->tests() as $member) {
            if ($member instanceof DataProviderTestSuite) {
                $testSuites[$member->name()] = TestSuiteBuilder::from($member);
            }
        }

        return $testSuites;
    }

    /**
     * @return non-empty-string
     */
    private function methodNameOf(Test $test): string
    {
        if ($test instanceof TestCase) {
            return $test->name();
        }

        assert($test instanceof IterativeTestSuite);

        $tests = $test->tests();

        assert($tests !== [] && $tests[0] instanceof TestCase);

        return $tests[0]->name();
    }
}
