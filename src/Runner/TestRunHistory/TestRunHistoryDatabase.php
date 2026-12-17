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

use const LOCK_EX;
use const LOCK_UN;
use const SQLITE3_ASSOC;
use const SQLITE3_FLOAT;
use const SQLITE3_INTEGER;
use const SQLITE3_NULL;
use const SQLITE3_OPEN_CREATE;
use const SQLITE3_OPEN_READONLY;
use const SQLITE3_OPEN_READWRITE;
use const SQLITE3_TEXT;
use function array_filter;
use function array_is_list;
use function array_key_exists;
use function array_keys;
use function assert;
use function dirname;
use function fclose;
use function flock;
use function fopen;
use function ftruncate;
use function is_array;
use function is_file;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function sprintf;
use function str_replace;
use function stream_get_contents;
use function time;
use Exception;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\FileCannotBeWrittenException;
use PHPUnit\Util\Filesystem;
use SQLite3;
use SQLite3Exception;
use SQLite3Result;
use SQLite3Stmt;

/**
 * Each test run adds what it recorded to the database. What is there is never
 * modified, it is only deleted when it is old and no longer needed.
 *
 * What is known about a test is therefore spread over the test runs that ran
 * it: a test run that skipped the test recorded a status for it, for instance,
 * but no duration, and the duration recorded by an earlier test run is still
 * the one that is known.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestRunHistoryDatabase
{
    private const int VERSION                              = 1;
    private const int NUMBER_OF_TEST_RUNS_TO_KEEP          = 100;
    private const int NUMBER_OF_TEST_RUNS_BETWEEN_CLEANUPS = 25;

    /**
     * @see https://www.sqlite.org/rescode.html#corrupt
     */
    private const int SQLITE_CORRUPT = 11;

    /**
     * @see https://www.sqlite.org/rescode.html#notadb
     */
    private const int SQLITE_NOTADB = 26;

    /**
     * @see https://www.sqlite.org/fileformat.html#magic_header_string
     */
    private const string SQLITE_HEADER = "SQLite format 3\0";

    private const string SCHEMA = <<<'SQL'
CREATE TABLE run (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    recorded_at INTEGER NOT NULL,
    complete    INTEGER NOT NULL
);

CREATE TABLE test (
    id   INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE
);

CREATE TABLE result (
    test_id  INTEGER NOT NULL,
    run_id   INTEGER NOT NULL,
    status   INTEGER,
    duration REAL,
    PRIMARY KEY (test_id, run_id)
) WITHOUT ROWID;

CREATE TABLE counterexample (
    test_id          INTEGER NOT NULL,
    run_id           INTEGER NOT NULL,
    choice_sequences TEXT NOT NULL,
    PRIMARY KEY (test_id, run_id)
) WITHOUT ROWID;
SQL;
    private string $filename;

    /**
     * @var positive-int
     */
    private int $timeoutInMilliseconds;

    /**
     * @param positive-int $timeoutInMilliseconds how long to wait for another test run that uses the database
     */
    public function __construct(string $filename, int $timeoutInMilliseconds = 5000)
    {
        $this->filename              = $filename;
        $this->timeoutInMilliseconds = $timeoutInMilliseconds;
    }

    /**
     * Returns what is known about the tests, or null when there is no
     * database that can be used.
     *
     * A test that was not run by the last test run that ran every test there
     * is, nor by a test run after that one, no longer exists.
     *
     * @return ?array{defects: array<string, positive-int>, times: array<string, float>, counterexamples: array<string, non-empty-list<list<non-negative-int>>>}
     */
    public function load(): ?array
    {
        if (!is_file($this->filename)) {
            return null;
        }

        try {
            $database = $this->open(SQLITE3_OPEN_READONLY);
        } catch (Exception) {
            return null;
        }

        try {
            if ($database->querySingle('PRAGMA user_version') !== self::VERSION) {
                return null;
            }

            // all that is read must be from before, or all from after, another
            // test run adds what it recorded
            $database->exec('BEGIN');

            $idOfLastCompleteTestRun = $this->idOfLastCompleteTestRun($database);

            [$defects, $times] = $this->loadResults($database, $idOfLastCompleteTestRun);

            return [
                'defects'         => $defects,
                'times'           => $times,
                'counterexamples' => $this->loadCounterexamples($database, $idOfLastCompleteTestRun),
            ];
        } catch (SQLite3Exception) {
            return null;
        } finally {
            $database->close();
        }
    }

    /**
     * @param array<string, int>                          $statuses
     * @param array<string, float>                        $times
     * @param array<string, list<list<non-negative-int>>> $counterexamples an empty list when the counterexamples of a property are no longer needed
     * @param bool                                        $complete        whether the test run ran every test there is
     *
     * @throws DirectoryDoesNotExistException
     * @throws FileCannotBeWrittenException
     */
    public function add(array $statuses, array $times, array $counterexamples, bool $complete): void
    {
        if (!Filesystem::createDirectory(dirname($this->filename))) {
            throw new DirectoryDoesNotExistException(dirname($this->filename));
        }

        try {
            try {
                $this->addTestRun($statuses, $times, $counterexamples, $complete);
            } catch (SQLite3Exception $e) {
                if ($e->getCode() !== self::SQLITE_NOTADB && $e->getCode() !== self::SQLITE_CORRUPT) {
                    throw $e;
                }

                $this->empty($e->getCode() === self::SQLITE_CORRUPT);
                $this->addTestRun($statuses, $times, $counterexamples, $complete);
            }
        } catch (Exception) {
            throw new FileCannotBeWrittenException($this->filename);
        }
    }

    /**
     * @throws Exception
     */
    private function open(int $flags): SQLite3
    {
        $database = new SQLite3($this->filename, $flags);

        $database->enableExceptions(true);
        $database->busyTimeout($this->timeoutInMilliseconds);

        return $database;
    }

    /**
     * An empty file is an empty database.
     *
     * The file is emptied, and not deleted, because another test run may have
     * come to the same conclusion about it at the same time, and may have
     * begun to use it since.
     *
     * @throws FileCannotBeWrittenException
     */
    private function empty(bool $evenWhenItIsADatabase): void
    {
        $handle = @fopen($this->filename, 'c+');

        if ($handle === false) {
            throw new FileCannotBeWrittenException($this->filename);
        }

        flock($handle, LOCK_EX);

        if ($evenWhenItIsADatabase || stream_get_contents($handle, 16) !== self::SQLITE_HEADER) {
            ftruncate($handle, 0);
        }

        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * The database is closed explicitly: the stack trace of an exception may
     * refer to it, which would keep it open, and locked, when the test run is
     * added once more.
     *
     * @param array<string, int>                          $statuses
     * @param array<string, float>                        $times
     * @param array<string, list<list<non-negative-int>>> $counterexamples
     *
     * @throws Exception
     */
    private function addTestRun(array $statuses, array $times, array $counterexamples, bool $complete): void
    {
        $database = $this->open(SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);

        try {
            // Waiting until the data has reached the disk can take a long time
            // on some filesystems, and it only matters when the operating
            // system crashes. A database that is damaged by that is replaced.
            $database->exec('PRAGMA synchronous = OFF');
            $database->exec('BEGIN IMMEDIATE');

            $this->createTablesUnlessTheyExist($database);

            $runId = $this->insertTestRun($database, $statuses, $times, $counterexamples, $complete);

            // looking for what is no longer needed is expensive
            if ($runId % self::NUMBER_OF_TEST_RUNS_BETWEEN_CLEANUPS === 0) {
                $this->deleteWhatIsNoLongerNeeded($database);
            }

            $database->exec('COMMIT');
        } finally {
            $database->close();
        }
    }

    /**
     * @param array<string, int>                          $statuses
     * @param array<string, float>                        $times
     * @param array<string, list<list<non-negative-int>>> $counterexamples
     *
     * @throws SQLite3Exception
     */
    private function insertTestRun(SQLite3 $database, array $statuses, array $times, array $counterexamples, bool $complete): int
    {
        $database->exec(
            sprintf(
                'INSERT INTO run (recorded_at, complete) VALUES (%d, %d)',
                time(),
                (int) $complete,
            ),
        );

        $runId                = $database->lastInsertRowID();
        $insertTest           = $this->prepare($database, 'INSERT OR IGNORE INTO test (name) VALUES (:name)');
        $insertResult         = $this->prepare($database, 'INSERT INTO result (test_id, run_id, status, duration) SELECT id, :run, :status, :duration FROM test WHERE name = :name');
        $insertCounterexample = $this->prepare($database, 'INSERT INTO counterexample (test_id, run_id, choice_sequences) SELECT id, :run, :choices FROM test WHERE name = :name');

        $insertResult->bindValue(':run', $runId, SQLITE3_INTEGER);
        $insertCounterexample->bindValue(':run', $runId, SQLITE3_INTEGER);

        // a result is added for each test about which something was recorded,
        // this is what tells the tests that were run apart from those that
        // were not
        foreach (array_keys($statuses + $times + $counterexamples) as $test) {
            $insertTest->bindValue(':name', $test, SQLITE3_TEXT);
            $insertTest->execute();

            $insertResult->bindValue(':name', $test, SQLITE3_TEXT);
            $insertResult->bindValue(':status', null, SQLITE3_NULL);
            $insertResult->bindValue(':duration', null, SQLITE3_NULL);

            if (array_key_exists($test, $statuses)) {
                $insertResult->bindValue(':status', $statuses[$test], SQLITE3_INTEGER);
            }

            if (array_key_exists($test, $times)) {
                $insertResult->bindValue(':duration', $times[$test], SQLITE3_FLOAT);
            }

            $insertResult->execute();

            if (array_key_exists($test, $counterexamples)) {
                $insertCounterexample->bindValue(':name', $test, SQLITE3_TEXT);
                $insertCounterexample->bindValue(':choices', json_encode($counterexamples[$test]), SQLITE3_TEXT);
                $insertCounterexample->execute();
            }
        }

        return $runId;
    }

    /**
     * Tables that are there when the version is not the expected one were
     * created by another version of PHPUnit.
     *
     * @throws SQLite3Exception
     */
    private function createTablesUnlessTheyExist(SQLite3 $database): void
    {
        if ($database->querySingle('PRAGMA user_version') === self::VERSION) {
            return;
        }

        $tables = [];

        foreach ($this->rows($this->query($database, "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'")) as $row) {
            if (isset($row['name']) && is_string($row['name'])) {
                $tables[] = $row['name'];
            }
        }

        foreach ($tables as $table) {
            $database->exec(sprintf('DROP TABLE "%s"', str_replace('"', '""', $table)));
        }

        $database->exec(self::SCHEMA);
        $database->exec(sprintf('PRAGMA user_version = %d', self::VERSION));
    }

    /**
     * The test runs that are kept are not simply the last ones: what is known
     * about a test must not be forgotten because a few tests were run over and
     * over again since the test was run.
     *
     * @throws SQLite3Exception
     */
    private function deleteWhatIsNoLongerNeeded(SQLite3 $database): void
    {
        $idOfOldestTestRunToKeep = $database->querySingle(
            sprintf(
                'SELECT id FROM run ORDER BY id DESC LIMIT 1 OFFSET %d',
                self::NUMBER_OF_TEST_RUNS_TO_KEEP - 1,
            ),
        );

        if (!is_int($idOfOldestTestRunToKeep)) {
            return;
        }

        $idOfLastCompleteTestRun = $this->idOfLastCompleteTestRun($database);

        $database->exec(
            <<<SQL
CREATE TEMPORARY TABLE needed (
    test_id               INTEGER PRIMARY KEY,
    status_run_id         INTEGER,
    duration_run_id       INTEGER,
    counterexample_run_id INTEGER
);

INSERT INTO needed
SELECT id,
       (SELECT run_id FROM result WHERE test_id = test.id AND status IS NOT NULL ORDER BY run_id DESC LIMIT 1),
       (SELECT run_id FROM result WHERE test_id = test.id AND duration IS NOT NULL ORDER BY run_id DESC LIMIT 1),
       (SELECT run_id FROM counterexample WHERE test_id = test.id ORDER BY run_id DESC LIMIT 1)
  FROM test
 WHERE EXISTS (SELECT 1 FROM result WHERE test_id = test.id AND run_id >= {$idOfLastCompleteTestRun});

DELETE FROM counterexample
 WHERE run_id < {$idOfOldestTestRunToKeep}
   AND NOT EXISTS (SELECT 1 FROM needed WHERE test_id = counterexample.test_id AND counterexample_run_id = counterexample.run_id);

DELETE FROM result
 WHERE test_id IN (SELECT id FROM test)
   AND run_id < {$idOfOldestTestRunToKeep}
   AND NOT EXISTS (SELECT 1 FROM needed WHERE test_id = result.test_id AND (status_run_id = result.run_id OR duration_run_id = result.run_id));

DELETE FROM run
 WHERE id < {$idOfOldestTestRunToKeep}
   AND id NOT IN (SELECT run_id FROM result)
   AND id NOT IN (SELECT run_id FROM counterexample);

DELETE FROM test
 WHERE NOT EXISTS (SELECT 1 FROM result WHERE test_id = test.id)
   AND NOT EXISTS (SELECT 1 FROM counterexample WHERE test_id = test.id);

DROP TABLE needed;
SQL,
        );
    }

    /**
     * Returns 0, which is not the ID of a test run, when no test run ran every
     * test there is.
     *
     * @throws SQLite3Exception
     */
    private function idOfLastCompleteTestRun(SQLite3 $database): int
    {
        return (int) $database->querySingle('SELECT MAX(id) FROM run WHERE complete = 1');
    }

    /**
     * @throws SQLite3Exception
     *
     * @return array{0: array<string, positive-int>, 1: array<string, float>}
     */
    private function loadResults(SQLite3 $database, int $idOfLastCompleteTestRun): array
    {
        $defects = [];
        $times   = [];
        $result  = $this->query(
            $database,
            <<<SQL
SELECT name,
       (SELECT status FROM result WHERE test_id = test.id AND status IS NOT NULL ORDER BY run_id DESC LIMIT 1) AS status,
       (SELECT duration FROM result WHERE test_id = test.id AND duration IS NOT NULL ORDER BY run_id DESC LIMIT 1) AS duration
  FROM test
 WHERE EXISTS (SELECT 1 FROM result WHERE test_id = test.id AND run_id >= {$idOfLastCompleteTestRun})
 ORDER BY id
SQL,
        );

        foreach ($this->rows($result) as $row) {
            if (isset($row['name'], $row['status']) && is_string($row['name']) && is_int($row['status']) && $row['status'] > 0) {
                $defects[$row['name']] = $row['status'];
            }

            if (isset($row['name'], $row['duration']) && is_string($row['name']) && is_float($row['duration'])) {
                $times[$row['name']] = $row['duration'];
            }
        }

        return [$defects, $times];
    }

    /**
     * @throws SQLite3Exception
     *
     * @return array<string, non-empty-list<list<non-negative-int>>>
     */
    private function loadCounterexamples(SQLite3 $database, int $idOfLastCompleteTestRun): array
    {
        $counterexamples = [];
        $result          = $this->query(
            $database,
            <<<SQL
SELECT test.name, counterexample.choice_sequences
  FROM counterexample
  JOIN test ON test.id = counterexample.test_id
 WHERE EXISTS (SELECT 1 FROM result WHERE test_id = test.id AND run_id >= {$idOfLastCompleteTestRun})
 ORDER BY counterexample.test_id, counterexample.run_id
SQL,
        );

        // the counterexamples that were recorded last replace the ones that
        // were recorded for the same property before
        foreach ($this->rows($result) as $row) {
            if (isset($row['name'], $row['choice_sequences']) && is_string($row['name']) && is_string($row['choice_sequences'])) {
                $counterexamples[$row['name']] = $this->decodeChoiceSequences($row['choice_sequences']);
            }
        }

        return array_filter($counterexamples, static fn (array $choiceSequences) => $choiceSequences !== []);
    }

    /**
     * @return list<list<non-negative-int>>
     */
    private function decodeChoiceSequences(string $json): array
    {
        $data = json_decode($json, true);

        if (!is_array($data) || !array_is_list($data)) {
            return [];
        }

        $choiceSequences = [];

        foreach ($data as $choiceSequence) {
            if (!is_array($choiceSequence) || !array_is_list($choiceSequence)) {
                return [];
            }

            $choices = [];

            foreach ($choiceSequence as $choice) {
                if (!is_int($choice) || $choice < 0) {
                    return [];
                }

                $choices[] = $choice;
            }

            $choiceSequences[] = $choices;
        }

        return $choiceSequences;
    }

    /**
     * @throws SQLite3Exception
     */
    private function prepare(SQLite3 $database, string $sql): SQLite3Stmt
    {
        $statement = $database->prepare($sql);

        assert($statement instanceof SQLite3Stmt);

        return $statement;
    }

    /**
     * @throws SQLite3Exception
     */
    private function query(SQLite3 $database, string $sql): SQLite3Result
    {
        $result = $database->query($sql);

        assert($result instanceof SQLite3Result);

        return $result;
    }

    /**
     * @throws SQLite3Exception
     *
     * @return iterable<array<array-key, mixed>>
     */
    private function rows(SQLite3Result $result): iterable
    {
        while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
            yield $row;
        }
    }
}
