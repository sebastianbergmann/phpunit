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
use function is_file;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\FileCannotBeWrittenException;

#[CoversClass(DefaultTestRunHistory::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/test-run-history')]
final class DefaultTestRunHistoryTest extends TestCase
{
    private array $filesToClean = [];

    protected function tearDown(): void
    {
        foreach ($this->filesToClean as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    public function testConstructorAppendsDefaultFilenameWhenPathIsDirectory(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir());

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $cache->setStatus($id, TestStatus::failure('failure'));
        $cache->setTime($id, 1.5);

        $expectedFile         = sys_get_temp_dir() . DIRECTORY_SEPARATOR . '.phpunit.result.cache';
        $this->filesToClean[] = $expectedFile;

        $cache->persist();

        $this->assertFileExists($expectedFile);

        $loaded = new DefaultTestRunHistory(sys_get_temp_dir());
        $loaded->load();

        $this->assertTrue($loaded->status($id)->isFailure());
        $this->assertSame(1.5, $loaded->time($id));
    }

    public function testSetStatusIgnoresSuccessStatus(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-success.cache');
        $id    = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $cache->setStatus($id, TestStatus::success());

        $this->assertTrue($cache->status($id)->isUnknown());
    }

    public function testRemoveDeletesStatus(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-remove.cache');
        $id    = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $cache->setStatus($id, TestStatus::failure('failure'));

        $cache->remove($id);

        $this->assertTrue($cache->status($id)->isUnknown());
    }

    public function testRemoveIgnoresUnknownId(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-remove.cache');
        $id    = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $cache->remove($id);

        $this->assertTrue($cache->status($id)->isUnknown());
    }

    public function testLoadReturnsEarlyWhenFileDoesNotExist(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-nonexistent-' . uniqid() . '.cache');

        $cache->load();

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $this->assertTrue($cache->status($id)->isUnknown());
    }

    public function testPersistThrowsExceptionWhenDirectoryCannotBeCreated(): void
    {
        $file                 = tempnam(sys_get_temp_dir(), 'phpunit-cache-');
        $this->filesToClean[] = $file;

        // Use a regular file as parent directory — mkdir will fail because the parent is not a directory
        $cache = new DefaultTestRunHistory($file . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . '.phpunit.result.cache');

        $cache->setTime(TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne'), 1.0);

        $this->expectException(DirectoryDoesNotExistException::class);

        $cache->persist();
    }

    public function testPersistThrowsExceptionWhenFileCannotBeWritten(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-cache-' . uniqid();

        $cache = new DefaultTestRunHistory($directory);

        $cache->setTime(TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne'), 1.0);

        // a file cannot be written where a directory is
        mkdir($directory);

        try {
            $this->expectException(FileCannotBeWrittenException::class);
            $this->expectExceptionMessageIsOrContains('File "' . $directory . '" cannot be written');

            $cache->persist();
        } finally {
            rmdir($directory);
        }
    }

    public function testPersistKeepsResultsRecordedByConcurrentTestRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-concurrent-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $idA = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testA');
        $idB = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testB');

        $one = new DefaultTestRunHistory($file);
        $one->load();
        $one->setStatus($idA, TestStatus::failure('failure in A'));
        $one->setTime($idA, 1.0);

        $other = new DefaultTestRunHistory($file);
        $other->setStatus($idB, TestStatus::error('error in B'));
        $other->setTime($idB, 2.0);
        $other->persist();

        $one->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($idA)->isFailure());
        $this->assertSame(1.0, $loaded->time($idA));
        $this->assertTrue($loaded->status($idB)->isError());
        $this->assertSame(2.0, $loaded->time($idB));
    }

    public function testPersistPropagatesRemovalsWhenThereWasAConcurrentTestRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-concurrent-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $idA = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testA');
        $idB = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testB');

        $seed = new DefaultTestRunHistory($file);
        $seed->setStatus($idA, TestStatus::failure('failed in previous run'));
        $seed->persist();

        $one = new DefaultTestRunHistory($file);
        $one->load();
        $one->remove($idA);

        $other = new DefaultTestRunHistory($file);
        $other->load();
        $other->setStatus($idB, TestStatus::error('error in B'));
        $other->persist();

        $one->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($idA)->isUnknown());
        $this->assertTrue($loaded->status($idB)->isError());
    }

    public function testPersistAndPruneDropsEntriesNotTouchedInThisRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-prune-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $idStale   = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testGone');
        $idCurrent = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testStillExists');

        $seed = new DefaultTestRunHistory($file);
        $seed->setStatus($idStale, TestStatus::failure('failed before it was deleted'));
        $seed->setTime($idStale, 1.0);
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();
        $cache->setStatus($idCurrent, TestStatus::failure('still failing'));
        $cache->setTime($idCurrent, 2.0);
        $cache->persistAndPrune();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($idStale)->isUnknown());
        $this->assertSame(0.0, $loaded->time($idStale));
        $this->assertTrue($loaded->status($idCurrent)->isFailure());
        $this->assertSame(2.0, $loaded->time($idCurrent));
    }

    public function testPersistAndPruneKeepsTimeOfTestThatWasSkippedInThisRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-prune-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testSkippedThisTime');

        $seed = new DefaultTestRunHistory($file);
        $seed->setTime($id, 5.0);
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();
        $cache->setStatus($id, TestStatus::skipped('not applicable'));
        $cache->persistAndPrune();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($id)->isSkipped());
        $this->assertSame(5.0, $loaded->time($id));
    }

    public function testPersistAndPruneKeepsTimeOfTestThatPassedInThisRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-prune-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testFixed');

        $seed = new DefaultTestRunHistory($file);
        $seed->setStatus($id, TestStatus::failure('failed in previous run'));
        $seed->setTime($id, 5.0);
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();
        $cache->remove($id);
        $cache->setTime($id, 1.0);
        $cache->persistAndPrune();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->status($id)->isUnknown());
        $this->assertSame(1.0, $loaded->time($id));
    }

    public function testHasTimeOnlyForATestWhoseTimeWasRecorded(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-has-time-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $recorded    = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testA');
        $notRecorded = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testB');

        // A test that took less than half a millisecond is recorded as 0.0,
        // which is also what time() returns for a test that was not recorded
        $cache = new DefaultTestRunHistory($file);
        $cache->setTime($recorded, 0.0);

        $this->assertTrue($cache->hasTime($recorded));
        $this->assertFalse($cache->hasTime($notRecorded));

        $cache->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertTrue($loaded->hasTime($recorded));
        $this->assertSame(0.0, $loaded->time($recorded));
        $this->assertFalse($loaded->hasTime($notRecorded));
        $this->assertSame(0.0, $loaded->time($notRecorded));
    }

    public function testRemembersAndForgetsTheCounterexamplesOfAProperty(): void
    {
        $cache = new DefaultTestRunHistory(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-counterexample.cache');
        $id    = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testProperty');

        $this->assertSame([], $cache->counterexamples($id));

        $cache->setCounterexamples($id, [[0, 11]]);

        $this->assertSame([[0, 11]], $cache->counterexamples($id));

        $cache->removeCounterexamples($id);

        $this->assertSame([], $cache->counterexamples($id));
    }

    public function testPersistsAndLoadsCounterexamples(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-counterexamples-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testProperty');

        $cache = new DefaultTestRunHistory($file);
        $cache->setCounterexamples($id, [[0, 11]]);
        $cache->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertSame([[0, 11]], $loaded->counterexamples($id));
    }

    public function testPersistAndPruneKeepsCounterexampleOfPropertyThatRanInThisRunAndDropsTheOthers(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-prune-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $idStale   = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testGone');
        $idSkipped = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testSkippedThisTime');
        $idNew     = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testFalsifiedThisTime');

        $seed = new DefaultTestRunHistory($file);
        $seed->setCounterexamples($idStale, [[1]]);
        $seed->setCounterexamples($idSkipped, [[2]]);
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->load();
        $cache->setStatus($idSkipped, TestStatus::skipped('not applicable'));
        $cache->setCounterexamples($idNew, [[3]]);
        $cache->persistAndPrune();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertSame([], $loaded->counterexamples($idStale));
        $this->assertSame([[2]], $loaded->counterexamples($idSkipped));
        $this->assertSame([[3]], $loaded->counterexamples($idNew));
    }

    public function testPersistKeepsCounterexamplesRecordedByConcurrentTestRun(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-concurrent-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $idA = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testA');
        $idB = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testB');
        $idC = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testC');

        $seed = new DefaultTestRunHistory($file);
        $seed->setCounterexamples($idB, [[2]]);
        $seed->persist();

        $one = new DefaultTestRunHistory($file);
        $one->load();
        $one->setCounterexamples($idA, [[1]]);
        $one->removeCounterexamples($idB);

        $other = new DefaultTestRunHistory($file);
        $other->load();
        $other->setCounterexamples($idC, [[3]]);
        $other->persist();

        $one->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertSame([[1]], $loaded->counterexamples($idA));
        $this->assertSame([], $loaded->counterexamples($idB));
        $this->assertSame([[3]], $loaded->counterexamples($idC));
    }

    public function testPersistDoesNotCreateAFileWhenNothingWasRecorded(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-nothing-recorded-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $cache = new DefaultTestRunHistory($file);
        $cache->persist();
        $cache->persistAndPrune();

        $this->assertFileDoesNotExist($file);
    }

    public function testPersistDoesNotPersistAgainWhatWasAlreadyPersisted(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-persisted-twice-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $one = new DefaultTestRunHistory($file);
        $one->setTime($id, 1.0);
        $one->persist();

        $other = new DefaultTestRunHistory($file);
        $other->setTime($id, 2.0);
        $other->persist();

        $one->persist();

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertSame(2.0, $loaded->time($id));
    }

    public function testLoadReplacesWhatWasRecordedButNotPersisted(): void
    {
        $file                 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-load-' . uniqid() . '.cache';
        $this->filesToClean[] = $file;

        $id = TestRunHistoryId::fromTestClassAndMethodName(self::class, 'testOne');

        $seed = new DefaultTestRunHistory($file);
        $seed->setTime($id, 1.0);
        $seed->persist();

        $cache = new DefaultTestRunHistory($file);
        $cache->setTime($id, 2.0);
        $cache->setStatus($id, TestStatus::failure('failure'));
        $cache->load();
        $cache->persist();

        $this->assertSame(1.0, $cache->time($id));
        $this->assertTrue($cache->status($id)->isUnknown());

        $loaded = new DefaultTestRunHistory($file);
        $loaded->load();

        $this->assertSame(1.0, $loaded->time($id));
        $this->assertTrue($loaded->status($id)->isUnknown());
    }
}
