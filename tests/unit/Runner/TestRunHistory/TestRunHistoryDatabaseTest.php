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
use const SQLITE3_ASSOC;
use function chmod;
use function file_get_contents;
use function file_put_contents;
use function is_file;
use function is_readable;
use function is_writable;
use function mkdir;
use function rmdir;
use function str_repeat;
use function strlen;
use function substr;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\FileCannotBeWrittenException;
use SQLite3;
use SQLite3Result;
use SQLite3Stmt;

#[CoversClass(TestRunHistoryDatabase::class)]
#[Medium]
#[Group('test-runner')]
#[Group('test-runner/test-run-history')]
final class TestRunHistoryDatabaseTest extends TestCase
{
    private string $file;

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function contentsThatAreNotADatabase(): array
    {
        return [
            'test run history as it was written by PHPUnit 13' => ['{"version":2,"defects":{"Test::testOne":7},"times":{"Test::testOne":1.5}}'],
            'longer than the header of a database'             => [str_repeat('not a database ', 1000)],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{string}>
     */
    public static function choiceSequencesThatCannotBeUsed(): array
    {
        return [
            'not JSON'                         => ['invalid'],
            'not an array'                     => ['1'],
            'not a list'                       => ['{"a":[1]}'],
            'choice sequence is not an array'  => ['[0,11]'],
            'choice sequence is not a list'    => ['[{"a":1}]'],
            'choice is negative'               => ['[[0,-1]]'],
            'choice is not an integer'         => ['[[0,"1"]]'],
            'one of two choice sequences only' => ['[[0],[0,-1]]'],
        ];
    }

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-run-history-database-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach ([$this->file, $this->file . '-journal'] as $file) {
            if (is_file($file)) {
                chmod($file, 0o600);
                unlink($file);
            }
        }
    }

    public function testNothingIsLoadedWhenThereIsNoFile(): void
    {
        $this->assertNull(new TestRunHistoryDatabase($this->file)->load());
        $this->assertFileDoesNotExist($this->file);
    }

    public function testLoadsWhatWasAdded(): void
    {
        $this->add(
            ['Test::testOne' => 7, 'Test::testTwo' => 0],
            ['Test::testOne' => 1.5, 'Test::testTwo' => 0.0, 'Test' => 0.25],
            ['Test::testOne' => [[0, 11], [3]]],
        );

        $this->assertSame(
            [
                'defects'         => ['Test::testOne' => 7],
                'times'           => ['Test::testOne' => 1.5, 'Test::testTwo' => 0.0, 'Test' => 0.25],
                'counterexamples' => ['Test::testOne' => [[0, 11], [3]]],
            ],
            $this->load(),
        );
    }

    public function testEachTestRunIsAddedAndNothingIsModified(): void
    {
        $this->add(['Test::testOne' => 7], ['Test::testOne' => 1.0]);

        $before = $this->rows('SELECT * FROM result');

        $this->add(['Test::testOne' => 0], ['Test::testOne' => 2.0], complete: true);

        $this->assertSame(
            [
                ...$before,
                ['test_id' => 1, 'run_id' => 2, 'status' => 0, 'duration' => 2.0],
            ],
            $this->rows('SELECT * FROM result ORDER BY run_id'),
        );

        $this->assertSame(
            [
                ['id' => 1, 'complete' => 0],
                ['id' => 2, 'complete' => 1],
            ],
            $this->rows('SELECT id, complete FROM run ORDER BY id'),
        );
    }

    public function testTestThatPassedAfterItFailedIsNotADefect(): void
    {
        $this->add(['Test::testOne' => 7]);
        $this->add(['Test::testOne' => 0]);

        $this->assertSame([], $this->load()['defects']);
    }

    public function testDurationOfTestThatWasSkippedIsTheOneThatWasRecordedBefore(): void
    {
        $this->add(['Test::testOne' => 0], ['Test::testOne' => 1.5], complete: true);
        $this->add(['Test::testOne' => 1], complete: true);

        $this->assertSame(['Test::testOne' => 1], $this->load()['defects']);
        $this->assertSame(['Test::testOne' => 1.5], $this->load()['times']);
    }

    public function testStatusOfTestForWhichOnlyADurationWasRecordedIsTheOneThatWasRecordedBefore(): void
    {
        $this->add(['Test::testOne' => 7]);
        $this->add([], ['Test::testOne' => 1.5]);

        $this->assertSame(['Test::testOne' => 7], $this->load()['defects']);
    }

    public function testCounterexamplesAreReplacedAndForgotten(): void
    {
        $this->add([], [], ['Test::testOne' => [[1]], 'Test::testTwo' => [[2]]]);
        $this->add([], [], ['Test::testOne' => [[3]], 'Test::testTwo' => []]);

        $this->assertSame(['Test::testOne' => [[3]]], $this->load()['counterexamples']);
    }

    public function testTestThatWasNotRunByTheLastCompleteTestRunNoLongerExists(): void
    {
        $this->add(['Test::testGone' => 7], ['Test::testGone' => 1.0], ['Test::testGone' => [[1]]]);
        $this->add(['Test::testOne' => 7], complete: true);
        $this->add(['Test::testNew' => 8]);

        $this->assertSame(
            [
                'defects'         => ['Test::testOne' => 7, 'Test::testNew' => 8],
                'times'           => [],
                'counterexamples' => [],
            ],
            $this->load(),
        );
    }

    #[DataProvider('contentsThatAreNotADatabase')]
    #[TestDox('File that is not a database is not loaded, and is replaced: $_dataName')]
    public function testFileThatIsNotADatabaseIsNotLoadedAndIsReplaced(string $contents): void
    {
        file_put_contents($this->file, $contents);

        $this->assertNull(new TestRunHistoryDatabase($this->file)->load());
        $this->assertStringEqualsFile($this->file, $contents);

        $this->add(['Test::testOne' => 8]);

        $this->assertSame(['Test::testOne' => 8], $this->load()['defects']);
    }

    public function testDatabaseThatIsDamagedIsNotLoadedAndIsReplaced(): void
    {
        $times = [];

        for ($i = 0; $i < 1000; $i++) {
            $times['Test::test' . $i] = 1.0;
        }

        $this->add([], $times);

        $contents = (string) file_get_contents($this->file);

        file_put_contents($this->file, substr($contents, 0, 4096) . str_repeat("\xff", strlen($contents) - 4096));

        $this->assertNull(new TestRunHistoryDatabase($this->file)->load());

        $this->add(['Test::testOne' => 8]);

        $this->assertSame(['Test::testOne' => 8], $this->load()['defects']);
        $this->assertSame([], $this->load()['times']);
    }

    public function testDatabaseOfAnotherVersionIsNotLoadedAndIsReplaced(): void
    {
        $database = new SQLite3($this->file);
        $database->exec('CREATE TABLE run (something TEXT); CREATE TABLE "with "" quote" (id INTEGER PRIMARY KEY AUTOINCREMENT); PRAGMA user_version = 99');
        $database->close();

        $this->assertNull(new TestRunHistoryDatabase($this->file)->load());

        $this->add(['Test::testOne' => 8]);

        $this->assertSame(['Test::testOne' => 8], $this->load()['defects']);
        $this->assertSame(
            [['name' => 'counterexample'], ['name' => 'result'], ['name' => 'run'], ['name' => 'test']],
            $this->rows("SELECT name FROM sqlite_master WHERE type = 'table' AND name <> 'sqlite_sequence' ORDER BY name"),
        );
    }

    #[DataProvider('choiceSequencesThatCannotBeUsed')]
    #[TestDox('Counterexamples that cannot be used are ignored: $_dataName')]
    public function testCounterexamplesThatCannotBeUsedAreIgnored(string $choiceSequences): void
    {
        $this->add([], [], ['Test::testOne' => [[1]], 'Test::testTwo' => [[2]]]);

        $database  = new SQLite3($this->file);
        $statement = $database->prepare('UPDATE counterexample SET choice_sequences = :choices WHERE test_id = 1');

        $this->assertInstanceOf(SQLite3Stmt::class, $statement);

        $statement->bindValue(':choices', $choiceSequences);
        $statement->execute();
        $database->close();

        $this->assertSame(['Test::testTwo' => [[2]]], $this->load()['counterexamples']);
    }

    public function testDatabaseThatIsLockedIsNotReplaced(): void
    {
        $this->add(['Test::testOne' => 7]);

        $database = new SQLite3($this->file);
        $database->exec('BEGIN IMMEDIATE');

        try {
            new TestRunHistoryDatabase($this->file, 1)->add(['Test::testOne' => 0], [], [], false);

            $this->fail('A database that is locked cannot be written to');
        } catch (FileCannotBeWrittenException $e) {
            $this->assertSame('File "' . $this->file . '" cannot be written', $e->getMessage());
        } finally {
            $database->exec('ROLLBACK');
            $database->close();
        }

        $this->assertSame(['Test::testOne' => 7], $this->load()['defects']);
    }

    public function testDatabaseThatCannotBeReadIsNotLoaded(): void
    {
        $this->add(['Test::testOne' => 7]);

        chmod($this->file, 0o000);

        if (is_readable($this->file)) {
            $this->markTestSkipped('The permissions of a file do not prevent reading it');
        }

        $this->assertNull(new TestRunHistoryDatabase($this->file)->load());
    }

    public function testFileThatIsNotADatabaseAndCannotBeWrittenIsNotReplaced(): void
    {
        file_put_contents($this->file, 'not a database');
        chmod($this->file, 0o444);

        if (is_writable($this->file)) {
            $this->markTestSkipped('The permissions of a file do not prevent writing it');
        }

        try {
            $this->add(['Test::testOne' => 7]);

            $this->fail('A file that cannot be written must not be replaced');
        } catch (FileCannotBeWrittenException) {
            $this->assertStringEqualsFile($this->file, 'not a database');
        }
    }

    public function testCannotBeWrittenWhereADirectoryIs(): void
    {
        mkdir($this->file);

        $this->expectException(FileCannotBeWrittenException::class);

        try {
            $this->add(['Test::testOne' => 7]);
        } finally {
            rmdir($this->file);
        }
    }

    public function testCannotBeWrittenWhenTheDirectoryCannotBeCreated(): void
    {
        file_put_contents($this->file, '');

        $this->expectException(DirectoryDoesNotExistException::class);

        new TestRunHistoryDatabase($this->file . DIRECTORY_SEPARATOR . 'directory' . DIRECTORY_SEPARATOR . 'file')->add(['Test::testOne' => 7], [], [], false);
    }

    public function testOldTestRunsAreDeletedWhenWhatTheyRecordedIsNoLongerNeeded(): void
    {
        $this->add(['Test::testGone' => 7], [], ['Test::testGone' => [[1]]]);

        for ($i = 0; $i < 123; $i++) {
            $this->add(['Test::testOne' => 0], complete: true);
        }

        $this->assertSame([['runs' => 124]], $this->rows('SELECT COUNT(*) AS runs FROM run'));

        $this->add(['Test::testOne' => 7]);

        $this->assertSame([['first' => 26, 'last' => 125, 'runs' => 100]], $this->rows('SELECT MIN(id) AS first, MAX(id) AS last, COUNT(*) AS runs FROM run'));
        $this->assertSame([['results' => 100]], $this->rows('SELECT COUNT(*) AS results FROM result'));
        $this->assertSame([], $this->rows('SELECT * FROM counterexample'));
        $this->assertSame([['name' => 'Test::testOne']], $this->rows('SELECT name FROM test'));
        $this->assertSame(['Test::testOne' => 7], $this->load()['defects']);
    }

    public function testWhatIsKnownAboutATestIsKeptNoMatterHowManyTestRunsDidNotRunIt(): void
    {
        $this->add(['Test::testOne' => 0, 'Test::testTwo' => 0], ['Test::testOne' => 1.5, 'Test::testTwo' => 2.5], ['Test::testOne' => [[1]]], true);
        $this->add(['Test::testOne' => 1], complete: true);
        $this->add(['Test::testTwo' => 7]);

        for ($i = 0; $i < 300; $i++) {
            $this->add(['Test::testThree' => 8]);
        }

        $this->assertSame(
            [
                'defects'         => ['Test::testOne' => 1, 'Test::testTwo' => 7, 'Test::testThree' => 8],
                'times'           => ['Test::testOne' => 1.5, 'Test::testTwo' => 2.5],
                'counterexamples' => ['Test::testOne' => [[1]]],
            ],
            $this->load(),
        );
        $this->assertLessThan(130, $this->rows('SELECT COUNT(*) AS runs FROM run')[0]['runs']);
    }

    public function testOldTestRunsThatAreStillNeededDoNotCauseACleanupEachTimeATestRunIsAdded(): void
    {
        for ($i = 0; $i < 250; $i++) {
            $this->add(['Test::test' . $i => 7]);
        }

        $this->assertSame([['runs' => 250]], $this->rows('SELECT COUNT(*) AS runs FROM run'));

        $this->add(['Test::testOne' => 7], complete: true);

        // everything that was recorded before is no longer needed, but is not
        // deleted until the next cleanup
        $this->assertSame([['runs' => 251]], $this->rows('SELECT COUNT(*) AS runs FROM run'));
        $this->assertSame(['Test::testOne' => 7], $this->load()['defects']);

        for ($i = 0; $i < 24; $i++) {
            $this->add(['Test::testOne' => 7]);
        }

        $this->assertSame([['runs' => 100]], $this->rows('SELECT COUNT(*) AS runs FROM run'));
    }

    /**
     * @param array<string, int>                          $statuses
     * @param array<string, float>                        $times
     * @param array<string, list<list<non-negative-int>>> $counterexamples
     */
    private function add(array $statuses, array $times = [], array $counterexamples = [], bool $complete = false): void
    {
        new TestRunHistoryDatabase($this->file)->add($statuses, $times, $counterexamples, $complete);
    }

    /**
     * @return array{defects: array<string, positive-int>, times: array<string, float>, counterexamples: array<string, non-empty-list<list<non-negative-int>>>}
     */
    private function load(): array
    {
        $data = new TestRunHistoryDatabase($this->file)->load();

        $this->assertNotNull($data);

        return $data;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $sql): array
    {
        $database = new SQLite3($this->file);
        $result   = $database->query($sql);
        $rows     = [];

        $this->assertInstanceOf(SQLite3Result::class, $result);

        while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
            $rows[] = $row;
        }

        $database->close();

        return $rows;
    }
}
