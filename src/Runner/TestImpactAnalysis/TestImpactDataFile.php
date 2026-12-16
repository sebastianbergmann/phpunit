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
use const LOCK_EX;
use const LOCK_UN;
use const PHP_VERSION_ID;
use function array_flip;
use function array_key_exists;
use function array_search;
use function array_values;
use function assert;
use function count;
use function dirname;
use function fclose;
use function file_get_contents;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function rewind;
use function sort;
use function stream_get_contents;
use function time;
use PHPUnit\Runner\DirectoryDoesNotExistException;
use PHPUnit\Runner\Exception;
use PHPUnit\Runner\Version;
use PHPUnit\Util\Filesystem;
use PHPUnit\Util\Sanitizer;

/**
 * The file the source files that were executed by each test are kept in.
 *
 * Each test refers to the version of a source file it executed, and a version
 * is a source file together with the hash of its contents at the time the test
 * executed it. That is what makes the data usable later: a test whose files
 * all still hash the same executed the code that is there now, and a test that
 * refers to a version that no longer exists executed code that has changed
 * since. A test that ran in a process of its own also refers to the versions
 * of the source files that process loaded.
 *
 * The versions of the source files that were executed outside of any test,
 * while PHPUnit was bootstrapped or while the tests were loaded, for instance,
 * are kept once, and not for each test: every test depends on them.
 *
 * The file also records where what is in it comes from: what a test executed
 * and what a test declares that it covers and uses are different claims, and
 * the file is discarded rather than added to when it was written from the
 * other one.
 *
 * The file records what everything in it rests on as well: the version of
 * PHPUnit and the version of PHP, which decide what the data means, and the
 * assumptions about the configuration, the code that is first-party code, and
 * the packages that are installed. The file is discarded, and not merged with,
 * when any of them does not match.
 *
 * The file names every file relative to the base directory, so that what is
 * recorded in one checkout of a project can be used in another: in the
 * checkout of another CI runner, for instance, which is somewhere else on the
 * same machine or on another machine altogether.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-type VersionType array{0: int, 1: non-empty-string}
 */
final class TestImpactDataFile
{
    private const int VERSION             = 10;
    private const string DEFAULT_FILENAME = 'test-impact-data';
    private readonly string $filename;
    private readonly BaseDirectory $baseDirectory;
    private readonly Assumptions $assumptions;
    private readonly PathHasher $hasher;

    public function __construct(string $filepath, BaseDirectory $baseDirectory, Assumptions $assumptions, ?PathHasher $hasher = null)
    {
        $this->baseDirectory = $baseDirectory;
        $this->assumptions   = $assumptions;

        if (is_dir($filepath)) {
            $filepath .= DIRECTORY_SEPARATOR . self::DEFAULT_FILENAME;
        }

        $this->filename = $filepath;

        if ($hasher === null) {
            $hasher = new PathHasher;
        }

        $this->hasher = $hasher;
    }

    /**
     * The tests that are recorded as having executed the source file.
     *
     * A file that cannot be hashed, because it is no longer there, is treated
     * as a file that changed: every test that executed it executed a version
     * of it that no longer exists.
     *
     * @param non-empty-string $file
     */
    public function testsThatDependOn(string $file): RecordedTests
    {
        [0 => $files, 1 => $versions, 2 => $tests, 3 => $provenance, 5 => $recordedAt, 7 => $executedOutsideOfTests] = $this->read();

        if ($provenance === null) {
            $provenance = Provenance::ObservedExecution;
        }

        $position = array_search($file, $files, true);

        if ($position === false) {
            return RecordedTests::from([], [], $provenance, $recordedAt);
        }

        foreach ($executedOutsideOfTests as $versionPosition) {
            assert(isset($versions[$versionPosition]));

            if ($versions[$versionPosition][0] !== $position) {
                continue;
            }

            assert($recordedAt !== null);

            return RecordedTests::executedOutsideOfTests($provenance, $recordedAt);
        }

        $hash                                  = $this->hasher->hash($file);
        $thatDependOnTheFileAsItIsNow          = [];
        $thatDependOnAnEarlierVersionOfTheFile = [];

        foreach ($tests as $test => $versionsOfTest) {
            foreach ($versionsOfTest as $versionPosition) {
                assert(isset($versions[$versionPosition]));

                if ($versions[$versionPosition][0] !== $position) {
                    continue;
                }

                if ($hash !== null && $versions[$versionPosition][1] === $hash) {
                    $thatDependOnTheFileAsItIsNow[] = $test;
                } else {
                    $thatDependOnAnEarlierVersionOfTheFile[] = $test;
                }

                break;
            }
        }

        sort($thatDependOnTheFileAsItIsNow);
        sort($thatDependOnAnEarlierVersionOfTheFile);

        return RecordedTests::from($thatDependOnTheFileAsItIsNow, $thatDependOnAnEarlierVersionOfTheFile, $provenance, $recordedAt);
    }

    /**
     * What was recorded, in the form the selection of tests needs it, or null
     * when there is nothing usable.
     *
     * What a test executed and what a test declares that it covers and uses
     * are different claims, and one cannot answer for the other: what was
     * recorded from the one is of no use to a test run that records the other,
     * which is also why such a test run discards it instead of adding to it.
     */
    public function recording(Provenance $provenance): ?Recording
    {
        [$files, $versions, $tests, $provenanceOfWhatIsThere, $sourceFiles, $recordedAt, , $executedOutsideOfTests] = $this->read();

        if ($provenanceOfWhatIsThere === null || $provenanceOfWhatIsThere !== $provenance) {
            return null;
        }

        assert($recordedAt !== null);

        return Recording::from($files, $versions, $tests, $sourceFiles, $recordedAt, $executedOutsideOfTests);
    }

    /**
     * Where what is recorded comes from, or null when nothing is recorded.
     */
    public function provenance(): ?Provenance
    {
        return $this->read()[3];
    }

    /**
     * Why what was recorded is not used, or null when it is used or when
     * nothing was recorded.
     */
    public function discardReason(): ?DiscardReason
    {
        return $this->read()[6];
    }

    /**
     * What an earlier test run recorded for a test that was not run again is
     * written back unchanged: a run that did not run a test did not learn
     * anything about it and must not cause what is known about it to be
     * forgotten.
     *
     * @param list<non-empty-string> $sourceFiles                the files that are subject to code coverage analysis, and the files that are watched
     * @param list<non-empty-string> $filesReachedThroughChanges the files that, when they are added, can only affect a test through a file that was changed to use them
     *
     * @throws Exception
     */
    public function persist(TestImpactData $data, Provenance $provenance, array $sourceFiles, array $filesReachedThroughChanges): void
    {
        $this->record($data, $provenance, $sourceFiles, $filesReachedThroughChanges, false);
    }

    /**
     * Keeps only what this test run recorded, so that the entry of a test that
     * no longer exists is forgotten instead of being kept for ever.
     *
     * This must only be used when the test run ran every test there is: what
     * is dropped is everything the run did not record, and nothing tells a
     * test that is gone apart from a test that was merely not run.
     *
     * @param list<non-empty-string> $sourceFiles the files that are subject to code coverage analysis, and the files that are watched
     *
     * @throws Exception
     */
    public function persistAndPrune(TestImpactData $data, Provenance $provenance, array $sourceFiles): void
    {
        $this->record($data, $provenance, $sourceFiles, [], true);
    }

    /**
     * @param list<non-empty-string> $sourceFiles                the files that are subject to code coverage analysis, and the files that are watched
     * @param list<non-empty-string> $filesReachedThroughChanges the files that, when they are added, can only affect a test through a file that was changed to use them
     *
     * @throws Exception
     */
    private function record(TestImpactData $data, Provenance $provenance, array $sourceFiles, array $filesReachedThroughChanges, bool $prune): void
    {
        if (!Filesystem::createDirectory(dirname($this->filename))) {
            throw new DirectoryDoesNotExistException(dirname($this->filename));
        }

        /*
         * What is there is read again while the file is locked, and the file
         * stays locked until what this test run recorded has been written onto
         * it: another test run that shares the cache directory may have
         * written what it recorded since, and reading, merging and writing
         * without holding the file would throw that away.
         */
        $handle = fopen($this->filename, 'c+');

        if ($handle === false) {
            // @codeCoverageIgnoreStart
            return;
            // @codeCoverageIgnoreEnd
        }

        flock($handle, LOCK_EX);

        try {
            $this->recordWhileTheFileIsLocked($handle, $data, $provenance, $sourceFiles, $filesReachedThroughChanges, $prune);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param resource               $handle
     * @param list<non-empty-string> $sourceFiles
     * @param list<non-empty-string> $filesReachedThroughChanges
     *
     * @throws Exception
     */
    private function recordWhileTheFileIsLocked($handle, TestImpactData $data, Provenance $provenance, array $sourceFiles, array $filesReachedThroughChanges, bool $prune): void
    {
        $files                             = [];
        $versions                          = [];
        $tests                             = [];
        $hashesThatWereRecorded            = [];
        $executedOutsideOfTestsThatIsThere = [];

        /*
         * Pruning is what makes what is there beside the point: everything
         * that is written is what this test run recorded, and reading what an
         * earlier one recorded would only bring back what pruning is for.
         */
        if (!$prune) {
            [$files, $versions, $tests, $provenanceOfWhatIsThere, $sourceFilesThatAreThere, , , $executedOutsideOfTestsThatIsThere] = $this->parse((string) stream_get_contents($handle));

            if ($provenanceOfWhatIsThere !== null && $provenanceOfWhatIsThere !== $provenance) {
                $files                             = [];
                $versions                          = [];
                $tests                             = [];
                $executedOutsideOfTestsThatIsThere = [];
            } else {
                foreach ($sourceFilesThatAreThere as $position => $hash) {
                    assert(isset($files[$position]));

                    $hashesThatWereRecorded[$files[$position]] = $hash;
                }
            }
        }

        $filePositions = [];

        foreach ($files as $position => $file) {
            $filePositions[$file] = $position;
        }

        $versionPositions = [];

        foreach ($versions as $position => $version) {
            $versionPositions[$version[0] . ':' . $version[1]] = $position;
        }

        foreach ($data->recorded() as $test => $recordedFiles) {
            /*
             * JSON cannot represent the name of a data set that is not valid
             * UTF-8, and nothing at all would be recorded because of it.
             */
            $test           = Sanitizer::escapeInvalidUtf8($test);
            $versionsOfTest = [];
            $complete       = true;

            foreach ($recordedFiles as $file) {
                $hash = $this->hasher->hash($file);

                /*
                 * A file that cannot be hashed cannot be compared to what it
                 * will be on a later run. Recording the test without the file
                 * would make the test look as if it did not depend on it,
                 * whereas not recording the test at all leaves a test nothing
                 * is known about, and a test nothing is known about is a test
                 * that has to be run.
                 */
                if ($hash === null) {
                    $complete = false;

                    break;
                }

                if (!isset($filePositions[$file])) {
                    $filePositions[$file] = count($files);
                    $files[]              = $file;
                }

                $key = $filePositions[$file] . ':' . $hash;

                if (!isset($versionPositions[$key])) {
                    $versionPositions[$key] = count($versions);
                    $versions[]             = [$filePositions[$file], $hash];
                }

                $versionsOfTest[] = $versionPositions[$key];
            }

            if (!$complete) {
                unset($tests[$test]);

                continue;
            }

            $tests[$test] = $versionsOfTest;
        }

        /*
         * What was executed outside of any test is recorded once, and not for
         * each test. What this test run executed outside of its tests replaces
         * what was recorded for the same file before, and what an earlier test
         * run recorded for a file this one did not execute is kept: a test run
         * that did not run every test there is did not load every test either.
         *
         * A file that cannot be hashed any longer, because what was executed
         * removed it again, is not recorded: it cannot be compared to what it
         * will be on a later run, and a file that is not there on a later run
         * is not something a change can be made to either.
         */
        $executedOutsideOfTests = [];

        foreach ($executedOutsideOfTestsThatIsThere as $versionPosition) {
            assert(isset($versions[$versionPosition]));

            $executedOutsideOfTests[$versions[$versionPosition][0]] = $versionPosition;
        }

        foreach ($data->executedOutsideOfTests() as $file) {
            $hash = $this->hasher->hash($file);

            if ($hash === null) {
                continue;
            }

            if (!isset($filePositions[$file])) {
                $filePositions[$file] = count($files);
                $files[]              = $file;
            }

            $key = $filePositions[$file] . ':' . $hash;

            if (!isset($versionPositions[$key])) {
                $versionPositions[$key] = count($versions);
                $versions[]             = [$filePositions[$file], $hash];
            }

            $executedOutsideOfTests[$filePositions[$file]] = $versionPositions[$key];
        }

        /*
         * The source files are recorded whether or not a test executed them:
         * a change to a source file no test executed is a change nothing is
         * known about, and knowing what such a file was is what makes it
         * possible to notice that it changed at all. The same goes for the
         * files that are watched.
         *
         * What such a file was is what a change to it is noticed against, and
         * only a test run that ran every test there is may say that it is what
         * it is now: a run that ran some of the tests did not assess a change
         * to a file no test refers to, and recording the file as it is now
         * would say that it did. Such a run therefore writes back what was
         * recorded for a file before, and records nothing for a file that was
         * not recorded before: a source file nothing is known about is what
         * makes the next run that selects tests fall back to running every
         * test, which is what settles it.
         *
         * A file that, when it is added, can only affect a test through a file
         * that was changed to use it is recorded as it is now by any test run.
         * That it was added needs no assessment: a run that selects tests sets
         * it aside, and the file that was changed to use it is what selects
         * the tests it can affect. Once the file is recorded, it is no longer
         * a file that was added: a change to it that no test is recorded as
         * depending on is a change nothing is known about, like a change to
         * any other file. Were it not recorded, it would be set aside again
         * by the next run, after this run has recorded the tests that depend
         * on the file that was changed to use it, and a change to it would
         * then not select any test at all.
         */
        $hashesOfSourceFiles        = [];
        $filesReachedThroughChanges = array_flip($filesReachedThroughChanges);

        foreach ($sourceFiles as $sourceFile) {
            if (isset($hashesThatWereRecorded[$sourceFile])) {
                $hashesOfSourceFiles[$sourceFile] = $hashesThatWereRecorded[$sourceFile];

                continue;
            }

            if (!$prune && !isset($filesReachedThroughChanges[$sourceFile])) {
                continue;
            }

            $hash = $this->hasher->hash($sourceFile);

            if ($hash === null) {
                continue; // @codeCoverageIgnore
            }

            $hashesOfSourceFiles[$sourceFile] = $hash;
        }

        $this->write($handle, $files, $versions, $tests, $provenance, $hashesOfSourceFiles, array_values($executedOutsideOfTests));
    }

    /**
     * Versions and files that no test refers to any longer are dropped, and
     * what is left is numbered again: a source file that is recorded with a
     * new hash on every run would otherwise make the file grow without bound.
     *
     * @param resource                                  $handle
     * @param list<non-empty-string>                    $files
     * @param list<VersionType>                         $versions
     * @param array<non-empty-string, list<int>>        $tests
     * @param array<non-empty-string, non-empty-string> $hashesOfSourceFiles
     * @param list<int>                                 $executedOutsideOfTests
     */
    private function write($handle, array $files, array $versions, array $tests, Provenance $provenance, array $hashesOfSourceFiles, array $executedOutsideOfTests): void
    {
        $keptFiles            = [];
        $keptFilePositions    = [];
        $keptVersions         = [];
        $keptVersionPositions = [];
        $keptTests            = [];

        foreach ($tests as $test => $versionsOfTest) {
            $keptVersionsOfTest = [];

            foreach ($versionsOfTest as $versionPosition) {
                if (!isset($keptVersionPositions[$versionPosition])) {
                    assert(isset($versions[$versionPosition]));

                    $version = $versions[$versionPosition];

                    assert(isset($files[$version[0]]));

                    $file = $files[$version[0]];

                    if (!isset($keptFilePositions[$file])) {
                        $keptFilePositions[$file] = count($keptFiles);
                        $keptFiles[]              = $file;
                    }

                    $keptVersionPositions[$versionPosition] = count($keptVersions);
                    $keptVersions[]                         = [$keptFilePositions[$file], $version[1]];
                }

                $keptVersionsOfTest[] = $keptVersionPositions[$versionPosition];
            }

            $keptTests[$test] = $keptVersionsOfTest;
        }

        $keptExecutedOutsideOfTests = [];

        foreach ($executedOutsideOfTests as $versionPosition) {
            if (!isset($keptVersionPositions[$versionPosition])) {
                assert(isset($versions[$versionPosition]));

                $version = $versions[$versionPosition];

                assert(isset($files[$version[0]]));

                $file = $files[$version[0]];

                if (!isset($keptFilePositions[$file])) {
                    $keptFilePositions[$file] = count($keptFiles);
                    $keptFiles[]              = $file;
                }

                $keptVersionPositions[$versionPosition] = count($keptVersions);
                $keptVersions[]                         = [$keptFilePositions[$file], $version[1]];
            }

            $keptExecutedOutsideOfTests[] = $keptVersionPositions[$versionPosition];
        }

        $sourceFiles = [];

        foreach ($hashesOfSourceFiles as $sourceFile => $hash) {
            if (!isset($keptFilePositions[$sourceFile])) {
                $keptFilePositions[$sourceFile] = count($keptFiles);
                $keptFiles[]                    = $sourceFile;
            }

            $sourceFiles[] = [$keptFilePositions[$sourceFile], $hash];
        }

        $relativeFiles = [];

        foreach ($keptFiles as $file) {
            $relativeFiles[] = $this->baseDirectory->relativePathOf($file);
        }

        $json = json_encode(
            [
                'version'     => self::VERSION,
                'phpunit'     => Version::id(),
                'php'         => PHP_VERSION_ID,
                'recordedAt'  => time(),
                'provenance'  => $provenance->value,
                'assumptions' => $this->assumptions->asArray(),
                'files'       => $relativeFiles,
                'sourceFiles' => $sourceFiles,
                'versions'    => $keptVersions,
                'tests'       => $keptTests,

                'executedOutsideOfTests' => $keptExecutedOutsideOfTests,
            ],
        );

        /*
         * The name of a source file that is not valid UTF-8 cannot be written
         * as JSON. The data that is already there is kept in that case: it is
         * what an earlier test run recorded, and every source file it names is
         * checked against the file that is there now before it is used.
         */
        if ($json === false) {
            return; // @codeCoverageIgnore
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, $json);
    }

    /**
     * Returns empty data when there is nothing to read, when what is there
     * cannot be read, or when it was written by a different version of PHPUnit
     * or of PHP. Why what is there is not used is returned with it: there
     * being nothing to read is the only case in which there is no reason.
     *
     * @return array{0: list<non-empty-string>, 1: list<VersionType>, 2: array<non-empty-string, list<int>>, 3: ?Provenance, 4: array<int, non-empty-string>, 5: ?RecordingTime, 6: ?DiscardReason, 7: list<int>}
     */
    private function read(): array
    {
        if (!is_file($this->filename)) {
            return [[], [], [], null, [], null, null, []];
        }

        $contents = file_get_contents($this->filename);

        if ($contents === false) {
            return self::discarded(DiscardReason::CannotBeRead); // @codeCoverageIgnore
        }

        return $this->parse($contents);
    }

    /**
     * Returns empty data when what was read cannot be used: see read().
     *
     * @return array{0: list<non-empty-string>, 1: list<VersionType>, 2: array<non-empty-string, list<int>>, 3: ?Provenance, 4: array<int, non-empty-string>, 5: ?RecordingTime, 6: ?DiscardReason, 7: list<int>}
     */
    private function parse(string $contents): array
    {
        $empty = self::discarded(DiscardReason::CannotBeRead);

        $data = json_decode($contents, true);

        if (!is_array($data)) {
            return $empty;
        }

        /*
         * The versions are looked at before anything else: what another
         * version of PHPUnit wrote need not have the shape this one expects,
         * and that it was written by another version is then why it cannot be
         * used, and not that it cannot be read.
         */
        if (isset($data['phpunit']) && $data['phpunit'] !== Version::id()) {
            return self::discarded(DiscardReason::RecordedWithAnotherVersionOfPhpunit);
        }

        if (isset($data['php']) && $data['php'] !== PHP_VERSION_ID) {
            return self::discarded(DiscardReason::RecordedWithAnotherVersionOfPhp);
        }

        if (!isset($data['version'], $data['phpunit'], $data['php'], $data['provenance'], $data['assumptions'], $data['files'], $data['sourceFiles'], $data['versions'], $data['tests'], $data['recordedAt'], $data['executedOutsideOfTests'])) {
            return $empty;
        }

        $assumptions = Assumptions::fromArray($data['assumptions']);

        /*
         * What was recorded under other assumptions describes a state of
         * affairs that no longer exists, and is discarded rather than added to.
         */
        if ($assumptions === null) {
            return $empty;
        }

        $change = $this->assumptions->whatChangedSince($assumptions);

        if ($change !== null) {
            return self::discarded($change);
        }

        if (!is_string($data['provenance'])) {
            return $empty;
        }

        $provenance = Provenance::tryFrom($data['provenance']);

        if ($provenance === null) {
            return $empty;
        }

        if ($data['version'] !== self::VERSION) {
            return $empty;
        }

        if (!is_int($data['recordedAt']) || $data['recordedAt'] < 1) {
            return $empty;
        }

        if (!is_array($data['files']) || !is_array($data['sourceFiles']) || !is_array($data['versions']) || !is_array($data['tests']) || !is_array($data['executedOutsideOfTests'])) {
            return $empty;
        }

        $files = [];

        foreach ($data['files'] as $position => $file) {
            if ($position !== count($files) || !is_string($file) || $file === '') {
                return $empty;
            }

            $files[] = $this->baseDirectory->absolutePathOf($file);
        }

        $versions = [];

        foreach ($data['versions'] as $position => $version) {
            if ($position !== count($versions) || !is_array($version) || !array_key_exists(0, $version) || !array_key_exists(1, $version)) {
                return $empty;
            }

            if (!is_int($version[0]) || !isset($files[$version[0]]) || !is_string($version[1]) || $version[1] === '') {
                return $empty;
            }

            $versions[] = [$version[0], $version[1]];
        }

        $sourceFiles = [];

        foreach ($data['sourceFiles'] as $sourceFile) {
            if (!is_array($sourceFile) || !array_key_exists(0, $sourceFile) || !array_key_exists(1, $sourceFile)) {
                return $empty;
            }

            if (!is_int($sourceFile[0]) || !isset($files[$sourceFile[0]]) || !is_string($sourceFile[1]) || $sourceFile[1] === '') {
                return $empty;
            }

            $sourceFiles[$sourceFile[0]] = $sourceFile[1];
        }

        $tests = [];

        foreach ($data['tests'] as $test => $versionsOfTest) {
            if (!is_string($test) || $test === '' || !is_array($versionsOfTest)) {
                return $empty;
            }

            $versionsOfSingleTest = [];

            foreach ($versionsOfTest as $versionPosition) {
                if (!is_int($versionPosition) || !isset($versions[$versionPosition])) {
                    return $empty;
                }

                $versionsOfSingleTest[] = $versionPosition;
            }

            $tests[$test] = $versionsOfSingleTest;
        }

        $executedOutsideOfTests = [];

        foreach ($data['executedOutsideOfTests'] as $versionPosition) {
            if (!is_int($versionPosition) || !isset($versions[$versionPosition])) {
                return $empty;
            }

            $executedOutsideOfTests[] = $versionPosition;
        }

        return [$files, $versions, $tests, $provenance, $sourceFiles, RecordingTime::fromUnixTimestamp($data['recordedAt']), null, $executedOutsideOfTests];
    }

    /**
     * @return array{0: list<non-empty-string>, 1: list<VersionType>, 2: array<non-empty-string, list<int>>, 3: ?Provenance, 4: array<int, non-empty-string>, 5: ?RecordingTime, 6: ?DiscardReason, 7: list<int>}
     */
    private static function discarded(DiscardReason $reason): array
    {
        return [[], [], [], null, [], null, $reason, []];
    }
}
