<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Command;

use const PHP_EOL;
use const SORT_STRING;
use function array_diff_key;
use function array_is_list;
use function array_keys;
use function array_pop;
use function count;
use function explode;
use function getcwd;
use function implode;
use function is_array;
use function is_bool;
use function is_int;
use function is_object;
use function is_scalar;
use function iterator_to_array;
use function preg_match;
use function realpath;
use function sort;
use function sprintf;
use function str_contains;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strcmp;
use function strlen;
use function substr;
use function usort;
use PHPUnit\Event\Emitter;
use PHPUnit\Runner\ExecutionOrder\ReorderPipeline;
use PHPUnit\Runner\Extension\PharLoader;
use PHPUnit\Runner\InvalidOrderException;
use PHPUnit\Runner\TestSuiteSorter;
use PHPUnit\TextUI\Configuration\BootstrapLoader;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\FilterDirectoryCollection;
use PHPUnit\TextUI\Configuration\FilterFileCollection;
use PHPUnit\TextUI\Configuration\SourceMapper;
use PHPUnit\TextUI\Configuration\TestFileResolver;
use PHPUnit\TextUI\Configuration\TestSuiteCollection;
use PHPUnit\TextUI\Exception;
use PHPUnit\Util\Filesystem;
use PHPUnit\Util\Sanitizer;
use ReflectionObject;
use ReflectionProperty;
use Traversable;

/**
 * Shows the configuration that results from the defaults, the XML configuration
 * file, and the CLI options and arguments.
 *
 * What a test run with this configuration executes and where it writes to is
 * shown first: these are the settings that somebody who is about to run tests
 * they do not know has to look at, and they are otherwise a few lines among
 * hundreds.
 *
 * The working directory is shown before everything else. The path of a file
 * inside of it is shown relative to it in every section but the one for the
 * settings, which are shown as they are: the path to a project is otherwise
 * repeated for each of its test files and source files.
 *
 * The settings are found using reflection on the Configuration object, so that
 * a setting that is added to, changed in, or removed from it is shown without
 * changes to this command. Lists of files are shown after their include and
 * exclude rules have been applied by the code that a test run uses for this.
 * Settings that are stored as an internal constant are shown as the value
 * that is used to configure them.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class ShowEffectiveConfigurationCommand implements Command
{
    private const string INDENTATION = '  ';

    /**
     * Lists of files are not shown the way they are configured, but in a
     * section of their own after their include and exclude rules have been
     * applied.
     *
     * @var list<class-string>
     */
    private const array SHOWN_IN_SECTION_OF_THEIR_OWN = [
        FilterDirectoryCollection::class,
        FilterFileCollection::class,
        TestSuiteCollection::class,
    ];
    private Configuration $configuration;
    private Emitter $emitter;
    private string $workingDirectory;

    public function __construct(Configuration $configuration, Emitter $emitter)
    {
        $workingDirectory = getcwd();

        // @codeCoverageIgnoreStart
        if ($workingDirectory === false) {
            $workingDirectory = '';
        }
        // @codeCoverageIgnoreEnd

        $this->configuration    = $configuration;
        $this->emitter          = $emitter;
        $this->workingDirectory = $workingDirectory;
    }

    public function execute(): Result
    {
        $shellExitCode = Result::SUCCESS;

        try {
            $testFilesOfTestSuites = $this->testFiles();
            $testFiles             = $this->section('Test files', $testFilesOfTestSuites);
            $numberOfTestFiles     = 0;

            foreach ($testFilesOfTestSuites as $testFilesOfTestSuite) {
                $numberOfTestFiles += count($testFilesOfTestSuite[1]);
            }
        } catch (Exception $e) {
            $testFiles         = ['Test files: ' . $this->string($e->getMessage())];
            $numberOfTestFiles = $e->getMessage();
            $shellExitCode     = Result::FAILURE;
        }

        $sourceFiles                = (new SourceMapper)->map($this->configuration->source());
        $sourceFilesForCodeCoverage = (new SourceMapper)->mapForCodeCoverage($this->configuration->source());

        $lines = [
            'Working directory: ' . $this->scalar($this->workingDirectory),
            '',
            ...$this->section('Executes', $this->executes($numberOfTestFiles)),
            '',
            ...$this->section('Writes', $this->writes()),
            '',
            ...$this->entry('Settings', $this->configuration, 0),
            '',
            ...$testFiles,
            '',
            ...$this->section('Source files', $this->files(array_keys($sourceFiles))),
            '',
            ...$this->section('Source files excluded from code coverage', $this->files(array_keys(array_diff_key($sourceFiles, $sourceFilesForCodeCoverage)))),
            '',
            ...$this->section('PHAR extensions', $this->files($this->pharExtensions())),
        ];

        return Result::from(implode(PHP_EOL, $lines) . PHP_EOL, $shellExitCode);
    }

    /**
     * @param list<array{0: ?string, 1: mixed}> $children
     *
     * @return non-empty-list<string>
     */
    private function section(string $label, array $children): array
    {
        if ($children === []) {
            return [$label . ': (none)'];
        }

        return [$label . ':', ...$this->renderChildren($children, 1)];
    }

    /**
     * The code that is loaded and the PHP settings that are applied because
     * the configuration names them. Code that this code loads, and programs
     * that it starts, cannot be known without executing it.
     *
     * PHP configuration settings and include paths are listed because they
     * decide what is executed: auto_prepend_file names a script, for instance,
     * and it is applied to the child processes that tests are run in.
     *
     * @param int|string $numberOfTestFiles the reason why it is not known when it is a string
     *
     * @return non-empty-list<array{0: non-empty-string, 1: mixed}>
     */
    private function executes(int|string $numberOfTestFiles): array
    {
        $extensions = [];

        if (!$this->configuration->noExtensions()) {
            foreach ($this->configuration->extensionBootstrappers() as $bootstrapper) {
                $extensions[] = $bootstrapper['className'];
            }

            foreach ($this->pharExtensions() as $pharExtension) {
                $extensions[] = $this->path($pharExtension);
            }
        }

        $iniSettings = [];

        foreach ($this->configuration->php()->iniSettings() as $iniSetting) {
            $iniSettings[] = $iniSetting->name() . '=' . $iniSetting->value();
        }

        $includePaths = [];

        foreach ($this->configuration->php()->includePaths() as $includePath) {
            $includePaths[] = $this->path($includePath->path());
        }

        $bootstrapScripts = [];

        foreach (new BootstrapLoader($this->emitter)->scripts($this->configuration) as $bootstrapScript) {
            $bootstrapScripts[] = $this->path($bootstrapScript);
        }

        return [
            ['Bootstrap scripts', $bootstrapScripts],
            ['Extensions', $extensions],
            ['PHP configuration settings', $iniSettings],
            ['Include paths', $includePaths],
            ['Test files', $numberOfTestFiles],
        ];
    }

    /**
     * The files and directories that the test runner writes to because the
     * configuration names them. What the tests and the code under test write
     * cannot be known without executing them, and the temporary files that
     * the test runner uses to run tests in child processes are not listed.
     *
     * @return list<array{0: non-empty-string, 1: string}>
     */
    private function writes(): array
    {
        $configuration = $this->configuration;
        $candidates    = [];

        if ($configuration->recordTestRunHistory()) {
            $candidates[] = ['Test run history', $configuration->testRunHistoryFile()];
        }

        if ($configuration->cacheTestIndex() && $configuration->hasCacheDirectory()) {
            $candidates[] = ['Test index', $configuration->cacheDirectory()];
        }

        if ($configuration->hasCoverageReport() && $configuration->hasCoverageCacheDirectory()) {
            $candidates[] = ['Code coverage cache', $configuration->coverageCacheDirectory()];
        }

        if ($configuration->hasCoverageClover()) {
            $candidates[] = ['Code coverage report (Clover XML)', $configuration->coverageClover()];
        }

        if ($configuration->hasCoverageCobertura()) {
            $candidates[] = ['Code coverage report (Cobertura XML)', $configuration->coverageCobertura()];
        }

        if ($configuration->hasCoverageCrap4j()) {
            $candidates[] = ['Code coverage report (Crap4J XML)', $configuration->coverageCrap4j()];
        }

        if ($configuration->hasCoverageHtml()) {
            $candidates[] = ['Code coverage report (HTML)', $configuration->coverageHtml()];
        }

        if ($configuration->hasCoverageJsonl()) {
            $candidates[] = ['Code coverage report (JSONL)', $configuration->coverageJsonl()];
        }

        if ($configuration->hasCoverageOpenClover()) {
            $candidates[] = ['Code coverage report (OpenClover XML)', $configuration->coverageOpenClover()];
        }

        if ($configuration->hasCoveragePhp()) {
            $candidates[] = ['Code coverage report (PHP)', $configuration->coveragePhp()];
        }

        if ($configuration->hasCoverageText()) {
            $candidates[] = ['Code coverage report (text)', $configuration->coverageText()];
        }

        if ($configuration->hasCoverageXml()) {
            $candidates[] = ['Code coverage report (XML)', $configuration->coverageXml()];
        }

        if ($configuration->hasLogfileJson()) {
            $candidates[] = ['Logfile (JSON)', $configuration->logfileJson()];
        }

        if ($configuration->hasLogfileJunit()) {
            $candidates[] = ['Logfile (JUnit XML)', $configuration->logfileJunit()];
        }

        if ($configuration->hasLogfileOtr()) {
            $candidates[] = ['Logfile (Open Test Reporting XML)', $configuration->logfileOtr()];
        }

        if ($configuration->hasLogfileTeamcity()) {
            $candidates[] = ['Logfile (TeamCity)', $configuration->logfileTeamcity()];
        }

        if ($configuration->hasLogfileTestdoxHtml()) {
            $candidates[] = ['Logfile (TestDox HTML)', $configuration->logfileTestdoxHtml()];
        }

        if ($configuration->hasLogfileTestdoxText()) {
            $candidates[] = ['Logfile (TestDox text)', $configuration->logfileTestdoxText()];
        }

        if ($configuration->hasLogEventsText()) {
            $candidates[] = ['Logfile (events)', $configuration->logEventsText()];
        }

        if ($configuration->hasLogEventsVerboseText()) {
            $candidates[] = ['Logfile (events, verbose)', $configuration->logEventsVerboseText()];
        }

        if ($configuration->hasGenerateBaseline()) {
            $candidates[] = ['Baseline', $configuration->generateBaseline()];
        }

        $writes = [];

        if ($configuration->hasCacheDirectory()) {
            $problem = $this->problemWithCacheDirectory($configuration->cacheDirectory());

            if ($problem !== null) {
                $writes[] = [
                    'Cache directory',
                    $this->path($configuration->cacheDirectory()) . ' (' . $problem . ', a test run is not started)',
                ];
            }
        }

        foreach ($candidates as [$label, $target]) {
            // these are not files
            if ($target === 'php://stdout' || $target === 'php://stderr') {
                continue;
            }

            $writes[] = [$label, $this->path($target)];
        }

        return $writes;
    }

    /**
     * The test runner does not start a test run with a cache directory that
     * it cannot write to.
     *
     * @return ?non-empty-string
     */
    private function problemWithCacheDirectory(string $directory): ?string
    {
        if (!Filesystem::createDirectory($directory)) {
            return 'cannot be created';
        }

        if (!Filesystem::isWritableDirectory($directory)) {
            return 'cannot be written to';
        }

        return null;
    }

    /**
     * A path that is not inside the working directory is marked: a test run
     * is expected to stay inside the project it belongs to.
     */
    private function path(string $path): string
    {
        if (!$this->isOutsideOfWorkingDirectory($path)) {
            return $this->pathRelativeToWorkingDirectory($path);
        }

        return $path . ' (outside of the working directory)';
    }

    private function pathRelativeToWorkingDirectory(string $path): string
    {
        return Filesystem::pathRelativeToDirectory($path, $this->workingDirectory);
    }

    /**
     * The path is not resolved using the filesystem: a file that a test run
     * writes does not have to exist yet.
     */
    private function isOutsideOfWorkingDirectory(string $path): bool
    {
        // a stream is not a path
        if (str_contains($path, '://')) {
            return false;
        }

        // @codeCoverageIgnoreStart
        if ($this->workingDirectory === '') {
            return false;
        }
        // @codeCoverageIgnoreEnd

        if (!$this->isAbsolute($path)) {
            $path = $this->workingDirectory . '/' . $path;
        }

        $workingDirectory = $this->segments($this->workingDirectory);
        $path             = $this->segments($path);

        foreach ($workingDirectory as $index => $segment) {
            if (!isset($path[$index]) || $path[$index] !== $segment) {
                return true;
            }
        }

        return false;
    }

    private function isAbsolute(string $path): bool
    {
        if (str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            return true;
        }

        return preg_match('#^[A-Za-z]:[/\\\\]#', $path) === 1;
    }

    /**
     * @return list<string>
     */
    private function segments(string $path): array
    {
        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return $segments;
    }

    /**
     * The test files are labelled with the name of their test suite, which is
     * not used as an array key because PHP turns a numeric string into an
     * integer when it is used as an array key.
     *
     * @throws Exception
     *
     * @return list<array{0: non-empty-string, 1: list<string>}>
     */
    private function testFiles(): array
    {
        $children = [];

        foreach (new TestFileResolver($this->emitter)->resolve($this->configuration) as $testSuite) {
            $files = [];

            foreach ($testSuite['files'] as $file) {
                $path = realpath($file['path']);

                // @codeCoverageIgnoreStart
                if ($path === false) {
                    $path = $file['path'];
                }
                // @codeCoverageIgnoreEnd

                $files[] = ['path' => $path, 'groups' => $file['groups']];
            }

            usort(
                $files,
                static fn (array $a, array $b): int => strcmp($a['path'], $b['path']),
            );

            $lines = [];

            foreach ($files as $file) {
                $path = $this->pathRelativeToWorkingDirectory($file['path']);

                if ($file['groups'] === []) {
                    $lines[] = $path;

                    continue;
                }

                $lines[] = sprintf(
                    '%s (groups: %s)',
                    $path,
                    implode(', ', $file['groups']),
                );
            }

            $children[] = [$testSuite['name'], $lines];
        }

        return $children;
    }

    /**
     * @return list<non-empty-string>
     */
    private function pharExtensions(): array
    {
        if (!$this->configuration->hasPharExtensionDirectory()) {
            return [];
        }

        return new PharLoader($this->emitter)->pharFilesInDirectory(
            $this->configuration->pharExtensionDirectory(),
        );
    }

    /**
     * @param list<string> $paths
     *
     * @return list<array{0: null, 1: string}>
     */
    private function files(array $paths): array
    {
        sort($paths, SORT_STRING);

        $children = [];

        foreach ($paths as $path) {
            $children[] = [null, $this->pathRelativeToWorkingDirectory($path)];
        }

        return $children;
    }

    /**
     * An item of a list has no label and is marked with "-" instead.
     *
     * @return non-empty-list<string>
     */
    private function entry(?string $label, mixed $value, int $depth): array
    {
        $value = $this->unwrap($value);

        if ($label === null) {
            $prefix = str_repeat(self::INDENTATION, $depth) . '-';
        } else {
            $prefix = str_repeat(self::INDENTATION, $depth) . $this->string($label) . ':';
        }

        if (!is_array($value) && !is_object($value)) {
            return [$prefix . ' ' . $this->scalar($value)];
        }

        $children = $this->children($value);

        if ($children === []) {
            return [$prefix . ' (none)'];
        }

        $lines = $this->renderChildren($children, $depth + 1);

        if ($label !== null) {
            return [$prefix, ...$lines];
        }

        // a list item that is not a scalar value starts on the line of its "-" marker
        $lines[0] = $prefix . ' ' . substr($lines[0], strlen(str_repeat(self::INDENTATION, $depth + 1)));

        return $lines;
    }

    /**
     * @param non-empty-list<array{0: ?string, 1: mixed}> $children
     *
     * @return non-empty-list<string>
     */
    private function renderChildren(array $children, int $depth): array
    {
        $lines = [];

        foreach ($children as [$label, $value]) {
            foreach ($this->entry($label, $value, $depth) as $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * The items of a list or of a collection object are shown in their order
     * without labels, the elements of any other array are labelled with their
     * keys, and the properties of any other object are labelled with their
     * names and shown in alphabetical order.
     *
     * @param array<mixed>|object $value
     *
     * @return list<array{0: ?string, 1: mixed}>
     */
    private function children(array|object $value): array
    {
        if ($value instanceof Traversable) {
            $value = iterator_to_array($value, false);
        }

        $children = [];

        if (is_array($value)) {
            $isList = array_is_list($value);

            foreach ($value as $key => $element) {
                if ($isList) {
                    $children[] = [null, $element];
                } else {
                    $children[] = [(string) $key, $element];
                }
            }

            return $children;
        }

        foreach ($this->properties($value) as $property) {
            $propertyValue = $property->getValue($value);

            if ($this->isShownInSectionOfItsOwn($propertyValue)) {
                continue;
            }

            if ($value instanceof Configuration && is_int($propertyValue)) {
                $propertyValue = $this->order($property->getName(), $propertyValue) ?? $propertyValue;
            }

            $children[] = [$property->getName(), $propertyValue];
        }

        return $children;
    }

    /**
     * The order in which tests are run is stored as TestSuiteSorter::ORDER_*
     * constants. It is shown as the value that is used to configure it using
     * the --order-by CLI option or the executionOrder XML configuration
     * attribute, which is what ReorderPipeline::describe() returns for the
     * stage that such a constant configures. The pipeline is only described
     * and never applied, so the random seed it is created with is not used.
     *
     * @return ?non-empty-string null when the setting is not an order
     */
    private function order(string $setting, int $value): ?string
    {
        try {
            $pipeline = match ($setting) {
                'executionOrder'        => ReorderPipeline::fromConfiguration($value, TestSuiteSorter::ORDER_DEFAULT, false, 0),
                'executionOrderDefects' => ReorderPipeline::fromConfiguration(TestSuiteSorter::ORDER_DEFAULT, $value, false, 0),
                default                 => null,
            };
            // @codeCoverageIgnoreStart
        } catch (InvalidOrderException) {
            return null;
        }
        // @codeCoverageIgnoreEnd

        if ($pipeline === null) {
            return null;
        }

        $stages = $pipeline->describe();

        if ($stages === []) {
            return 'default';
        }

        return implode(',', $stages);
    }

    /**
     * An object that has exactly one property, such as an object that wraps a
     * path or an enumeration case that is not backed, is shown as the value of
     * that property.
     */
    private function unwrap(mixed $value): mixed
    {
        while (is_object($value) && !$value instanceof Traversable) {
            $properties = $this->properties($value);

            if (count($properties) !== 1) {
                break;
            }

            $value = $properties[0]->getValue($value);
        }

        return $value;
    }

    /**
     * @return list<ReflectionProperty>
     */
    private function properties(object $object): array
    {
        $properties = [];

        foreach (new ReflectionObject($object)->getProperties() as $property) {
            // @codeCoverageIgnoreStart
            if ($property->isStatic() || !$property->isInitialized($object)) {
                continue;
            }
            // @codeCoverageIgnoreEnd

            $properties[] = $property;
        }

        usort(
            $properties,
            static fn (ReflectionProperty $a, ReflectionProperty $b): int => strcmp($a->getName(), $b->getName()),
        );

        return $properties;
    }

    private function isShownInSectionOfItsOwn(mixed $value): bool
    {
        foreach (self::SHOWN_IN_SECTION_OF_THEIR_OWN as $className) {
            if ($value instanceof $className) {
                return true;
            }
        }

        return false;
    }

    private function scalar(mixed $value): string
    {
        if ($value === null) {
            return '(not set)';
        }

        if (is_bool($value)) {
            if ($value) {
                return 'true';
            }

            return 'false';
        }

        if ($value === '') {
            return '""';
        }

        if (is_scalar($value)) {
            return $this->string((string) $value);
        }

        // @codeCoverageIgnoreStart
        return '(cannot be shown)';
        // @codeCoverageIgnoreEnd
    }

    /**
     * A string from the configuration must neither hide nor fake parts of the
     * output, and a line break in it must not start a line of its own.
     */
    private function string(string $value): string
    {
        return Sanitizer::sanitizeControlCharacters(
            str_replace(["\r", "\n"], ['\u{000D}', '\u{000A}'], $value),
        );
    }
}
