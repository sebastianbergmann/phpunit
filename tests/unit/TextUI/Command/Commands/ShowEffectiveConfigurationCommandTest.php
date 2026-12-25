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

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use function bin2hex;
use function chdir;
use function getcwd;
use function preg_quote;
use function random_bytes;
use function realpath;
use function rmdir;
use function str_replace;
use function sys_get_temp_dir;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\CliArguments\Builder as CliConfigurationBuilder;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\Configuration\TestSuiteCollection;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use PHPUnit\TextUI\XmlConfiguration\Loader;
use ReflectionClass;

#[CoversClass(ShowEffectiveConfigurationCommand::class)]
#[Small]
#[Group('textui')]
#[Group('textui/commands')]
final class ShowEffectiveConfigurationCommandTest extends TestCase
{
    private string $workingDirectory;

    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: non-empty-string}>
     */
    public static function executionOrderProvider(): array
    {
        return [
            'default'                    => ['default', '  executionOrder: (none)' . PHP_EOL],
            'random'                     => ['random', '  executionOrder:' . PHP_EOL . '    - random' . PHP_EOL],
            'reverse'                    => ['reverse', '  executionOrder:' . PHP_EOL . '    - reverse' . PHP_EOL],
            'defects'                    => ['defects', '  executionOrder:' . PHP_EOL . '    - defects' . PHP_EOL],
            'duration-ascending'         => ['duration-ascending', '  executionOrder:' . PHP_EOL . '    - duration-ascending' . PHP_EOL],
            'duration-descending'        => ['duration-descending', '  executionOrder:' . PHP_EOL . '    - duration-descending' . PHP_EOL],
            'size-ascending'             => ['size-ascending', '  executionOrder:' . PHP_EOL . '    - size-ascending' . PHP_EOL],
            'size-descending'            => ['size-descending', '  executionOrder:' . PHP_EOL . '    - size-descending' . PHP_EOL],
            'modified-ascending'         => ['modified-ascending', '  executionOrder:' . PHP_EOL . '    - modified-ascending' . PHP_EOL],
            'modified-descending'        => ['modified-descending', '  executionOrder:' . PHP_EOL . '    - modified-descending' . PHP_EOL],
            'duration-ascending,defects' => ['duration-ascending,defects', '  executionOrder:' . PHP_EOL . '    - duration-ascending' . PHP_EOL . '    - defects' . PHP_EOL],
            'defects,duration-ascending' => ['defects,duration-ascending', '  executionOrder:' . PHP_EOL . '    - defects' . PHP_EOL . '    - duration-ascending' . PHP_EOL],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: bool}>
     */
    public static function pathProvider(): array
    {
        return [
            'relative path'                                          => ['build/junit.xml', false],
            'relative path that leaves and enters working directory' => ['build/../build/./junit.xml', false],
            'relative path that leaves working directory'            => ['build/../../junit.xml', true],
            'parent of working directory'                            => ['../junit.xml', true],
            'absolute path'                                          => ['/path/outside/of/working/directory/junit.xml', true],
            'absolute path with drive letter'                        => ['Z:\path\outside\of\working\directory\junit.xml', true],
            'absolute path on another computer'                      => ['\\\\computer\share\junit.xml', true],
            'stream'                                                 => ['socket://127.0.0.1:1234', false],
        ];
    }

    /**
     * The tests are run inside the directory of the fixture: the path of a
     * file inside the working directory is shown relative to it.
     */
    protected function setUp(): void
    {
        $workingDirectory = getcwd();

        $this->assertIsString($workingDirectory);

        $this->workingDirectory = $workingDirectory;

        chdir($this->fixturePath());
    }

    protected function tearDown(): void
    {
        chdir($this->workingDirectory);
    }

    public function testShowsWorkingDirectoryBeforeWhatIsExecuted(): void
    {
        $this->assertStringStartsWith(
            'Working directory: ' . $this->fixturePath() . PHP_EOL .
            PHP_EOL .
            'Executes:' . PHP_EOL,
            $this->execute($this->configuration()),
        );
    }

    public function testShowsWhatIsExecutedBeforeTheSettings(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            'Executes:' . PHP_EOL .
            '  Bootstrap scripts:' . PHP_EOL .
            '    - bootstrap.php' . PHP_EOL .
            '  Extensions:' . PHP_EOL .
            '    - PHPUnit\TestFixture\ShowEffectiveConfiguration\Extension' . PHP_EOL .
            '  PHP configuration settings:' . PHP_EOL .
            '    - memory_limit=-1' . PHP_EOL .
            '  Include paths:' . PHP_EOL .
            '    - src' . PHP_EOL .
            '  Test files: 2' . PHP_EOL .
            PHP_EOL .
            'Writes:',
            $this->execute($this->configuration()),
        );
    }

    public function testShowsThatNothingIsExecutedAndThatNothingIsWritten(): void
    {
        $configuration = new Merger($this->createStub(Emitter::class))->merge(
            new CliConfigurationBuilder($this->createStub(Emitter::class))->fromParameters(['--do-not-record-test-run-history']),
            DefaultConfiguration::create(),
        );

        $this->assertStringContainsString(
            PHP_EOL .
            'Executes:' . PHP_EOL .
            '  Bootstrap scripts: (none)' . PHP_EOL .
            '  Extensions: (none)' . PHP_EOL .
            '  PHP configuration settings: (none)' . PHP_EOL .
            '  Include paths: (none)' . PHP_EOL .
            '  Test files: 0' . PHP_EOL .
            PHP_EOL .
            'Writes: (none)' . PHP_EOL .
            PHP_EOL .
            'Settings:' . PHP_EOL,
            $this->execute($configuration),
        );
    }

    public function testDoesNotShowExtensionsAsExecutedWhenExtensionsAreNotLoaded(): void
    {
        $this->assertStringContainsString(
            PHP_EOL . '  Extensions: (none)' . PHP_EOL,
            $this->execute($this->configuration('--no-extensions')),
        );
    }

    public function testShowsWhyNumberOfTestFilesThatAreExecutedIsNotKnown(): void
    {
        $result = new ShowEffectiveConfigurationCommand(
            $this->configuration('phpunit', 'does-not-exist'),
            $this->createStub(Emitter::class),
        )->execute();

        $this->assertStringContainsString(
            PHP_EOL . '  Test files: Test file "does-not-exist" not found' . PHP_EOL,
            $result->output(),
        );
    }

    public function testShowsWhereTestRunWritesTo(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            'Writes:' . PHP_EOL .
            '  Test run history: .phpunit.result.cache' . PHP_EOL .
            '  Code coverage report (Clover XML): build/clover.xml' . PHP_EOL .
            '  Code coverage report (Cobertura XML): build/cobertura.xml' . PHP_EOL .
            '  Code coverage report (Crap4J XML): build/crap4j.xml' . PHP_EOL .
            '  Code coverage report (HTML): build/html' . PHP_EOL .
            '  Code coverage report (JSONL): build/jsonl' . PHP_EOL .
            '  Code coverage report (OpenClover XML): build/openclover.xml' . PHP_EOL .
            '  Code coverage report (PHP): build/coverage.php' . PHP_EOL .
            '  Code coverage report (text): build/coverage.txt' . PHP_EOL .
            '  Code coverage report (XML): build/xml' . PHP_EOL .
            '  Logfile (JSON): build/result.json' . PHP_EOL .
            '  Logfile (JUnit XML): build/junit.xml' . PHP_EOL .
            '  Logfile (Open Test Reporting XML): build/otr.xml' . PHP_EOL .
            '  Logfile (TeamCity): build/teamcity.txt' . PHP_EOL .
            '  Logfile (TestDox HTML): build/testdox.html' . PHP_EOL .
            '  Logfile (TestDox text): build/testdox.txt' . PHP_EOL .
            '  Baseline: build/baseline.xml' . PHP_EOL .
            PHP_EOL .
            'Settings:' . PHP_EOL,
            $this->execute(
                $this->configuration(
                    '--coverage-clover',
                    'build/clover.xml',
                    '--coverage-cobertura',
                    'build/cobertura.xml',
                    '--coverage-crap4j',
                    'build/crap4j.xml',
                    '--coverage-html',
                    'build/html',
                    '--coverage-jsonl',
                    'build/jsonl',
                    '--coverage-openclover',
                    'build/openclover.xml',
                    '--coverage-php',
                    'build/coverage.php',
                    '--coverage-text=build/coverage.txt',
                    '--coverage-xml',
                    'build/xml',
                    '--log-json',
                    'build/result.json',
                    '--log-junit',
                    'build/junit.xml',
                    '--log-otr',
                    'build/otr.xml',
                    '--log-teamcity',
                    'build/teamcity.txt',
                    '--testdox-html',
                    'build/testdox.html',
                    '--testdox-text',
                    'build/testdox.txt',
                    '--generate-baseline',
                    'build/baseline.xml',
                ),
            ),
        );
    }

    public function testShowsLogfileForEventsAsSomethingThatIsWritten(): void
    {
        $directory = realpath(sys_get_temp_dir());

        $this->assertIsString($directory);

        $this->assertStringContainsString(
            PHP_EOL .
            '  Logfile (events): ' . $directory . DIRECTORY_SEPARATOR . 'events.txt (outside of the working directory)' . PHP_EOL,
            $this->execute(
                $this->configuration(
                    '--log-events-text',
                    $directory . DIRECTORY_SEPARATOR . 'events.txt',
                ),
            ),
        );
    }

    public function testShowsTestImpactDataAsSomethingThatIsWritten(): void
    {
        $directory = realpath(sys_get_temp_dir());

        $this->assertIsString($directory);

        $this->assertStringContainsString(
            PHP_EOL . '  Test impact data: ' . $directory . ' (outside of the working directory)' . PHP_EOL,
            $this->execute($this->configuration('--cache-directory', $directory, '--record-test-impact-data')),
        );
    }

    public function testDoesNotShowTestImpactDataAsSomethingThatIsWrittenWhenItIsNotRecorded(): void
    {
        $directory = realpath(sys_get_temp_dir());

        $this->assertIsString($directory);

        $this->assertStringNotContainsString(
            'Test impact data:',
            $this->execute($this->configuration('--cache-directory', $directory, '--do-not-record-test-impact-data')),
        );
    }

    public function testDoesNotShowTestImpactDataAsSomethingThatIsWrittenWhenThereIsNoCacheDirectory(): void
    {
        $this->assertStringNotContainsString(
            'Test impact data:',
            $this->execute($this->configuration('--record-test-impact-data')),
        );
    }

    public function testDoesNotShowStandardOutputAsSomethingThatIsWritten(): void
    {
        $output = $this->execute(
            $this->configuration('--do-not-record-test-run-history', '--log-json', 'php://stdout', '--coverage-text'),
        );

        $this->assertStringContainsString(PHP_EOL . 'Writes: (none)' . PHP_EOL, $output);
    }

    public function testDoesNotShowCacheDirectoryThatCanBeUsedAsSomethingThatIsWritten(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-cache-directory-' . bin2hex(random_bytes(8));

        try {
            $output = $this->execute(
                $this->configuration('--do-not-record-test-run-history', '--cache-directory', $directory),
            );
        } finally {
            rmdir($directory);
        }

        $this->assertStringContainsString(PHP_EOL . 'Writes: (none)' . PHP_EOL, $output);
    }

    public function testShowsThatTestRunIsNotStartedWhenCacheDirectoryCannotBeCreated(): void
    {
        // a directory cannot be created below a file
        $directory = __FILE__ . DIRECTORY_SEPARATOR . 'cache';

        $this->assertStringContainsString(
            PHP_EOL .
            'Writes:' . PHP_EOL .
            '  Cache directory: ' . $directory . ' (outside of the working directory) (cannot be created, a test run is not started)' . PHP_EOL,
            $this->execute(
                $this->configuration('--do-not-record-test-run-history', '--cache-directory', $directory),
            ),
        );
    }

    #[DataProvider('pathProvider')]
    public function testMarksPathThatIsNotInsideWorkingDirectory(string $path, bool $outside): void
    {
        $expected = '  Logfile (JUnit XML): ' . $path;

        if ($outside) {
            $expected .= ' (outside of the working directory)';
        }

        $this->assertStringContainsString(
            PHP_EOL . $expected . PHP_EOL,
            $this->execute($this->configuration('--log-junit', $path)),
        );
    }

    public function testShowsAbsolutePathInsideWorkingDirectoryRelativeToIt(): void
    {
        $path = $this->fixturePath() . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'junit.xml';

        $this->assertStringContainsString(
            PHP_EOL . '  Logfile (JUnit XML): ' . $this->path('build/junit.xml') . PHP_EOL,
            $this->execute($this->configuration('--log-junit', $path)),
        );
    }

    public function testShowsFilesThatAreNotInsideWorkingDirectoryAsTheyAre(): void
    {
        chdir($this->fixturePath('tests'));

        $output = $this->execute($this->configuration());

        $this->assertStringContainsString(
            PHP_EOL .
            'Test files:' . PHP_EOL .
            '  unit:' . PHP_EOL .
            '    - ' . $this->path('unit/ExampleTest.php') . PHP_EOL,
            $output,
        );

        $this->assertStringContainsString(
            PHP_EOL .
            'Source files:' . PHP_EOL .
            '  - ' . $this->fixturePath('src/Example.php') . PHP_EOL,
            $output,
        );

        $this->assertStringContainsString(
            PHP_EOL .
            '  Bootstrap scripts:' . PHP_EOL .
            '    - ' . $this->fixturePath('bootstrap.php') . ' (outside of the working directory)' . PHP_EOL,
            $output,
        );
    }

    public function testShowsPathsInSettingsAsTheyAre(): void
    {
        $this->assertStringContainsString(
            PHP_EOL . '  bootstrap: ' . $this->fixturePath('bootstrap.php') . PHP_EOL,
            $this->execute($this->configuration()),
        );
    }

    public function testMarksBootstrapScriptThatIsNotInsideWorkingDirectory(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            '  Bootstrap scripts:' . PHP_EOL .
            '    - ../bootstrap.php (outside of the working directory)' . PHP_EOL,
            $this->execute($this->configuration('--bootstrap', '../bootstrap.php')),
        );
    }

    public function testShowsEverySettingOfTheConfiguration(): void
    {
        $output = $this->execute($this->configuration());

        foreach (new ReflectionClass(Configuration::class)->getProperties() as $property) {
            // the test suites are shown in a section of their own
            if ((string) $property->getType() === TestSuiteCollection::class) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/^  ' . $property->getName() . ':/m',
                $output,
                'Setting ' . $property->getName() . ' is not shown',
            );
        }
    }

    public function testShowsSettingsInAlphabeticalOrder(): void
    {
        $output = $this->execute($this->configuration());

        $this->assertStringContainsString(
            '  failOnPhpunitWarning: true' . PHP_EOL .
            '  failOnRisky: true' . PHP_EOL .
            '  failOnSelfDeprecation: false' . PHP_EOL,
            $output,
        );
    }

    public function testShowsSettingThatIsNotSetAndSettingThatIsSetToEmptyString(): void
    {
        $output = $this->execute($this->configuration());

        $this->assertStringContainsString('  coverageClover: (not set)' . PHP_EOL, $output);
        $this->assertStringContainsString('  includeTestSuite: ""' . PHP_EOL, $output);
        $this->assertStringContainsString('  groups: (none)' . PHP_EOL, $output);
    }

    public function testShowsSettingsThatAreCompoundValues(): void
    {
        $output = $this->execute($this->configuration());

        $this->assertStringContainsString(
            '  extensionBootstrappers:' . PHP_EOL .
            '    - className: PHPUnit\TestFixture\ShowEffectiveConfiguration\Extension' . PHP_EOL .
            '      parameters:' . PHP_EOL .
            '        key: value' . PHP_EOL,
            $output,
        );

        // an object that has exactly one property is shown as the value of that property
        $this->assertStringContainsString(
            '    includePaths:' . PHP_EOL .
            '      - ' . $this->fixturePath('src') . PHP_EOL,
            $output,
        );

        $this->assertStringContainsString(
            '    iniSettings:' . PHP_EOL .
            '      - name: memory_limit' . PHP_EOL .
            '        value: -1' . PHP_EOL,
            $output,
        );

        $this->assertStringContainsString(
            '  testSuffixes:' . PHP_EOL .
            '    - Test.php' . PHP_EOL .
            '    - .phpt' . PHP_EOL,
            $output,
        );
    }

    #[DataProvider('executionOrderProvider')]
    public function testShowsExecutionOrderAsTheValuesThatAreUsedToConfigureIt(string $orderBy, string $executionOrder): void
    {
        // the setting is followed by the next setting, not by further list items
        $this->assertMatchesRegularExpression(
            '/^' . preg_quote($executionOrder, '/') . '  \w/m',
            $this->execute($this->configuration('--order-by', $orderBy)),
        );
    }

    public function testDoesNotShowListsOfFilesTheWayTheyAreConfigured(): void
    {
        $output = $this->execute($this->configuration());

        $this->assertStringNotContainsString('includeDirectories', $output);
        $this->assertStringNotContainsString('excludeFiles', $output);
        $this->assertStringNotContainsString('  testSuite:', $output);
    }

    public function testShowsTestFilesOfTestSuitesAfterIncludeAndExcludeRulesHaveBeenApplied(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            'Test files:' . PHP_EOL .
            '  unit:' . PHP_EOL .
            '    - ' . $this->path('tests/unit/ExampleTest.php') . PHP_EOL .
            '  integration:' . PHP_EOL .
            '    - ' . $this->path('tests/integration/IntegrationTest.php') . ' (groups: slow, database)' . PHP_EOL .
            PHP_EOL,
            $this->execute($this->configuration()),
        );
    }

    public function testShowsTestFilesThatAreSelectedOnCommandLineSortedByPath(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            'Test files:' . PHP_EOL .
            '  CLI Arguments:' . PHP_EOL .
            '    - ' . $this->path('tests/integration/IntegrationTest.php') . PHP_EOL .
            '    - ' . $this->path('tests/unit/ExampleTest.php') . PHP_EOL .
            '    - ' . $this->path('tests/unit/ExcludedTest.php') . PHP_EOL .
            PHP_EOL,
            $this->execute(
                $this->configuration(
                    // the first parameter is the name of the script that was invoked
                    'phpunit',
                    $this->fixturePath('tests/unit'),
                    $this->fixturePath() . '/tests/../tests/integration/IntegrationTest.php',
                ),
            ),
        );
    }

    public function testShowsSourceFilesAfterIncludeAndExcludeRulesHaveBeenApplied(): void
    {
        $this->assertStringContainsString(
            PHP_EOL .
            'Source files:' . PHP_EOL .
            '  - ' . $this->path('src/Example.php') . PHP_EOL .
            '  - ' . $this->path('src/Generated.php') . PHP_EOL .
            PHP_EOL .
            'Source files excluded from code coverage:' . PHP_EOL .
            '  - ' . $this->path('src/Generated.php') . PHP_EOL,
            $this->execute($this->configuration()),
        );
    }

    public function testShowsThatThereAreNoFiles(): void
    {
        $configuration = new Merger($this->createStub(Emitter::class))->merge(
            new CliConfigurationBuilder($this->createStub(Emitter::class))->fromParameters([]),
            DefaultConfiguration::create(),
        );

        $this->assertStringEndsWith(
            PHP_EOL .
            'Test files: (none)' . PHP_EOL .
            PHP_EOL .
            'Source files: (none)' . PHP_EOL .
            PHP_EOL .
            'Source files excluded from code coverage: (none)' . PHP_EOL,
            $this->execute($configuration),
        );
    }

    public function testShowsWhyTestFilesCannotBeResolved(): void
    {
        $result = new ShowEffectiveConfigurationCommand(
            $this->configuration('phpunit', 'does-not-exist'),
            $this->createStub(Emitter::class),
        )->execute();

        $this->assertStringContainsString(
            PHP_EOL . 'Test files: Test file "does-not-exist" not found' . PHP_EOL,
            $result->output(),
        );

        $this->assertSame(Result::FAILURE, $result->shellExitCode());
    }

    public function testShowsControlCharactersAndLineBreaksInSettingsAsEscapeSequences(): void
    {
        $this->assertStringContainsString(
            '  filter: one\u{001B}[31mtwo\u{000A}three' . PHP_EOL,
            $this->execute($this->configuration('--filter', "one\x1b[31mtwo\nthree")),
        );
    }

    private function execute(Configuration $configuration): string
    {
        $result = new ShowEffectiveConfigurationCommand($configuration, $this->createStub(Emitter::class))->execute();

        $this->assertSame(Result::SUCCESS, $result->shellExitCode());

        return $result->output();
    }

    private function configuration(string ...$parameters): Configuration
    {
        return new Merger($this->createStub(Emitter::class))->merge(
            new CliConfigurationBuilder($this->createStub(Emitter::class))->fromParameters($parameters),
            new Loader($this->createStub(Emitter::class))->load($this->fixturePath('phpunit.xml')),
        );
    }

    /**
     * A path relative to the working directory as it is shown on the
     * operating system the tests are run on.
     */
    private function path(string $path): string
    {
        return str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    /**
     * @return non-empty-string
     */
    private function fixturePath(string $path = ''): string
    {
        $path = realpath(__DIR__ . '/../../../../end-to-end/cli/show-effective-configuration/_files/' . $path);

        $this->assertIsString($path);
        $this->assertNotSame('', $path);

        return $path;
    }
}
