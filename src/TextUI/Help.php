<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI;

use const PHP_EOL;
use function count;
use function defined;
use function explode;
use function max;
use function preg_replace_callback;
use function str_pad;
use function str_repeat;
use function strlen;
use function wordwrap;
use PHPUnit\Util\Color;
use SebastianBergmann\Environment\Console;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Help
{
    private const string LEFT_MARGIN       = '  ';
    private int $lengthOfLongestOptionName = 0;
    private readonly int $columnsAvailableForDescription;
    private bool $hasColor;

    public function __construct(?int $width = null, ?bool $withColor = null)
    {
        if ($width === null) {
            $width = (new Console)->getNumberOfColumns();
        }

        if ($withColor === null) {
            $this->hasColor = (new Console)->hasColorSupport();
        } else {
            $this->hasColor = $withColor;
        }

        $maxLength = (int) ($width / 2) - 4;

        foreach ($this->elements() as $options) {
            foreach ($options as $option) {
                if (isset($option['arg']) && strlen($option['arg']) <= $maxLength) {
                    $this->lengthOfLongestOptionName = max($this->lengthOfLongestOptionName, strlen($option['arg']));
                }
            }
        }

        $this->columnsAvailableForDescription = $width - $this->lengthOfLongestOptionName - 4;
    }

    public function generate(): string
    {
        if ($this->hasColor) {
            return $this->writeWithColor();
        }

        return $this->writeWithoutColor();
    }

    private function writeWithoutColor(): string
    {
        $buffer = '';

        foreach ($this->elements() as $section => $options) {
            $buffer .= "{$section}:" . PHP_EOL;

            if ($section !== 'Usage') {
                $buffer .= PHP_EOL;
            }

            foreach ($options as $option) {
                if (isset($option['spacer'])) {
                    $buffer .= PHP_EOL;
                }

                if (isset($option['text'])) {
                    $buffer .= self::LEFT_MARGIN . $option['text'] . PHP_EOL;
                }

                if (isset($option['arg'])) {
                    if (strlen($option['arg']) > $this->lengthOfLongestOptionName) {
                        $buffer .= self::LEFT_MARGIN . $option['arg'] . PHP_EOL;
                        $buffer .= str_repeat(' ', $this->lengthOfLongestOptionName + 3) . $option['desc'] . PHP_EOL;
                    } else {
                        $arg = str_pad($option['arg'], $this->lengthOfLongestOptionName);

                        $buffer .= self::LEFT_MARGIN . $arg . ' ' . $option['desc'] . PHP_EOL;
                    }
                }
            }

            $buffer .= PHP_EOL;
        }

        return $buffer;
    }

    private function writeWithColor(): string
    {
        $buffer = '';

        foreach ($this->elements() as $section => $options) {
            $buffer .= Color::colorize('fg-yellow', "{$section}:") . PHP_EOL;

            if ($section !== 'Usage') {
                $buffer .= PHP_EOL;
            }

            foreach ($options as $option) {
                if (isset($option['spacer'])) {
                    $buffer .= PHP_EOL;
                }

                if (isset($option['text'])) {
                    $buffer .= self::LEFT_MARGIN . $option['text'] . PHP_EOL;
                }

                if (isset($option['arg'])) {
                    if (strlen($option['arg']) > $this->lengthOfLongestOptionName) {
                        $buffer .= self::LEFT_MARGIN . Color::colorize('fg-green', $option['arg']) . PHP_EOL;

                        $desc = explode(PHP_EOL, wordwrap($option['desc'], $this->columnsAvailableForDescription, PHP_EOL));

                        $buffer .= str_repeat(' ', $this->lengthOfLongestOptionName + 3) . $desc[0] . PHP_EOL;

                        for ($i = 1; $i < count($desc); $i++) {
                            $buffer .= str_repeat(' ', $this->lengthOfLongestOptionName + 3) . $desc[$i] . PHP_EOL;
                        }
                    } else {
                        $arg = Color::colorize('fg-green', str_pad($option['arg'], $this->lengthOfLongestOptionName));
                        $arg = preg_replace_callback(
                            '/(<[^>]+>)/',
                            static fn (array $matches): string => Color::colorize('fg-cyan', $matches[0]),
                            $arg,
                        );

                        $desc = explode(PHP_EOL, wordwrap($option['desc'], $this->columnsAvailableForDescription, PHP_EOL));

                        $buffer .= self::LEFT_MARGIN . $arg . ' ' . $desc[0] . PHP_EOL;

                        for ($i = 1; $i < count($desc); $i++) {
                            $buffer .= str_repeat(' ', $this->lengthOfLongestOptionName + 3) . $desc[$i] . PHP_EOL;
                        }
                    }
                }
            }

            $buffer .= PHP_EOL;
        }

        return $buffer;
    }

    /**
     * @return array<non-empty-string, non-empty-list<array{arg: non-empty-string, desc: non-empty-string}|array{spacer: ''}|array{text: non-empty-string}>>
     */
    private function elements(): array
    {
        $pharElements = [];

        if (defined('__PHPUNIT_PHAR__')) {
            // @codeCoverageIgnoreStart
            $pharElements = [
                'PHAR' => [
                    ['arg' => '--manifest', 'desc' => 'Print Software Bill of Materials (SBOM) in plain-text format'],
                    ['arg' => '--sbom', 'desc' => 'Print Software Bill of Materials (SBOM) in CycloneDX XML format'],
                    ['arg' => '--composer-lock', 'desc' => 'Print composer.lock file used to build the PHAR'],
                ],
            ];
            // @codeCoverageIgnoreEnd
        }

        return [
            'Usage' => [
                ['text' => 'phpunit [options] <directory|file> ...'],
            ],

            'Configuration' => [
                ['arg' => '--bootstrap <file>', 'desc' => 'A PHP script that is included before the tests run'],
                ['arg' => '-c|--configuration <file>', 'desc' => 'Read configuration from XML file'],
                ['arg' => '--no-configuration', 'desc' => 'Ignore default configuration file (phpunit.xml)'],
                ['arg' => '--extension <class>', 'desc' => 'Register test runner extension with bootstrap <class>'],
                ['arg' => '--no-extensions', 'desc' => 'Do not register test runner extensions'],
                ['arg' => '--include-path <path(s)>', 'desc' => 'Prepend PHP\'s include_path with given path(s)'],
                ['arg' => '-d <key[=value]>', 'desc' => 'Sets a php.ini value'],
                ['arg' => '--cache-directory <dir>', 'desc' => 'Specify cache directory'],
                ['arg' => '--generate-configuration', 'desc' => 'Generate configuration file with suggested settings'],
                ['arg' => '--migrate-configuration', 'desc' => 'Migrate configuration file to current format'],
                ['arg' => '--validate-configuration', 'desc' => 'Validate XML configuration file'],
                ['arg' => '--show-effective-configuration', 'desc' => 'Show effective configuration without running bootstrap, extensions, or tests'],
                ['arg' => '--generate-baseline <file>', 'desc' => 'Generate baseline for issues'],
                ['arg' => '--use-baseline <file>', 'desc' => 'Use baseline to ignore issues'],
                ['arg' => '--ignore-baseline', 'desc' => 'Do not use baseline to ignore issues'],
            ],

            'Selection' => [
                ['arg' => '--all', 'desc' => 'Ignore test selection from XML configuration file'],
                ['arg' => '--list-suites', 'desc' => 'List available test suites'],
                ['arg' => '--testsuite <name>', 'desc' => 'Only run tests from the specified test suite(s)'],
                ['arg' => '--exclude-testsuite <name>', 'desc' => 'Exclude tests from the specified test suite(s)'],
                ['arg' => '--list-groups', 'desc' => 'List available test groups'],
                ['arg' => '--group <name>', 'desc' => 'Only run tests from the specified group(s); use "a+b" for the tests that are in group "a" and in group "b"'],
                ['arg' => '--exclude-group <name>', 'desc' => 'Exclude tests from the specified group(s); use "a+b" for the tests that are in group "a" and in group "b"'],
                ['arg' => '--covers <name>', 'desc' => 'Only run tests that intend to cover <name>'],
                ['arg' => '--uses <name>', 'desc' => 'Only run tests that intend to use <name>'],
                ['arg' => '--requires-php-extension <name>', 'desc' => 'Only run tests that require PHP extension <name>'],
                ['arg' => '--list-test-files', 'desc' => 'List available test files'],
                ['arg' => '--list-test-ids', 'desc' => 'List available tests as test IDs'],
                ['arg' => '--list-tests', 'desc' => 'List available tests'],
                ['arg' => '--list-tests-xml <file>', 'desc' => 'List available tests in XML format'],
                ['arg' => '--filter <pattern>', 'desc' => 'Filter which tests to run'],
                ['arg' => '--exclude-filter <pattern>', 'desc' => 'Exclude tests for the specified filter pattern'],
                ['arg' => '--test-suffix <suffixes>', 'desc' => 'Only search for test in files with specified suffix(es). Default: Test.php,.phpt'],
                ['arg' => '--test-files-file <file>', 'desc' => 'Only run test files listed in file (one file by line)'],
                ['arg' => '--run-test-id <test-id>', 'desc' => 'Only run the test identified by the specified test ID'],
                ['arg' => '--test-id-filter-file <file>', 'desc' => 'Only run tests listed by test ID in file (one test ID per line)'],
            ],

            'Execution' => [
                ['arg' => '--process-isolation', 'desc' => 'Run each test in a separate PHP process'],
                ['arg' => '--parallel <n>', 'desc' => 'Run test classes in parallel using <n> worker processes ("auto" for one worker process per available CPU core)'],
                ['arg' => '--recycle-workers-after <n>', 'desc' => 'Replace a parallel worker process with a fresh one after it has run <n> test classes (0 for never)'],
                ['spacer' => ''],

                ['arg' => '--strict-coverage', 'desc' => 'Be strict about code coverage metadata'],
                ['arg' => '--require-coverage-contribution', 'desc' => 'Be strict about tests that do not contribute to code coverage'],
                ['arg' => '--disallow-test-output', 'desc' => 'Be strict about output during tests'],
                ['arg' => '--enforce-time-limit', 'desc' => 'Enforce time limit based on test size'],
                ['arg' => '--default-time-limit <sec>', 'desc' => 'Timeout in seconds for tests that have no declared size'],
                ['arg' => '--timeout <sec>', 'desc' => 'Stop the test run after the specified number of seconds (wall-clock time for the entire run)'],
                ['arg' => '--do-not-report-useless-tests', 'desc' => 'Do not report tests that do not test anything'],
                ['spacer' => ''],

                ['arg' => '--stop-on-defect[=<n>]', 'desc' => 'Stop after first (or n-th) error, failure, warning, or risky test'],
                ['arg' => '--stop-on-error[=<n>]', 'desc' => 'Stop after first (or n-th) error'],
                ['arg' => '--stop-on-failure[=<n>]', 'desc' => 'Stop after first (or n-th) failure'],
                ['arg' => '--stop-on-warning[=<n>]', 'desc' => 'Stop after first (or n-th) warning'],
                ['arg' => '--stop-on-risky[=<n>]', 'desc' => 'Stop after first (or n-th) risky test'],
                ['arg' => '--stop-on-deprecation[=<n>]', 'desc' => 'Stop after first (or n-th) test that triggered a deprecation'],
                ['arg' => '--stop-on-notice[=<n>]', 'desc' => 'Stop after first (or n-th) test that triggered a notice'],
                ['arg' => '--stop-on-skipped[=<n>]', 'desc' => 'Stop after first (or n-th) skipped test'],
                ['arg' => '--stop-on-incomplete[=<n>]', 'desc' => 'Stop after first (or n-th) incomplete test'],
                ['spacer' => ''],

                ['arg' => '--fail-on-empty-test-suite', 'desc' => 'Signal failure using shell exit code when no tests were run'],
                ['arg' => '--fail-on-warning', 'desc' => 'Signal failure using shell exit code when a warning was triggered'],
                ['arg' => '--fail-on-risky', 'desc' => 'Signal failure using shell exit code when a test was considered risky'],
                ['arg' => '--fail-on-deprecation', 'desc' => 'Signal failure using shell exit code when a deprecation was triggered'],
                ['arg' => '--fail-on-self-deprecation', 'desc' => 'Signal failure using shell exit code when a deprecation was triggered in first-party code'],
                ['arg' => '--fail-on-direct-deprecation', 'desc' => 'Signal failure using shell exit code when a deprecation was triggered in third-party code called from first-party code'],
                ['arg' => '--fail-on-indirect-deprecation', 'desc' => 'Signal failure using shell exit code when a deprecation was triggered in third-party code called from third-party code'],
                ['arg' => '--fail-on-phpunit-deprecation', 'desc' => 'Signal failure using shell exit code when a PHPUnit deprecation was triggered'],
                ['arg' => '--fail-on-phpunit-notice', 'desc' => 'Signal failure using shell exit code when a PHPUnit notice was triggered'],
                ['arg' => '--fail-on-phpunit-warning', 'desc' => 'Signal failure using shell exit code when a PHPUnit warning was triggered'],
                ['arg' => '--fail-on-notice', 'desc' => 'Signal failure using shell exit code when a notice was triggered'],
                ['arg' => '--fail-on-skipped', 'desc' => 'Signal failure using shell exit code when a test was skipped'],
                ['arg' => '--fail-on-incomplete', 'desc' => 'Signal failure using shell exit code when a test was marked incomplete'],
                ['arg' => '--fail-on-all-issues', 'desc' => 'Signal failure using shell exit code when an issue is triggered'],
                ['spacer' => ''],

                ['arg' => '--do-not-fail-on-empty-test-suite', 'desc' => 'Do not signal failure using shell exit code when no tests were run'],
                ['arg' => '--do-not-fail-on-warning', 'desc' => 'Do not signal failure using shell exit code when a warning was triggered'],
                ['arg' => '--do-not-fail-on-risky', 'desc' => 'Do not signal failure using shell exit code when a test was considered risky'],
                ['arg' => '--do-not-fail-on-deprecation', 'desc' => 'Do not signal failure using shell exit code when a deprecation was triggered'],
                ['arg' => '--do-not-fail-on-self-deprecation', 'desc' => 'Do not signal failure using shell exit code when a deprecation was triggered in first-party code'],
                ['arg' => '--do-not-fail-on-direct-deprecation', 'desc' => 'Do not signal failure using shell exit code when a deprecation was triggered in third-party code called from first-party code'],
                ['arg' => '--do-not-fail-on-indirect-deprecation', 'desc' => 'Do not signal failure using shell exit code when a deprecation was triggered in third-party code called from third-party code'],
                ['arg' => '--do-not-fail-on-phpunit-deprecation', 'desc' => 'Do not signal failure using shell exit code when a PHPUnit deprecation was triggered'],
                ['arg' => '--do-not-fail-on-phpunit-notice', 'desc' => 'Do not signal failure using shell exit code when a PHPUnit notice was triggered'],
                ['arg' => '--do-not-fail-on-phpunit-warning', 'desc' => 'Do not signal failure using shell exit code when a PHPUnit warning was triggered'],
                ['arg' => '--do-not-fail-on-notice', 'desc' => 'Do not signal failure using shell exit code when a notice was triggered'],
                ['arg' => '--do-not-fail-on-skipped', 'desc' => 'Do not signal failure using shell exit code when a test was skipped'],
                ['arg' => '--do-not-fail-on-incomplete', 'desc' => 'Do not signal failure using shell exit code when a test was marked incomplete'],
                ['spacer' => ''],

                ['arg' => '--record-test-run-history', 'desc' => 'Record test run history'],
                ['arg' => '--do-not-record-test-run-history', 'desc' => 'Do not record test run history'],
                ['arg' => '--cache-test-index', 'desc' => 'Write test index to cache file'],
                ['arg' => '--do-not-cache-test-index', 'desc' => 'Do not write test index to cache file'],
                ['arg' => '--record-test-impact-data', 'desc' => 'Record test impact data'],
                ['arg' => '--do-not-record-test-impact-data', 'desc' => 'Do not record test impact data'],
                ['arg' => '--derive-test-impact-data-from-coverage-targets', 'desc' => 'Derive test impact data from code coverage targets'],
                ['arg' => '--do-not-derive-test-impact-data-from-coverage-targets', 'desc' => 'Do not derive test impact data from code coverage targets'],
                ['arg' => '--list-tests-that-depend-on <file>', 'desc' => 'List tests that depend on <file>'],
                ['arg' => '--only-impacted', 'desc' => 'Only run tests affected by what changed'],
                ['arg' => '--explain-impacted', 'desc' => 'Report which tests are affected by what changed, and why, without running them'],
                ['arg' => '--impacted-by <path>', 'desc' => 'Only run tests affected by <path>'],
                ['arg' => '--impacted-by-file <file>', 'desc' => 'Only run tests affected by the paths listed in <file> ("-" for standard input)'],
                ['spacer' => ''],

                ['arg' => '--warn-when-php-is-not-configured-for-development', 'desc' => 'Trigger a test runner warning when PHP is not configured for development'],
                ['arg' => '--do-not-warn-when-php-is-not-configured-for-development', 'desc' => 'Do not trigger a test runner warning when PHP is not configured for development'],
                ['spacer' => ''],

                ['arg' => '--order-by <order>', 'desc' => 'Run tests in order: default|defects|duration-ascending|duration-descending|modified-ascending|modified-descending|random|reverse|size-ascending|size-descending'],
                ['arg' => '--resolve-dependencies', 'desc' => 'Reorder tests to resolve dependencies between them (default)'],
                ['arg' => '--ignore-dependencies', 'desc' => 'Do not reorder tests to resolve dependencies between them'],
                ['arg' => '--random-order', 'desc' => 'Alias for "--order-by random"'],
                ['arg' => '--random-seed <N>', 'desc' => 'Use the specified seed for PHP\'s Mt19937 random number generator (mt_rand(), rand(), shuffle(), ...), for random test order, and for generating the examples of properties'],
                ['arg' => '--random-seed-from-git-commit', 'desc' => 'Use a seed that is derived from the Git commit that is checked out, so that test runs of the same commit use the same seed'],
                ['arg' => '--reseed-random-number-generators', 'desc' => 'Seed random number generators again before each test, test class, and data provider (default when tests are run in random order or when --random-seed or --random-seed-from-git-commit is used)'],
                ['arg' => '--do-not-reseed-random-number-generators', 'desc' => 'Do not seed random number generators, or only once per test run when --random-seed or --random-seed-from-git-commit is used'],
                ['arg' => '--repeat <N>', 'desc' => 'Run each test N times, stopping at the first failure'],
                ['arg' => '--retry <N>', 'desc' => 'Attempt each test up to N times, stopping at the first success'],
                ['arg' => '--property-examples <N>', 'desc' => 'Check N examples for each property that does not specify the number of its examples'],
                ['arg' => '--property-examples-multiplier <N>', 'desc' => 'Multiply the number of examples of every property by N, including properties that specify the number of their examples'],
                ['arg' => '--property-maximum-shrinking-attempts <N>', 'desc' => 'Make at most N attempts to shrink the counterexample of a falsified property (0 disables shrinking)'],
                ['arg' => '--reverse-order', 'desc' => 'Alias for "--order-by reverse"'],
            ],

            'Reporting' => [
                ['arg' => '--colors=<flag>', 'desc' => 'Use colors in output ("never", "auto" or "always")'],
                ['arg' => '--columns <n>', 'desc' => 'Number of columns to use for progress output'],
                ['arg' => '--columns max', 'desc' => 'Use maximum number of columns for progress output'],
                ['arg' => '--diff-context <n>', 'desc' => 'Number of context lines shown around changes in diffs (default: 3)'],
                ['arg' => '--stderr', 'desc' => 'Write to STDERR instead of STDOUT'],
                ['spacer' => ''],

                ['arg' => '--no-progress', 'desc' => 'Disable output of test execution progress'],
                ['arg' => '--no-results', 'desc' => 'Disable output of test results'],
                ['arg' => '--no-output', 'desc' => 'Disable all output'],
                ['spacer' => ''],

                ['arg' => '--display-incomplete', 'desc' => 'Display details for incomplete tests'],
                ['arg' => '--display-skipped', 'desc' => 'Display details for skipped tests'],
                ['arg' => '--display-deprecations', 'desc' => 'Display details for deprecations triggered by tests'],
                ['arg' => '--display-phpunit-deprecations', 'desc' => 'Display details for PHPUnit deprecations'],
                ['arg' => '--display-phpunit-notices', 'desc' => 'Display details for PHPUnit notices'],
                ['arg' => '--display-errors', 'desc' => 'Display details for errors triggered by tests'],
                ['arg' => '--display-notices', 'desc' => 'Display details for notices triggered by tests'],
                ['arg' => '--display-warnings', 'desc' => 'Display details for warnings triggered by tests'],
                ['arg' => '--display-all-issues', 'desc' => 'Display details for all issues that are triggered'],
                ['arg' => '--triggering-tests-limit <n>', 'desc' => 'Group and limit the tests listed for each issue to <n> entries'],
                ['arg' => '--display-property-statistics', 'desc' => 'Display statistics of the examples of properties'],
                ['arg' => '--reverse-list', 'desc' => 'Print defects in reverse order'],
                ['spacer' => ''],

                ['arg' => '--compact', 'desc' => 'Replace default progress and result output with compact format'],
                ['arg' => '--json', 'desc' => 'Replace all output with the result of the test run as a single JSON document'],
                ['arg' => '--details-limit <n>', 'desc' => 'For --compact and --json: limit each message, stack trace, and test output to <n> characters'],
                ['arg' => '--teamcity', 'desc' => 'Replace default progress and result output with TeamCity format'],
                ['arg' => '--testdox', 'desc' => 'Replace default result output with TestDox format'],
                ['arg' => '--testdox-summary', 'desc' => 'Repeat TestDox output for tests with errors, failures, or issues'],
                ['spacer' => ''],

                ['arg' => '--debug', 'desc' => 'Replace default progress and result output with debugging information'],
                ['arg' => '--with-telemetry', 'desc' => 'Include telemetry information in debugging information output'],
            ],

            'Logging' => [
                ['arg' => '--log-json <file>', 'desc' => 'Write result of the test run as a single JSON document to file'],
                ['arg' => '--log-junit <file>', 'desc' => 'Write test results in JUnit XML format to file'],
                ['arg' => '--log-otr <file>', 'desc' => 'Write test results in Open Test Reporting XML format to file'],
                ['arg' => '--log-teamcity <file>', 'desc' => 'Write test results in TeamCity format to file'],
                ['arg' => '--testdox-html <file>', 'desc' => 'Write test results in TestDox format (HTML) to file'],
                ['arg' => '--testdox-text <file>', 'desc' => 'Write test results in TestDox format (plain text) to file'],
                ['arg' => '--log-events-text <file>', 'desc' => 'Stream events as plain text to file'],
                ['arg' => '--include-git-information', 'desc' => 'Include Git information in supported formats'],
                ['arg' => '--no-logging', 'desc' => 'Ignore logging configured in the XML configuration file'],
            ],

            'Code Coverage' => [
                ['arg' => '--coverage-clover <file>', 'desc' => 'Write code coverage report in Clover XML format to file'],
                ['arg' => '--coverage-openclover <file>', 'desc' => 'Write code coverage report in OpenClover XML format to file'],
                ['arg' => '--coverage-cobertura <file>', 'desc' => 'Write code coverage report in Cobertura XML format to file'],
                ['arg' => '--coverage-crap4j <file>', 'desc' => 'Write code coverage report in Crap4J XML format to file'],
                ['arg' => '--coverage-html <dir>', 'desc' => 'Write code coverage report in HTML format to directory'],
                ['arg' => '--without-class-view', 'desc' => 'Render code coverage report in HTML format without class view'],
                ['arg' => '--without-file-view', 'desc' => 'Render code coverage report in HTML format without file view'],
                ['arg' => '--coverage-jsonl <dir>', 'desc' => 'Write code coverage report in JSONL format to directory'],
                ['arg' => '--gaps-only', 'desc' => 'Option for code coverage report in JSONL format: only report what is not covered'],
                ['arg' => '--coverage-php <file>', 'desc' => 'Write serialized code coverage data to file'],
                ['arg' => '--coverage-text=<file>', 'desc' => 'Write code coverage report in text format to file [default: standard output]'],
                ['arg' => '--only-summary-for-coverage-text', 'desc' => 'Option for code coverage report in text format: only show summary'],
                ['arg' => '--show-uncovered-for-coverage-text', 'desc' => 'Option for code coverage report in text format: show uncovered files'],
                ['arg' => '--coverage-xml <dir>', 'desc' => 'Write code coverage report in XML format to directory'],
                ['arg' => '--exclude-source-from-xml-coverage', 'desc' => 'Exclude <source> element from code coverage report in XML format'],
                ['arg' => '--warm-coverage-cache', 'desc' => 'Warm static analysis cache'],
                ['arg' => '--coverage-filter <dir>', 'desc' => 'Include <dir> in code coverage reporting'],
                ['arg' => '--branch-coverage', 'desc' => 'Report branch coverage in addition to line coverage'],
                ['arg' => '--path-coverage', 'desc' => 'Report path coverage in addition to line/branch coverage'],
                ['arg' => '--disable-coverage-ignore', 'desc' => 'Disable metadata for ignoring code coverage'],
                ['arg' => '--disable-coverage-targeting', 'desc' => 'Disable metadata for code coverage targeting'],
                ['arg' => '--no-coverage', 'desc' => 'Ignore code coverage reporting configured in the XML configuration file'],
            ],
            ...$pharElements,

            'Miscellaneous' => [
                ['arg' => '-h|--help', 'desc' => 'Prints this usage information'],
                ['arg' => '--version', 'desc' => 'Prints the version and exits'],
                ['arg' => '--atleast-version <min>', 'desc' => 'Checks that version is greater than <min> and exits'],
                ['arg' => '--check-version', 'desc' => 'Checks whether PHPUnit is the latest version and exits'],
                ['arg' => '--check-php-configuration', 'desc' => 'Checks whether PHP configuration follows best practices'],
            ],
        ];
    }
}
