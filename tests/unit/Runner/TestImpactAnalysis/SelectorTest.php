<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestImpactAnalysis;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use function array_merge;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function json_decode;
use function json_encode;
use function mkdir;
use function realpath;
use function rmdir;
use function scandir;
use function sort;
use function str_starts_with;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\Phpt\TestCase as PhptTestCase;
use PHPUnit\Runner\TestRunHistory\DefaultTestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistory;
use PHPUnit\Runner\TestRunHistory\TestRunHistoryId;
use PHPUnit\TestFixture\TestImpactAnalysis\ClassDependentSelectionTest;
use PHPUnit\TestFixture\TestImpactAnalysis\DependencyChainSelectionTest;
use PHPUnit\TestFixture\TestImpactAnalysis\SelectionTest;
use PHPUnit\TestFixture\TestImpactAnalysis\UnrelatedSelectionTest;
use PHPUnit\TextUI\Configuration\AddedFilesAreReachedThroughChanges;
use PHPUnit\TextUI\Configuration\FilterDirectoryCollection;
use PHPUnit\TextUI\Configuration\FilterFileCollection;
use PHPUnit\TextUI\Configuration\Source;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use PHPUnit\Util\Sanitizer;
use ReflectionClass;

#[CoversClass(Selector::class)]
#[UsesClass(Assumptions::class)]
#[UsesClass(BaseDirectory::class)]
#[UsesClass(ExecutionSettings::class)]
#[UsesClass(DefaultTestImpactData::class)]
#[UsesClass(DiscardReason::class)]
#[UsesClass(ExplainedTest::class)]
#[UsesClass(Explanation::class)]
#[UsesClass(PathHasher::class)]
#[UsesClass(Recording::class)]
#[UsesClass(Selection::class)]
#[UsesClass(Sanitizer::class)]
#[UsesClass(TestImpactDataFile::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/test-impact-analysis')]
final class SelectorTest extends TestCase
{
    /**
     * @var list<non-empty-string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            $entries = scandir($directory);

            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }

                    unlink($directory . DIRECTORY_SEPARATOR . $entry);
                }
            }

            rmdir($directory);
        }

        $this->directories = [];
    }

    public function testRunsEveryTestWhenNothingWasRecorded(): void
    {
        $selection = $this->selectorFor($this->temporaryDirectory(), [])->select($this->tests(), [], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertSame('no test impact data has been recorded', $selection->reason());
    }

    public function testRunsEveryTestWhenWhatWasRecordedIsNotUsed(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money]);

        $data = json_decode((string) file_get_contents($directory . DIRECTORY_SEPARATOR . 'test-impact-data'), true);

        $this->assertIsArray($data);

        $data['assumptions']['settings'] = 'another-hash';

        file_put_contents($directory . DIRECTORY_SEPARATOR . 'test-impact-data', json_encode($data));

        $selection = new Selector(
            new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions()),
            Provenance::ObservedExecution,
            new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history'),
        )->select($this->tests(), [$money], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertSame('the configuration changed since the test impact data was recorded', $selection->reason());
    }

    public function testRunsNoTestWhenNothingChanged(): void
    {
        $directory = $this->temporaryDirectory();
        $source    = $this->writeSourceFile($directory, 'Money', 'first');

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($source), [$source])->select($this->tests(), [$source], [], []);

        $this->assertFalse($selection->isEverything());
        $this->assertSame([$this->phpt()], $selection->tests());
        $this->assertSame(3, $selection->numberOfTestsThatAreNotRun());
    }

    public function testRunsATestThatDependsOnAFileThatChanged(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Money', 'second');

        $selection = $selector->select($this->tests(), [$money, $formatter], [], []);

        $this->assertSame(
            $this->sorted([
                SelectionTest::class . '::testConsumesMoney',
                SelectionTest::class . '::testProducesMoney',
                $this->phpt(),
            ]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsATestThatIsDependedUponByATestThatIsRun(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        /*
         * Only the test that consumes what another test provides depends on
         * the file that changes; the test it depends on has to be run anyway.
         */
        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$formatter],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Money', 'second');

        $selection = $selector->select($this->tests(), [$money, $formatter], [], []);

        $this->assertSame(
            $this->sorted([
                SelectionTest::class . '::testConsumesMoney',
                SelectionTest::class . '::testProducesMoney',
                $this->phpt(),
            ]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsTheTestsOfATestClassThatASelectedTestDependsOn(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $dependent  = ClassDependentSelectionTest::class . '::testFormatsAsWell';
        $dependedOn = UnrelatedSelectionTest::class . '::testFormats';

        $file = new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions());
        $data = new DefaultTestImpactData;

        $data->record($dependent, [$formatter, $this->fileOf(ClassDependentSelectionTest::class)]);
        $data->record($dependedOn, [$money, $this->fileOf(UnrelatedSelectionTest::class)]);

        $file->persist($data, Provenance::ObservedExecution, [$money, $formatter], []);

        /*
         * Only the test that declares that it depends on the other test class
         * depends on the file that changes; the class it depends on has to be
         * run anyway, because a test that depends on a class is skipped when
         * the tests of that class were not run.
         */
        $this->writeSourceFile($directory, 'Formatter', 'second');

        $selection = new Selector($file, Provenance::ObservedExecution, new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history'))->select(
            $this->testsOf(ClassDependentSelectionTest::class, UnrelatedSelectionTest::class),
            [$money, $formatter],
            [],
            [],
        );

        $this->assertSame(
            $this->sorted([$dependent, $dependedOn]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsATestThatDependsOnATestClassThatIsNotAmongTheTests(): void
    {
        $directory = $this->temporaryDirectory();
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $dependent = ClassDependentSelectionTest::class . '::testFormatsAsWell';

        $file = new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions());
        $data = new DefaultTestImpactData;

        $data->record($dependent, [$formatter, $this->fileOf(ClassDependentSelectionTest::class)]);

        $file->persist($data, Provenance::ObservedExecution, [$formatter], []);

        $this->writeSourceFile($directory, 'Formatter', 'second');

        /*
         * The test class the selected test declares that it depends on is not
         * among the tests that would be run, so there is nothing to add for
         * it.
         */
        $selection = new Selector($file, Provenance::ObservedExecution, new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history'))->select(
            $this->testsOf(ClassDependentSelectionTest::class),
            [$formatter],
            [],
            [],
        );

        $this->assertSame([$dependent], $selection->tests());
    }

    /**
     * The test that depends on another test does not execute what the test
     * it depends on executes: it is given what that test returns.
     */
    public function testRunsATestThatDependsOnATestThatCanBeAffected(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$formatter],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Money', 'second');

        $explanation = $selector->explain($this->tests(), [$money, $formatter], [], []);

        $this->assertSame(
            $this->sorted([
                SelectionTest::class . '::testConsumesMoney',
                SelectionTest::class . '::testProducesMoney',
                $this->phpt(),
            ]),
            $this->sorted($explanation->testsThatAreRun()),
        );

        $this->assertSame(
            [SelectionTest::class . '::testConsumesMoney'],
            $this->idsOf($explanation->testsRunBecause(SelectionReason::DependsOnATestThatCanBeAffected)),
        );
    }

    public function testRunsTheTestsThatDependOnATestThatCanBeAffectedUntilNothingIsAdded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorRecordedFor(
            $directory,
            [
                DependencyChainSelectionTest::class . '::testProducesMoney'       => [$money],
                DependencyChainSelectionTest::class . '::testDoublesMoney'        => [$formatter],
                DependencyChainSelectionTest::class . '::testFormatsDoubledMoney' => [$formatter],
                DependencyChainSelectionTest::class . '::testConsumesMoney'       => [$formatter],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Money', 'second');

        $explanation = $selector->explain($this->testsOf(DependencyChainSelectionTest::class), [$money, $formatter], [], []);

        $this->assertSame(
            $this->sorted([
                DependencyChainSelectionTest::class . '::testConsumesMoney',
                DependencyChainSelectionTest::class . '::testDoublesMoney',
                DependencyChainSelectionTest::class . '::testFormatsDoubledMoney',
            ]),
            $this->sorted($this->idsOf($explanation->testsRunBecause(SelectionReason::DependsOnATestThatCanBeAffected))),
        );
    }

    /**
     * A test that is only run because a selected test depends on it executes
     * what it executed when it was recorded, and gives the other tests that
     * depend on it what it gave them then.
     */
    public function testDoesNotRunATestThatDependsOnATestThatIsOnlyRunBecauseAnotherTestDependsOnIt(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorRecordedFor(
            $directory,
            [
                DependencyChainSelectionTest::class . '::testProducesMoney'       => [$money],
                DependencyChainSelectionTest::class . '::testDoublesMoney'        => [$money],
                DependencyChainSelectionTest::class . '::testFormatsDoubledMoney' => [$formatter],
                DependencyChainSelectionTest::class . '::testConsumesMoney'       => [$money],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Formatter', 'second');

        $selection = $selector->select($this->testsOf(DependencyChainSelectionTest::class), [$money, $formatter], [], []);

        $this->assertSame(
            $this->sorted([
                DependencyChainSelectionTest::class . '::testDoublesMoney',
                DependencyChainSelectionTest::class . '::testFormatsDoubledMoney',
                DependencyChainSelectionTest::class . '::testProducesMoney',
            ]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsATestThatDependsOnATestClassWithATestThatCanBeAffected(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $dependent  = ClassDependentSelectionTest::class . '::testFormatsAsWell';
        $dependedOn = UnrelatedSelectionTest::class . '::testFormats';

        $selector = $this->selectorRecordedFor(
            $directory,
            [
                $dependent  => [$formatter],
                $dependedOn => [$money],
            ],
            [$money, $formatter],
        );

        $this->writeSourceFile($directory, 'Money', 'second');

        $selection = $selector->select(
            $this->testsOf(ClassDependentSelectionTest::class, UnrelatedSelectionTest::class),
            [$money, $formatter],
            [],
            [],
        );

        $this->assertSame(
            $this->sorted([$dependent, $dependedOn]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsATestThatWasNeverRecorded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $selection = $this->selectorFor(
            $directory,
            [UnrelatedSelectionTest::class . '::testFormats' => [$money]],
            [$money],
        )->select($this->tests(), [$money], [], []);

        $this->assertSame(
            $this->sorted([
                SelectionTest::class . '::testConsumesMoney',
                SelectionTest::class . '::testProducesMoney',
                $this->phpt(),
            ]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsATestThatDidNotPassWhenItWasLastRun(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $testRunHistory = new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history');

        $testRunHistory->setStatus(
            TestRunHistoryId::fromTestClassAndMethodName(UnrelatedSelectionTest::class, 'testFormats'),
            TestStatus::failure('for the sake of this test'),
        );

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money], $testRunHistory)->select($this->tests(), [$money], [], []);

        $this->assertSame(
            $this->sorted([UnrelatedSelectionTest::class . '::testFormats', $this->phpt()]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsTheTestsThatDependOnAPathThatIsNamed(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $selection = $selector->select($this->tests(), [$money, $formatter], [], [], [$formatter]);

        $this->assertSame(
            $this->sorted([UnrelatedSelectionTest::class . '::testFormats', $this->phpt()]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsTheTestsThatDependOnAnythingBeneathADirectoryThatIsNamed(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $selection = $selector->select($this->tests(), [$money, $formatter], [], [], [$directory]);

        $this->assertCount(4, $selection->tests());
    }

    public function testDoesNotWorkOutWhatChangedWhenItIsNamed(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        /*
         * The file that changed is not the file that is named: what is named
         * is what the selection is made from.
         */
        $this->writeSourceFile($directory, 'Money', 'second');

        $selection = $selector->select($this->tests(), [$money, $formatter], [], [], [$formatter]);

        $this->assertSame(
            $this->sorted([UnrelatedSelectionTest::class . '::testFormats', $this->phpt()]),
            $this->sorted($selection->tests()),
        );
    }

    public function testRunsEveryTestWhenAPathThatIsNamedWasNotRecorded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money])->select(
            $this->tests(),
            [$money],
            [],
            [],
            [$directory . DIRECTORY_SEPARATOR . 'NotRecorded.php'],
        );

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('NotRecorded.php is not among the files that were recorded', $selection->reason());
    }

    public function testRunsEveryTestWhenASourceFileThatWasNotRecordedIsThere(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $added     = $this->writeSourceFile($directory, 'Added', 'first');

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money])->select($this->tests(), [$money, $added], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Added.php was not there', $selection->reason());
    }

    public function testDoesNotRunEveryTestWhenAFileThatIsReachedThroughChangesWasAdded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $formatter = $this->writeSourceFile($directory, 'Formatter', 'first');

        $selector = $this->selectorFor(
            $directory,
            [
                SelectionTest::class . '::testProducesMoney'    => [$money],
                SelectionTest::class . '::testConsumesMoney'    => [$money],
                UnrelatedSelectionTest::class . '::testFormats' => [$formatter],
            ],
            [$money, $formatter],
        );

        $added = $this->writeSourceFile($directory, 'Added', 'first');

        $this->writeSourceFile($directory, 'Formatter', 'second');

        $explanation = $selector->explain($this->tests(), [$money, $formatter, $added], [], [$money, $formatter, $added]);

        $this->assertFalse($explanation->isEverything());
        $this->assertSame(
            $this->sorted([UnrelatedSelectionTest::class . '::testFormats', $this->phpt()]),
            $this->sorted($explanation->testsThatAreRun()),
        );
        $this->assertSame([$added], $explanation->addedFilesThatAreReachedThroughChanges());
    }

    public function testDoesNotRunEveryTestWhenAWatchedFileThatIsReachedThroughChangesWasAdded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $added     = $this->writeSourceFile($directory, 'Helper', 'first');

        $explanation = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money])->explain($this->tests(), [$money], [$added], [$added]);

        $this->assertFalse($explanation->isEverything());
        $this->assertSame([$this->phpt()], $explanation->testsThatAreRun());
        $this->assertSame([$added], $explanation->addedFilesThatAreReachedThroughChanges());
    }

    public function testRunsEveryTestWhenAFileThatWasAddedIsNotReachedThroughChanges(): void
    {
        $directory  = $this->temporaryDirectory();
        $money      = $this->writeSourceFile($directory, 'Money', 'first');
        $added      = $this->writeSourceFile($directory, 'Added', 'first');
        $discovered = $this->writeSourceFile($directory, 'Discovered', 'first');

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money])->select($this->tests(), [$money, $added, $discovered], [], [$added]);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Discovered.php was not there', $selection->reason());
    }

    public function testRunsEveryTestWhenAFileThatIsReachedThroughChangesAndThatNoTestDependsOnChanged(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $untested  = $this->writeSourceFile($directory, 'Untested', 'first');

        $selector = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money, $untested]);

        $this->writeSourceFile($directory, 'Untested', 'second');

        $selection = $selector->select($this->tests(), [$money, $untested], [], [$money, $untested]);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Untested.php changed and no test is recorded as depending on it', $selection->reason());
    }

    public function testDoesNotRunEveryTestWhenAPathThatIsNamedIsAFileThatIsReachedThroughChangesThatWasNotRecorded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $added     = $this->writeSourceFile($directory, 'Added', 'first');

        $explanation = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money])->explain(
            $this->tests(),
            [$money, $added],
            [],
            [$money, $added],
            [$added],
        );

        $this->assertFalse($explanation->isEverything());
        $this->assertSame([$this->phpt()], $explanation->testsThatAreRun());
        $this->assertSame([$added], $explanation->addedFilesThatAreReachedThroughChanges());
    }

    public function testRunsEveryTestWhenAPathThatIsNamedIsAFileThatIsReachedThroughChangesAndThatNoTestDependsOn(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $untested  = $this->writeSourceFile($directory, 'Untested', 'first');

        $selection = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money, $untested])->select(
            $this->tests(),
            [$money, $untested],
            [],
            [$money, $untested],
            [$untested],
        );

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Untested.php is recorded, but no test is recorded as depending on it', $selection->reason());
    }

    public function testRunsEveryTestWhenWhatIsRecordedWasDerivedFromCoverageTargets(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $selection = $this->selectorFor(
            $directory,
            $this->everyTestDependsOn($money),
            [$money],
            null,
            Provenance::CoverageTargets,
        )->select($this->tests(), [$money], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('recorded from the code coverage targets the tests declare', $selection->reason());
    }

    public function testRunsEveryTestWhenWhatIsRecordedWasObservedWhileThisTestRunDerivesFromCoverageTargets(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $selection = $this->selectorFor(
            $directory,
            $this->everyTestDependsOn($money),
            [$money],
            null,
            Provenance::ObservedExecution,
            Provenance::CoverageTargets,
        )->select($this->tests(), [$money], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('recorded from what the tests executed', $selection->reason());
    }

    public function testRunsEveryTestWhenAFileThatWasExecutedOutsideOfTestsChanged(): void
    {
        $directory    = $this->temporaryDirectory();
        $money        = $this->writeSourceFile($directory, 'Money', 'first');
        $bootstrapped = $this->writeSourceFile($directory, 'Bootstrapped', 'first');

        $selector = $this->selectorThatKnowsWhatWasExecutedOutsideOfTests($directory, $money, $bootstrapped);

        $this->writeSourceFile($directory, 'Bootstrapped', 'second');

        $explanation = $selector->explain($this->tests(), [$money, $bootstrapped], [], []);

        $this->assertTrue($explanation->isEverything());
        $this->assertSame($bootstrapped . ' changed and was executed outside of any test', $explanation->reasonEverythingIsRun());
    }

    public function testRunsEveryTestWhenAFileThatWasExecutedOutsideOfTestsIsNamed(): void
    {
        $directory    = $this->temporaryDirectory();
        $money        = $this->writeSourceFile($directory, 'Money', 'first');
        $bootstrapped = $this->writeSourceFile($directory, 'Bootstrapped', 'first');

        $explanation = $this->selectorThatKnowsWhatWasExecutedOutsideOfTests($directory, $money, $bootstrapped)->explain(
            $this->tests(),
            [$money, $bootstrapped],
            [],
            [],
            [$bootstrapped],
        );

        $this->assertTrue($explanation->isEverything());
        $this->assertSame($bootstrapped . ' was executed outside of any test', $explanation->reasonEverythingIsRun());
    }

    public function testRunsEveryTestWhenAFileNoTestDependsOnChanged(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $untested  = $this->writeSourceFile($directory, 'Untested', 'first');

        $selector = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money, $untested]);

        $this->writeSourceFile($directory, 'Untested', 'second');

        $selection = $selector->select($this->tests(), [$money, $untested], [], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Untested.php changed and no test is recorded as depending on it', $selection->reason());
    }

    public function testRunsEveryTestWhenAWatchedFileNoTestDependsOnChanged(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');
        $helper    = $this->writeSourceFile($directory, 'Helper', 'first');

        $selector = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money, $helper]);

        $this->writeSourceFile($directory, 'Helper', 'second');

        $selection = $selector->select($this->tests(), [$money], [$helper], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Helper.php changed and no test is recorded as depending on it', $selection->reason());
    }

    public function testRunsEveryTestWhenAWatchedFileWasNotThereWhenWhatIsKnownWasRecorded(): void
    {
        $directory = $this->temporaryDirectory();
        $money     = $this->writeSourceFile($directory, 'Money', 'first');

        $selector = $this->selectorFor($directory, $this->everyTestDependsOn($money), [$money]);

        $helper = $this->writeSourceFile($directory, 'Helper', 'first');

        $selection = $selector->select($this->tests(), [$money], [$helper], []);

        $this->assertTrue($selection->isEverything());
        $this->assertStringContainsString('Helper.php was not there, or was not watched, when what is known was recorded', $selection->reason());
    }

    /**
     * @param non-empty-string $file
     *
     * @return array<non-empty-string, list<non-empty-string>>
     */
    private function everyTestDependsOn(string $file): array
    {
        $dependencies = [];

        foreach ($this->tests() as $test) {
            $dependencies[$test->valueObjectForEvents()->id()] = [$file];
        }

        return $dependencies;
    }

    /**
     * Every test is recorded as depending on the file its own class is
     * declared in as well: that is what makes a change to a test select it.
     *
     * @param array<non-empty-string, list<non-empty-string>> $dependencies
     * @param list<non-empty-string>                          $sourceFiles
     * @param Provenance                                      $recorded     where what an earlier test run recorded comes from
     * @param Provenance                                      $records      where what this test run records comes from
     */
    private function selectorFor(string $directory, array $dependencies, array $sourceFiles = [], ?TestRunHistory $testRunHistory = null, Provenance $recorded = Provenance::ObservedExecution, Provenance $records = Provenance::ObservedExecution): Selector
    {
        $file = new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions());

        if ($dependencies !== []) {
            $data = new DefaultTestImpactData;

            foreach ($dependencies as $test => $filesOfTest) {
                $data->record($test, array_merge($filesOfTest, $this->fileOfTestClassOf($test)));
            }

            $file->persistAndPrune($data, $recorded, $sourceFiles);
        }

        if ($testRunHistory === null) {
            $testRunHistory = new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history');
        }

        return new Selector($file, $records, $testRunHistory);
    }

    /**
     * Every test is recorded as depending on the file its own class is
     * declared in as well, whichever class that is.
     *
     * @param array<non-empty-string, list<non-empty-string>> $dependencies
     * @param list<non-empty-string>                          $sourceFiles
     */
    private function selectorRecordedFor(string $directory, array $dependencies, array $sourceFiles): Selector
    {
        $file = new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions());
        $data = new DefaultTestImpactData;

        foreach ($dependencies as $test => $filesOfTest) {
            $data->record($test, array_merge($filesOfTest, [$this->fileOf(explode('::', $test)[0])]));
        }

        $file->persistAndPrune($data, Provenance::ObservedExecution, $sourceFiles);

        return new Selector($file, Provenance::ObservedExecution, new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history'));
    }

    /**
     * @param non-empty-string $money
     * @param non-empty-string $bootstrapped
     */
    private function selectorThatKnowsWhatWasExecutedOutsideOfTests(string $directory, string $money, string $bootstrapped): Selector
    {
        $file = new TestImpactDataFile($directory, BaseDirectory::from($directory), $this->assumptions());
        $data = new DefaultTestImpactData;

        foreach ($this->everyTestDependsOn($money) as $test => $filesOfTest) {
            $data->record($test, array_merge($filesOfTest, $this->fileOfTestClassOf($test)));
        }

        $data->recordExecutedOutsideOfTests([$bootstrapped]);

        $file->persistAndPrune($data, Provenance::ObservedExecution, [$money, $bootstrapped]);

        return new Selector($file, Provenance::ObservedExecution, new DefaultTestRunHistory($directory . DIRECTORY_SEPARATOR . 'history'));
    }

    /**
     * @param list<ExplainedTest> $tests
     *
     * @return list<non-empty-string>
     */
    private function idsOf(array $tests): array
    {
        $ids = [];

        foreach ($tests as $test) {
            $ids[] = $test->test();
        }

        return $ids;
    }

    /**
     * @param class-string $className
     *
     * @return non-empty-string
     */
    private function fileOf(string $className): string
    {
        $file = new ReflectionClass($className)->getFileName();

        $this->assertIsString($file);
        $this->assertNotSame('', $file);

        return $file;
    }

    /**
     * @param class-string ...$classNames
     *
     * @return list<PhptTestCase|TestCase>
     */
    private function testsOf(string ...$classNames): array
    {
        $tests = [];

        foreach ($classNames as $className) {
            foreach (TestSuite::fromClassReflector(new ReflectionClass($className), $this->createStub(Emitter::class))->collect() as $test) {
                $tests[] = $test;
            }
        }

        return $tests;
    }

    /**
     * @return list<non-empty-string>
     */
    private function fileOfTestClassOf(string $test): array
    {
        $className = SelectionTest::class;

        if (str_starts_with($test, UnrelatedSelectionTest::class)) {
            $className = UnrelatedSelectionTest::class;
        }

        $file = new ReflectionClass($className)->getFileName();

        $this->assertIsString($file);
        $this->assertNotSame('', $file);

        return [$file];
    }

    /**
     * @return non-empty-string
     */
    private function phpt(): string
    {
        $phpt = realpath(__DIR__ . '/../../../_files/TestImpactAnalysis/test-that-declares-nothing.phpt');

        $this->assertIsString($phpt);
        $this->assertNotSame('', $phpt);

        return $phpt;
    }

    /**
     * A test that is not a test method is part of the tests that are
     * considered: nothing can be recorded for it, and it therefore has to be
     * run whatever changed.
     *
     * @return list<PhptTestCase|TestCase>
     */
    private function tests(): array
    {
        $tests = [];

        foreach ([SelectionTest::class, UnrelatedSelectionTest::class] as $className) {
            foreach (TestSuite::fromClassReflector(new ReflectionClass($className), $this->createStub(Emitter::class))->collect() as $test) {
                $tests[] = $test;
            }
        }

        $tests[] = new PhptTestCase($this->phpt());

        return $tests;
    }

    /**
     * @param list<non-empty-string> $tests
     *
     * @return list<non-empty-string>
     */
    private function sorted(array $tests): array
    {
        sort($tests);

        return $tests;
    }

    private function assumptions(): Assumptions
    {
        return Assumptions::from(
            BaseDirectory::fromWorkingDirectory(),
            ExecutionSettings::from(BaseDirectory::fromWorkingDirectory(), DefaultConfiguration::create()->php(), [], [], false, false, false, false),
            new Source(
                null,
                false,
                FilterDirectoryCollection::fromArray([]),
                FilterFileCollection::fromArray([]),
                FilterDirectoryCollection::fromArray([]),
                FilterFileCollection::fromArray([]),
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                false,
                [
                    'functions' => [],
                    'methods'   => [],
                ],
                false,
                false,
                false,
                true,
            ),
            new AddedFilesAreReachedThroughChanges(
                FilterDirectoryCollection::fromArray([]),
                FilterFileCollection::fromArray([]),
                FilterDirectoryCollection::fromArray([]),
                FilterFileCollection::fromArray([]),
            ),
            [],
        );
    }

    /**
     * @return non-empty-string
     */
    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-selector-' . uniqid();

        mkdir($directory);

        $resolved = realpath($directory);

        $this->assertIsString($resolved);
        $this->assertNotSame('', $resolved);

        $this->directories[] = $resolved;

        return $resolved;
    }

    /**
     * @return non-empty-string
     */
    private function writeSourceFile(string $directory, string $name, string $contents): string
    {
        $file = $directory . DIRECTORY_SEPARATOR . $name . '.php';

        file_put_contents($file, '<?php declare(strict_types=1); // ' . $contents . PHP_EOL);

        return $file;
    }
}
