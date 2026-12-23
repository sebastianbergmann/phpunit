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

use function sys_get_temp_dir;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\DataProviderTestSuite;
use PHPUnit\Framework\IterativeTestSuite;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\Filter\Factory;
use PHPUnit\Runner\TestRunHistory\DefaultTestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;
use PHPUnit\TestFixture\Metadata\Attribute\DependencyTest;
use PHPUnit\TestFixture\ParallelDivisibility\DependenciesTest;
use PHPUnit\TestFixture\ParallelDivisibility\DependencyOnOwnClassTest;
use PHPUnit\TestFixture\ParallelDivisibility\DividedTest;
use ReflectionClass;

#[CoversClass(TestClassDivider::class)]
#[UsesClass(TestClassPart::class)]
#[UsesClass(TestClassWorkUnit::class)]
#[Small]
final class TestClassDividerTest extends TestCase
{
    /**
     * @return array<string, array{positive-int, list<list<string>>}>
     */
    public static function numberOfWorkersProvider(): array
    {
        return [
            'one worker' => [
                1,
                [
                    ['testFirst', 'testProvided#a', 'testProvided#b', 'testProvided#c', 'testProvided#d', 'testLast'],
                ],
            ],

            'two workers' => [
                2,
                [
                    ['testFirst', 'testProvided#a', 'testProvided#b'],
                    ['testProvided#c', 'testProvided#d', 'testLast'],
                ],
            ],

            'four workers' => [
                4,
                [
                    ['testFirst'],
                    ['testProvided#a', 'testProvided#b'],
                    ['testProvided#c'],
                    ['testProvided#d', 'testLast'],
                ],
            ],

            'as many workers as there are tests' => [
                6,
                [
                    ['testFirst'],
                    ['testProvided#a'],
                    ['testProvided#b'],
                    ['testProvided#c'],
                    ['testProvided#d'],
                    ['testLast'],
                ],
            ],

            'more workers than there are tests' => [
                16,
                [
                    ['testFirst'],
                    ['testProvided#a'],
                    ['testProvided#b'],
                    ['testProvided#c'],
                    ['testProvided#d'],
                    ['testLast'],
                ],
            ],
        ];
    }

    /**
     * @param positive-int       $numberOfWorkers
     * @param list<list<string>> $expected
     */
    #[DataProvider('numberOfWorkersProvider')]
    public function testDividesTestsEvenlyWhenNoDurationIsKnown(int $numberOfWorkers, array $expected): void
    {
        $this->assertSame($expected, $this->testsOf($this->divide($this->unit(DividedTest::class), $numberOfWorkers)));
    }

    public function testDoesNotReplaceUnitThatIsNotDivided(): void
    {
        $unit = $this->unit(DividedTest::class);

        $this->assertSame([$unit], $this->divide($unit, 1));
        $this->assertNull($unit->part());
    }

    public function testBalancesKnownDurations(): void
    {
        $testRunHistory = $this->testRunHistory();
        $unit           = $this->unit(DividedTest::class);

        foreach ($this->testCasesOf($unit) as $name => $test) {
            $duration = 1.0;

            if ($name === 'testFirst') {
                $duration = 5.0;
            }

            $testRunHistory->setTime(TestRunHistoryId::fromReorderable($test), $duration);
        }

        $this->assertSame(
            [
                ['testFirst'],
                ['testProvided#a', 'testProvided#b', 'testProvided#c', 'testProvided#d', 'testLast'],
            ],
            $this->testsOf($this->divide($unit, 2, $testRunHistory)),
        );
    }

    public function testHasFewerPartsThanWorkersWhenOneTestTakesLongerThanTheShareOfAWorker(): void
    {
        $testRunHistory = $this->testRunHistory();
        $unit           = $this->unit(DividedTest::class);

        foreach ($this->testCasesOf($unit) as $name => $test) {
            $duration = 0.0;

            if ($name === 'testProvided#b') {
                $duration = 60.0;
            }

            $testRunHistory->setTime(TestRunHistoryId::fromReorderable($test), $duration);
        }

        $this->assertSame(
            [
                ['testFirst', 'testProvided#a'],
                ['testProvided#b'],
                ['testProvided#c', 'testProvided#d', 'testLast'],
            ],
            $this->testsOf($this->divide($unit, 4, $testRunHistory)),
        );
    }

    public function testExpectsTestWithoutKnownDurationToTakeAverageOfKnownDurations(): void
    {
        $testRunHistory = $this->testRunHistory();
        $unit           = $this->unit(DividedTest::class);
        $tests          = $this->testCasesOf($unit);

        $this->assertArrayHasKey('testFirst', $tests);
        $this->assertArrayHasKey('testProvided#a', $tests);

        $testRunHistory->setTime(TestRunHistoryId::fromReorderable($tests['testFirst']), 12.0);
        $testRunHistory->setTime(TestRunHistoryId::fromReorderable($tests['testProvided#a']), 4.0);

        // 12 + 4 + 4 * 8 seconds
        $this->assertSame(
            [
                ['testFirst', 'testProvided#a', 'testProvided#b'],
                ['testProvided#c', 'testProvided#d', 'testLast'],
            ],
            $this->testsOf($this->divide($unit, 2, $testRunHistory)),
        );
    }

    public function testDoesNotSeparateTestFromTestItDependsOn(): void
    {
        $this->assertSame(
            [
                ['testFirst'],
                ['testProducer', 'testBetweenProducerAndConsumer', 'testConsumer'],
                ['testLast'],
            ],
            $this->testsOf($this->divide($this->unit(DependenciesTest::class), 5)),
        );
    }

    public function testDependencyOnTestThatIsNotSelectedDoesNotMatter(): void
    {
        $unit = new TestClassWorkUnit(
            0,
            DependenciesTest::class,
            [
                new DependenciesTest('testFirst'),
                new DependenciesTest('testConsumer'),
            ],
        );

        $this->assertSame(
            [
                ['testFirst'],
                ['testConsumer'],
            ],
            $this->testsOf($this->divide($unit, 2)),
        );
    }

    public function testDependencyOnTestOfAnotherTestClassDoesNotMatter(): void
    {
        $unit = new TestClassWorkUnit(
            0,
            DependencyTest::class,
            [
                new DependencyTest('testOne'),
                new DependencyTest('testFour'),
            ],
        );

        $this->assertSame(
            [
                ['testOne'],
                ['testFour'],
            ],
            $this->testsOf($this->divide($unit, 2)),
        );
    }

    public function testDoesNotSeparateTestThatDependsOnItsTestClassFromTestsBeforeIt(): void
    {
        $this->assertSame(
            [
                ['testFirst', 'testSecond', 'testThird'],
                ['testLast'],
            ],
            $this->testsOf($this->divide($this->unit(DependencyOnOwnClassTest::class), 4)),
        );
    }

    public function testDoesNotDivideRepetitionsOfTest(): void
    {
        $parts = $this->divide($this->unit(DividedTest::class, null, 2), 6);

        $this->assertSame(
            [
                ['testFirst', 'testFirst'],
                ['testProvided#a', 'testProvided#a'],
                ['testProvided#b', 'testProvided#b'],
                ['testProvided#c', 'testProvided#c'],
                ['testProvided#d', 'testProvided#d'],
                ['testLast', 'testLast'],
            ],
            $this->testsOf($parts),
        );

        $this->assertInstanceOf(IterativeTestSuite::class, $parts[0]->tests()[0]);
    }

    public function testConsidersDurationsOfRepetitionsOfTest(): void
    {
        $testRunHistory = $this->testRunHistory();
        $unit           = $this->unit(DividedTest::class, null, 2);

        $testRunHistory->setTime(TestRunHistoryId::fromReorderable($this->testCasesOf($unit)['testFirst']), 10.0);
        $testRunHistory->setTime(TestRunHistoryId::fromReorderable($this->testCasesOf($unit)['testLast']), 1.0);

        // Each repetition of testFirst takes 10 seconds, and each data set is
        // expected to take the average of what testFirst (20 seconds) and
        // testLast (2 seconds) take
        $this->assertSame(
            [
                ['testFirst', 'testFirst', 'testProvided#a', 'testProvided#a'],
                ['testProvided#b', 'testProvided#b', 'testProvided#c', 'testProvided#c', 'testProvided#d', 'testProvided#d', 'testLast', 'testLast'],
            ],
            $this->testsOf($this->divide($unit, 2, $testRunHistory)),
        );
    }

    public function testOnlyDividesTestsThatAreSelected(): void
    {
        $filter = new Factory;

        $filter->addIncludeNameFilter('testProvided#(b|d)');

        $this->assertSame(
            [
                ['testProvided#b'],
                ['testProvided#d'],
            ],
            $this->testsOf($this->divide($this->unit(DividedTest::class, $filter), 4)),
        );
    }

    public function testOnlyDividesRepeatedTestsThatAreSelected(): void
    {
        $filter = new Factory;

        $filter->addIncludeNameFilter('testProvided#(b|d)');

        $this->assertSame(
            [
                ['testProvided#b', 'testProvided#b'],
                ['testProvided#d', 'testProvided#d'],
            ],
            $this->testsOf($this->divide($this->unit(DividedTest::class, $filter, 2), 4)),
        );
    }

    public function testPartsHaveConsecutiveIndexesThatStartAtTheIndexOfTheUnit(): void
    {
        $parts = $this->divide($this->unit(DividedTest::class), 3);

        $this->assertCount(3, $parts);
        $this->assertSame(7, $parts[0]->index());
        $this->assertSame(8, $parts[1]->index());
        $this->assertSame(9, $parts[2]->index());
        $this->assertSame(DividedTest::class, $parts[1]->className());
    }

    public function testPartsKnowTheirPositionAndTheTestSuitesThatContinueInTheNextPart(): void
    {
        $name  = DividedTest::class . '::testProvided';
        $parts = $this->divide($this->unit(DividedTest::class), 6);

        $this->assertCount(6, $parts);

        $first          = $this->partOf($parts[0]);
        $second         = $this->partOf($parts[1]);
        $lastOfProvider = $this->partOf($parts[4]);
        $last           = $this->partOf($parts[5]);

        $this->assertTrue($first->isFirst());
        $this->assertFalse($first->isLast());
        $this->assertTrue($first->isContinuedByNextPart(DividedTest::class));
        $this->assertFalse($first->isContinuedByNextPart($name));

        $this->assertFalse($second->isFirst());
        $this->assertFalse($second->isLast());
        $this->assertTrue($second->isContinuedByNextPart(DividedTest::class));
        $this->assertTrue($second->isContinuedByNextPart($name));

        $this->assertTrue($lastOfProvider->isContinuedByNextPart(DividedTest::class));
        $this->assertFalse($lastOfProvider->isContinuedByNextPart($name));

        $this->assertFalse($last->isFirst());
        $this->assertTrue($last->isLast());
        $this->assertFalse($last->isContinuedByNextPart(DividedTest::class));
    }

    public function testPartsKnowTheTestSuitesWithAllOfTheirTests(): void
    {
        $part = $this->partOf($this->divide($this->unit(DividedTest::class), 6)[3]);

        $this->assertTrue($part->hasTestSuite(DividedTest::class));
        $this->assertTrue($part->testSuite(DividedTest::class)->isForTestClass());
        $this->assertSame(6, $part->testSuite(DividedTest::class)->count());
        $this->assertTrue($part->hasTestSuite(DividedTest::class . '::testProvided'));
        $this->assertTrue($part->testSuite(DividedTest::class . '::testProvided')->isForTestMethodWithDataProvider());
        $this->assertSame(4, $part->testSuite(DividedTest::class . '::testProvided')->count());
    }

    public function testDataSetsStayInTestSuiteOfTheirDataProviderAndKeepTheirGroups(): void
    {
        $members = $this->divide($this->unit(DividedTest::class), 2)[1]->tests();

        $this->assertCount(2, $members);
        $this->assertInstanceOf(DataProviderTestSuite::class, $members[0]);
        $this->assertSame(DividedTest::class . '::testProvided', $members[0]->name());

        foreach ($members[0]->tests() as $test) {
            $this->assertInstanceOf(DividedTest::class, $test);
            $this->assertContains('provided', $test->groups());
        }
    }

    /**
     * @param class-string<TestCase> $className
     * @param positive-int           $numberOfRuns
     */
    private function unit(string $className, ?Factory $filter = null, int $numberOfRuns = 1): TestClassWorkUnit
    {
        $testSuite = TestSuite::fromClassReflector(
            new ReflectionClass($className),
            $this->createStub(Emitter::class),
            [],
            $numberOfRuns,
        );

        if ($filter !== null) {
            $testSuite->injectFilter($filter);
        }

        $members = [];

        foreach ($testSuite as $member) {
            if ($member instanceof TestSuite && $member->isEmpty()) {
                continue;
            }

            $this->assertTrue($member instanceof TestCase || $member instanceof DataProviderTestSuite || $member instanceof IterativeTestSuite);

            $members[] = $member;
        }

        return new TestClassWorkUnit(7, $className, $members);
    }

    /**
     * @param positive-int $numberOfWorkers
     *
     * @return non-empty-list<TestClassWorkUnit>
     */
    private function divide(TestClassWorkUnit $unit, int $numberOfWorkers, ?DefaultTestRunHistory $testRunHistory = null): array
    {
        if ($testRunHistory === null) {
            $testRunHistory = $this->testRunHistory();
        }

        return new TestClassDivider($testRunHistory, $this->createStub(Emitter::class), $numberOfWorkers)->divide($unit);
    }

    /**
     * @param list<TestClassWorkUnit> $parts
     *
     * @return list<list<string>>
     */
    private function testsOf(array $parts): array
    {
        $tests = [];

        foreach ($parts as $part) {
            $names = [];

            foreach ($part->tests() as $member) {
                foreach ($this->testCasesOfMember($member) as $test) {
                    $names[] = $this->nameOf($test);
                }
            }

            $tests[] = $names;
        }

        return $tests;
    }

    /**
     * @return array<string, TestCase>
     */
    private function testCasesOf(TestClassWorkUnit $unit): array
    {
        $tests = [];

        foreach ($unit->tests() as $member) {
            foreach ($this->testCasesOfMember($member) as $test) {
                $tests[$this->nameOf($test)] = $test;
            }
        }

        return $tests;
    }

    /**
     * @return list<TestCase>
     */
    private function testCasesOfMember(TestCase|TestSuite $member): array
    {
        if ($member instanceof TestCase) {
            return [$member];
        }

        $tests = [];

        foreach ($member->collect() as $test) {
            $this->assertInstanceOf(TestCase::class, $test);

            $tests[] = $test;
        }

        return $tests;
    }

    private function nameOf(TestCase $test): string
    {
        if (!$test->usesDataProvider()) {
            return $test->name();
        }

        return $test->name() . '#' . $test->dataName();
    }

    private function partOf(TestClassWorkUnit $unit): TestClassPart
    {
        $part = $unit->part();

        $this->assertNotNull($part);

        return $part;
    }

    /**
     * A test run history that is never loaded from or persisted to its file:
     * the tests only use the times set on the instance.
     */
    private function testRunHistory(): DefaultTestRunHistory
    {
        return new DefaultTestRunHistory(sys_get_temp_dir() . '/phpunit-test-class-divider-test.cache');
    }
}
