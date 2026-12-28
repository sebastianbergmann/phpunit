<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Configuration;

use function assert;
use function count;
use function is_dir;
use function is_file;
use function str_ends_with;
use PHPUnit\Event\Emitter;
use PHPUnit\Exception;
use PHPUnit\Framework\TestSuite;
use PHPUnit\Runner\TestIndex\NullTestFileSkipper;
use PHPUnit\Runner\TestIndex\TestFileSkipper;
use PHPUnit\Runner\TestSuiteLoader;
use PHPUnit\TextUI\RuntimeException;
use PHPUnit\TextUI\TestDirectoryNotFoundException;
use PHPUnit\TextUI\TestFileCannotBeLoadedException;
use PHPUnit\TextUI\TestFileNotFoundException;
use PHPUnit\TextUI\XmlConfiguration\TestSuiteMapper;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class TestSuiteBuilder
{
    private Emitter $emitter;
    private TestFileSkipper $skipper;
    private TestFileResolver $resolver;

    public function __construct(Emitter $emitter, ?TestFileSkipper $skipper = null)
    {
        if ($skipper === null) {
            $skipper = new NullTestFileSkipper;
        }

        $this->emitter  = $emitter;
        $this->skipper  = $skipper;
        $this->resolver = new TestFileResolver($emitter);
    }

    /**
     * @throws \PHPUnit\Framework\Exception
     * @throws RuntimeException
     * @throws TestDirectoryNotFoundException
     * @throws TestFileNotFoundException
     */
    public function build(Configuration $configuration): TestSuite
    {
        $numberOfRuns = $configuration->repeat();
        $maxAttempts  = $configuration->retry();

        if ($numberOfRuns > 1) {
            // the --repeat CLI option takes precedence over the --retry CLI option
            $maxAttempts = 1;
        }

        if ($this->resolver->selectsTestFilesFromCommandLine($configuration)) {
            $paths = $this->resolver->pathsFromCommandLine($configuration);

            if (count($paths) === 1) {
                $testSuite = $this->testSuiteFromPath(
                    $paths[0],
                    $configuration->testSuffixes(),
                    $numberOfRuns,
                    $maxAttempts,
                );
            } else {
                $testSuite = $this->testSuiteFromPathList(
                    $paths,
                    $configuration->testSuffixes(),
                    $numberOfRuns,
                    $maxAttempts,
                );
            }
        } else {
            $xmlConfigurationFile = 'Root Test Suite';

            if ($configuration->hasConfigurationFile()) {
                $xmlConfigurationFile = $configuration->configurationFile();
            }

            assert($xmlConfigurationFile !== '');

            $testSuite = new TestSuiteMapper($this->emitter, $this->skipper)->map(
                $xmlConfigurationFile,
                $configuration->testSuite(),
                $this->resolver->includeTestSuites($configuration),
                $this->resolver->excludeTestSuites($configuration),
                $numberOfRuns,
                $maxAttempts,
            );
        }

        /*
         * The index is written once, after the test suite has been built, and
         * not while it is being built.
         */
        $this->skipper->persist();

        $this->emitter->testSuiteLoaded(\PHPUnit\Event\TestSuite\TestSuiteBuilder::from($testSuite));

        return $testSuite;
    }

    /**
     * @param non-empty-string       $path
     * @param list<non-empty-string> $suffixes
     * @param positive-int           $numberOfRuns
     * @param positive-int           $maxAttempts
     *
     * @throws \PHPUnit\Framework\Exception
     */
    private function testSuiteFromPath(string $path, array $suffixes, int $numberOfRuns, int $maxAttempts, ?TestSuite $suite = null): TestSuite
    {
        if (str_ends_with($path, '.phpt') && is_file($path)) {
            if ($suite === null) {
                $suite = TestSuite::empty($path, $this->emitter);
            }

            $suite->addTestFile($path, [], $numberOfRuns, $maxAttempts);

            return $suite;
        }

        if (is_dir($path)) {
            $files = $this->resolver->filesInDirectory($path, $suffixes);

            if ($suite === null) {
                $suite = TestSuite::empty('CLI Arguments', $this->emitter);
            }

            foreach ($files as $file) {
                if ($this->skipper->canSkipLoading($file, [])) {
                    continue;
                }

                $this->skipper->record(
                    $file,
                    static function () use ($suite, $file, $numberOfRuns, $maxAttempts): void
                    {
                        $suite->addTestFile($file, [], $numberOfRuns, $maxAttempts);
                    },
                );
            }

            return $suite;
        }

        /*
         * A file that was named on its own is loaded even when it cannot
         * contribute a test to the run: not loading it would save nothing, and
         * the test suite that is built for it is named after the test class in
         * it, which is not known while the file is not loaded.
         */
        if ($suite !== null && $this->skipper->canSkipLoading($path, [])) {
            return $suite;
        }

        $emitter = $this->emitter;

        return $this->skipper->record(
            $path,
            static function () use ($path, $suite, $numberOfRuns, $maxAttempts, $emitter): TestSuite
            {
                try {
                    $testClass = (new TestSuiteLoader)->load($path);
                } catch (Exception $e) {
                    throw new TestFileCannotBeLoadedException($e->getMessage());
                }

                if ($suite === null) {
                    return TestSuite::fromClassReflector($testClass, $emitter, [], $numberOfRuns, $maxAttempts);
                }

                $suite->addTestSuite($testClass, [], $numberOfRuns, $maxAttempts);

                return $suite;
            },
        );
    }

    /**
     * @param list<non-empty-string> $paths
     * @param list<non-empty-string> $suffixes
     * @param positive-int           $numberOfRuns
     * @param positive-int           $maxAttempts
     *
     * @throws \PHPUnit\Framework\Exception
     */
    private function testSuiteFromPathList(array $paths, array $suffixes, int $numberOfRuns, int $maxAttempts): TestSuite
    {
        $suite = TestSuite::empty('CLI Arguments', $this->emitter);

        foreach ($paths as $path) {
            $this->testSuiteFromPath($path, $suffixes, $numberOfRuns, $maxAttempts, $suite);
        }

        return $suite;
    }
}
