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

use function sys_get_temp_dir;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestRunner\ProcessIsolation;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\Filter\Factory;
use PHPUnit\Runner\Parallel\Divisibility;
use PHPUnit\Runner\Parallel\Exclusivity;
use PHPUnit\Runner\Phpt\TestCase as PhptTestCase;
use PHPUnit\TestFixture\ParallelDivisibility\InheritedTest;
use PHPUnit\TestFixture\ParallelExclusivity\Attribute\ExclusiveClassTest;
use PHPUnit\TestFixture\ParallelExclusivity\Attribute\MethodTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerFirstTest;
use PHPUnit\TestFixture\ParallelWorker\WorkerSecondTest;
use ReflectionClass;

#[CoversClass(DurationEstimator::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/test-run-history')]
final class DurationEstimatorTest extends TestCase
{
    public function testDoesNotEstimateWhenNothingIsKnownAboutTheTests(): void
    {
        $this->assertNull(new DurationEstimator($this->testRunHistory(), null, $this->processIsolation(), new Exclusivity, new Divisibility, 1)->estimate($this->testSuite()));
    }

    public function testDoesNotEstimateWhenThereAreNoTests(): void
    {
        $testSuite = TestSuite::empty('empty', $this->createStub(Emitter::class));

        $this->assertNull(new DurationEstimator($this->testRunHistory(), null, $this->processIsolation(), new Exclusivity, new Divisibility, 1)->estimate($testSuite));
    }

    public function testAddsUpRecordedDurations(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 4.0);

        $this->assertEstimate(7.0, 0, $testRunHistory);
    }

    public function testCountsTestsThatWereNotRunBefore(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);

        $this->assertEstimate(1.0, 2, $testRunHistory);
    }

    public function testTestThatWasSkippedIsKnownAndTakesNoTime(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setStatus($this->second(), TestStatus::skipped('message'));
        $testRunHistory->setStatus($this->third(), TestStatus::skipped('message'));

        $this->assertEstimate(1.0, 0, $testRunHistory);
    }

    public function testTestThatFailedTakesTheTimeThatWasRecorded(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setStatus($this->first(), TestStatus::failure('message'));

        $this->assertEstimate(1.0, 2, $testRunHistory);
    }

    public function testTestThatEndedBeforeItWasPreparedIsKnownAndTakesNoTime(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setStatus($this->first(), TestStatus::error('message'));

        $this->assertEstimate(0.0, 2, $testRunHistory);
    }

    public function testTestWhoseDurationWasRecordedAsZeroTakesHalfAMillisecond(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 0.0);
        $testRunHistory->setTime($this->second(), 0.0);

        $this->assertEstimate(0.001, 1, $testRunHistory);
    }

    public function testAddsDurationRecordedForTestClassWhenOneOfItsTestsIsKnown(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClass(WorkerFirstTest::class), 8.0);
        $testRunHistory->setTime(TestRunHistoryId::fromTestClass(WorkerSecondTest::class), 16.0);
        $testRunHistory->setTime($this->first(), 1.0);

        $this->assertEstimate(9.0, 2, $testRunHistory);
    }

    public function testOnlyConsidersTestsThatAreSelected(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClass(WorkerFirstTest::class), 8.0);
        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);

        $filter = new Factory;

        $filter->addIncludeNameFilter('testThatFails');

        $estimate = new DurationEstimator($testRunHistory, $filter, $this->processIsolation(), new Exclusivity, new Divisibility, 1)->estimate($this->testSuite());

        $this->assertNotNull($estimate);
        $this->assertSame(2.0, $estimate->seconds());
        $this->assertSame(0, $estimate->numberOfTestsNotRunBefore());
    }

    public function testDividesDurationByNumberOfWorkers(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 4.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 2.0);

        $this->assertEstimate(4.0, 0, $testRunHistory, 2);
    }

    public function testTestsOfTestClassAreRunBySingleWorker(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 4.0);

        $this->assertEstimate(6.0, 0, $testRunHistory, 4);
    }

    public function testPhptTestIsRunBySingleWorker(): void
    {
        $file      = __DIR__ . '/../../../end-to-end/test-run-history/_files/FailingPhpt.phpt';
        $phpt      = new PhptTestCase($file);
        $testSuite = $this->testSuite();

        $testSuite->addTest($phpt);

        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 1.0);
        $testRunHistory->setTime($this->third(), 1.0);
        $testRunHistory->setTime(TestRunHistoryId::fromReorderable($phpt), 10.0);

        $estimate = new DurationEstimator($testRunHistory, null, $this->processIsolation(), new Exclusivity, new Divisibility, 4)->estimate($testSuite);

        $this->assertNotNull($estimate);
        $this->assertSame(10.0, $estimate->seconds());
    }

    public function testTestClassWithTestInSeparateProcessIsNotRunByWorker(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 5.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 4.0);

        // the 6 seconds of the test class with the test that is run in a
        // separate process are not divided by the number of workers
        $this->assertEstimateWithTestInSeparateProcess(6.0, $testRunHistory, 2);

        $testRunHistory->setTime($this->first(), 8.0);

        // the two test classes are run at the same time
        $this->assertEstimateWithTestInSeparateProcess(8.0, $testRunHistory, 2);
    }

    public function testTestClassesWithTestsInSeparateProcessesAreRunOneAfterAnother(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClass(WorkerFirstTest::class), 8.0);
        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 4.0);

        $this->assertEstimateWithTestInSeparateProcess(15.0, $testRunHistory, 4, true);
    }

    public function testTestInSeparateProcessDoesNotMatterWhenTestsAreNotRunInParallel(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime($this->first(), 1.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 4.0);

        $this->assertEstimateWithTestInSeparateProcess(7.0, $testRunHistory, 1);
    }

    public function testNothingIsRunAlongsideTestClassThatMustNotBeRunInParallel(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(ExclusiveClassTest::class, 'testOne'), 16.0);
        $testRunHistory->setTime($this->first(), 4.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 2.0);

        $this->assertEstimateWithTestThatMustNotBeRunInParallel(20.0, $testRunHistory, new ExclusiveClassTest('testOne'));
    }

    public function testNothingIsRunAlongsideTestClassWithTestMethodThatMustNotBeRunInParallel(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(MethodTest::class, 'testTwo'), 16.0);
        $testRunHistory->setTime($this->first(), 4.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 2.0);

        $this->assertEstimateWithTestThatMustNotBeRunInParallel(20.0, $testRunHistory, new MethodTest('testTwo'));
    }

    public function testNothingIsRunAlongsideTestInSeparateProcessThatMustNotBeRunInParallel(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(ExclusiveClassTest::class, 'testOne'), 16.0);
        $testRunHistory->setTime($this->first(), 4.0);
        $testRunHistory->setTime($this->second(), 2.0);
        $testRunHistory->setTime($this->third(), 2.0);

        $test = new ExclusiveClassTest('testOne');
        $test->setRunTestInSeparateProcess(true);

        $this->assertEstimateWithTestThatMustNotBeRunInParallel(20.0, $testRunHistory, $test);
    }

    public function testTestsOfTestClassThatRunsItsTestsInParallelAreDividedAmongWorkers(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testOne'), 6.0);
        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testTwo'), 6.0);

        $this->assertEstimateWithTestsThatAreRunInParallel(6.0, $testRunHistory, 2);
        $this->assertEstimateWithTestsThatAreRunInParallel(12.0, $testRunHistory, 1);
    }

    public function testLongestTestOfTestClassThatRunsItsTestsInParallelIsRunBySingleWorker(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClass(InheritedTest::class), 1.0);
        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testOne'), 8.0);
        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testTwo'), 2.0);

        $this->assertEstimateWithTestsThatAreRunInParallel(9.0, $testRunHistory, 4);
    }

    public function testRepetitionsOfTestAreRunBySingleWorker(): void
    {
        $testRunHistory = $this->testRunHistory();

        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testOne'), 4.0);
        $testRunHistory->setTime(TestRunHistoryId::fromTestClassAndMethodName(InheritedTest::class, 'testTwo'), 2.0);

        $this->assertEstimateWithTestsThatAreRunInParallel(8.0, $testRunHistory, 4, 2);
    }

    /**
     * @param positive-int $numberOfWorkers
     * @param positive-int $numberOfRuns
     */
    private function assertEstimateWithTestsThatAreRunInParallel(float $seconds, TestRunHistory $testRunHistory, int $numberOfWorkers, int $numberOfRuns = 1): void
    {
        $emitter = $this->createStub(Emitter::class);

        $testSuite = TestSuite::empty('test suite', $emitter);

        $testSuite->addTest(TestSuite::fromClassReflector(new ReflectionClass(InheritedTest::class), $emitter, [], $numberOfRuns));

        $estimate = new DurationEstimator($testRunHistory, null, $this->processIsolation(), new Exclusivity, new Divisibility, $numberOfWorkers)->estimate($testSuite);

        $this->assertNotNull($estimate);
        $this->assertSame($seconds, $estimate->seconds());
    }

    private function assertEstimateWithTestThatMustNotBeRunInParallel(float $seconds, TestRunHistory $testRunHistory, TestCase $test): void
    {
        $exclusive = TestSuite::forTestClass($test::class, $this->createStub(Emitter::class));

        $exclusive->addTest($test);

        $testSuite = $this->testSuite();

        $testSuite->addTest($exclusive);

        $estimate = new DurationEstimator($testRunHistory, null, $this->processIsolation(), new Exclusivity, new Divisibility, 2)->estimate($testSuite);

        $this->assertNotNull($estimate);
        $this->assertSame($seconds, $estimate->seconds());
    }

    /**
     * @param positive-int $numberOfWorkers
     */
    private function assertEstimateWithTestInSeparateProcess(float $seconds, TestRunHistory $testRunHistory, int $numberOfWorkers, bool $inBothTestClasses = false): void
    {
        $emitter = $this->createStub(Emitter::class);

        $firstTest = new WorkerFirstTest('testStartsTheProcessLocalCounter');
        $firstTest->setRunTestInSeparateProcess($inBothTestClasses);

        $thirdTest = new WorkerSecondTest('testThatKillsTheWorkerProcess');
        $thirdTest->setRunTestInSeparateProcess(true);

        $first = TestSuite::forTestClass(WorkerFirstTest::class, $emitter);

        $first->addTest($firstTest);

        $second = TestSuite::forTestClass(WorkerSecondTest::class, $emitter);

        $second->addTest(new WorkerSecondTest('testThatFails'));
        $second->addTest($thirdTest);

        $testSuite = TestSuite::empty('test suite', $emitter);

        $testSuite->addTest($first);
        $testSuite->addTest($second);

        $estimate = new DurationEstimator($testRunHistory, null, $this->processIsolation(), new Exclusivity, new Divisibility, $numberOfWorkers)->estimate($testSuite);

        $this->assertNotNull($estimate);
        $this->assertSame($seconds, $estimate->seconds());
    }

    /**
     * @param non-negative-int $numberOfTestsNotRunBefore
     * @param positive-int     $numberOfWorkers
     */
    private function assertEstimate(float $seconds, int $numberOfTestsNotRunBefore, TestRunHistory $testRunHistory, int $numberOfWorkers = 1): void
    {
        $estimate = new DurationEstimator($testRunHistory, null, $this->processIsolation(), new Exclusivity, new Divisibility, $numberOfWorkers)->estimate($this->testSuite());

        $this->assertNotNull($estimate);
        $this->assertSame($seconds, $estimate->seconds());
        $this->assertSame($numberOfTestsNotRunBefore, $estimate->numberOfTestsNotRunBefore());
    }

    /**
     * One test of one test class, and two tests of another one.
     */
    private function testSuite(): TestSuite
    {
        $emitter = $this->createStub(Emitter::class);

        $first = TestSuite::forTestClass(WorkerFirstTest::class, $emitter);

        $first->addTest(new WorkerFirstTest('testStartsTheProcessLocalCounter'));

        $second = TestSuite::forTestClass(WorkerSecondTest::class, $emitter);

        $second->addTest(new WorkerSecondTest('testThatFails'));
        $second->addTest(new WorkerSecondTest('testThatKillsTheWorkerProcess'));

        $testSuite = TestSuite::empty('test suite', $emitter);

        $testSuite->addTest($first);
        $testSuite->addTest($second);

        return $testSuite;
    }

    private function first(): TestRunHistoryId
    {
        return TestRunHistoryId::fromTestClassAndMethodName(WorkerFirstTest::class, 'testStartsTheProcessLocalCounter');
    }

    private function second(): TestRunHistoryId
    {
        return TestRunHistoryId::fromTestClassAndMethodName(WorkerSecondTest::class, 'testThatFails');
    }

    private function third(): TestRunHistoryId
    {
        return TestRunHistoryId::fromTestClassAndMethodName(WorkerSecondTest::class, 'testThatKillsTheWorkerProcess');
    }

    private function processIsolation(): ProcessIsolation
    {
        return new ProcessIsolation($this->createStub(Emitter::class));
    }

    private function testRunHistory(): DefaultTestRunHistory
    {
        return new DefaultTestRunHistory(sys_get_temp_dir() . '/phpunit-duration-estimator-test.cache');
    }
}
