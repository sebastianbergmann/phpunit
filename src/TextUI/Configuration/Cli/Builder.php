<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\CliArguments;

use const DIRECTORY_SEPARATOR;
use function assert;
use function basename;
use function explode;
use function getcwd;
use function is_file;
use function is_numeric;
use function max;
use function sprintf;
use function strtolower;
use Fidry\CpuCoreCounter\CpuCoreCounter;
use PHPUnit\Event\Emitter;
use PHPUnit\Runner\ExecutionOrder\Order;
use PHPUnit\TextUI\Configuration\ExecutionOrderParser;
use PHPUnit\TextUI\Configuration\ExecutionOrderSource;
use PHPUnit\TextUI\Configuration\InvalidExecutionOrderException;
use PHPUnit\Util\Filesystem;
use SebastianBergmann\CliParser\Exception as CliParserException;
use SebastianBergmann\CliParser\Parser as CliParser;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Builder
{
    /**
     * @var non-empty-list<non-empty-string>
     */
    private const array LONG_OPTIONS = [
        'all',
        'atleast-version=',
        'bootstrap=',
        'record-test-run-history',
        'do-not-record-test-run-history',
        'cache-test-index',
        'do-not-cache-test-index',
        'record-test-impact-data',
        'do-not-record-test-impact-data',
        'derive-test-impact-data-from-coverage-targets',
        'do-not-derive-test-impact-data-from-coverage-targets',
        'list-tests-that-depend-on=',
        'only-impacted',
        'explain-impacted',
        'impacted-by=',
        'impacted-by-file=',
        'cache-directory=',
        'check-version',
        'check-php-configuration',
        'warn-when-php-is-not-configured-for-development',
        'do-not-warn-when-php-is-not-configured-for-development',
        'colors==',
        'columns=',
        'configuration=',
        'warm-coverage-cache',
        'coverage-filter=',
        'coverage-clover=',
        'coverage-cobertura=',
        'coverage-crap4j=',
        'coverage-html=',
        'without-class-view',
        'without-file-view',
        'coverage-jsonl=',
        'gaps-only',
        'coverage-openclover=',
        'coverage-php=',
        'coverage-text==',
        'only-summary-for-coverage-text',
        'show-uncovered-for-coverage-text',
        'coverage-xml=',
        'exclude-source-from-xml-coverage',
        'path-coverage',
        'branch-coverage',
        'disallow-test-output',
        'display-all-issues',
        'display-incomplete',
        'display-skipped',
        'display-deprecations',
        'display-phpunit-deprecations',
        'display-phpunit-notices',
        'display-errors',
        'display-notices',
        'display-warnings',
        'display-property-statistics',
        'default-time-limit=',
        'diff-context=',
        'triggering-tests-limit=',
        'enforce-time-limit',
        'exclude-group=',
        'filter=',
        'exclude-filter=',
        'generate-baseline=',
        'use-baseline=',
        'ignore-baseline',
        'generate-configuration',
        'globals-backup',
        'group=',
        'covers=',
        'uses=',
        'requires-php-extension=',
        'help',
        'resolve-dependencies',
        'ignore-dependencies',
        'include-path=',
        'list-groups',
        'list-suites',
        'list-test-files',
        'list-test-ids',
        'list-tests',
        'list-tests-xml=',
        'log-json=',
        'log-junit=',
        'log-otr=',
        'include-git-information',
        'log-teamcity=',
        'migrate-configuration',
        'validate-configuration',
        'show-effective-configuration',
        'no-configuration',
        'no-coverage',
        'no-logging',
        'no-extensions',
        'no-output',
        'no-progress',
        'no-results',
        'order-by=',
        'process-isolation',
        'parallel=',
        'recycle-workers-after=',
        'property-examples=',
        'property-examples-multiplier=',
        'property-maximum-shrinking-attempts=',
        'do-not-report-useless-tests',
        'random-order',
        'random-seed=',
        'random-seed-from-git-commit',
        'reseed-random-number-generators',
        'do-not-reseed-random-number-generators',
        'repeat=',
        'retry=',
        'timeout=',
        'details-limit=',
        'reverse-order',
        'reverse-list',
        'static-backup',
        'stderr',
        'fail-on-all-issues',
        'fail-on-deprecation',
        'fail-on-self-deprecation',
        'fail-on-direct-deprecation',
        'fail-on-indirect-deprecation',
        'fail-on-phpunit-deprecation',
        'fail-on-phpunit-notice',
        'fail-on-phpunit-warning',
        'fail-on-empty-test-suite',
        'fail-on-incomplete',
        'fail-on-notice',
        'fail-on-risky',
        'fail-on-skipped',
        'fail-on-warning',
        'do-not-fail-on-deprecation',
        'do-not-fail-on-self-deprecation',
        'do-not-fail-on-direct-deprecation',
        'do-not-fail-on-indirect-deprecation',
        'do-not-fail-on-phpunit-deprecation',
        'do-not-fail-on-phpunit-notice',
        'do-not-fail-on-phpunit-warning',
        'do-not-fail-on-empty-test-suite',
        'do-not-fail-on-incomplete',
        'do-not-fail-on-notice',
        'do-not-fail-on-risky',
        'do-not-fail-on-skipped',
        'do-not-fail-on-warning',
        'stop-on-defect==',
        'stop-on-deprecation==',
        'stop-on-error==',
        'stop-on-failure==',
        'stop-on-incomplete==',
        'stop-on-notice==',
        'stop-on-risky==',
        'stop-on-skipped==',
        'stop-on-warning==',
        'strict-coverage',
        'require-coverage-contribution',
        'disable-coverage-ignore',
        'disable-coverage-targeting',
        'strict-global-state',
        'compact',
        'json',
        'teamcity',
        'testdox',
        'testdox-summary',
        'testdox-html=',
        'testdox-text=',
        'test-suffix=',
        'testsuite=',
        'exclude-testsuite=',
        'test-files-file=',
        'test-id-filter-file=',
        'run-test-id=',
        'log-events-text=',
        'version',
        'debug',
        'with-telemetry',
        'extension=',
    ];

    private const string SHORT_OPTIONS = 'd:c:h';

    /**
     * @var list<array{non-empty-string, non-empty-string}>
     */
    private const array CONFLICTING_OPTIONS = [
        ['--record-test-run-history', '--do-not-record-test-run-history'],
        ['--cache-test-index', '--do-not-cache-test-index'],
        ['--record-test-impact-data', '--do-not-record-test-impact-data'],
        ['--derive-test-impact-data-from-coverage-targets', '--do-not-derive-test-impact-data-from-coverage-targets'],
        ['--derive-test-impact-data-from-coverage-targets', '--do-not-record-test-impact-data'],
        ['--no-coverage', '--record-test-impact-data'],
        ['--only-impacted', '--impacted-by'],
        ['--only-impacted', '--impacted-by-file'],
        ['--warn-when-php-is-not-configured-for-development', '--do-not-warn-when-php-is-not-configured-for-development'],
        ['--fail-on-deprecation', '--do-not-fail-on-deprecation'],
        ['--fail-on-self-deprecation', '--do-not-fail-on-self-deprecation'],
        ['--fail-on-direct-deprecation', '--do-not-fail-on-direct-deprecation'],
        ['--fail-on-indirect-deprecation', '--do-not-fail-on-indirect-deprecation'],
        ['--fail-on-phpunit-deprecation', '--do-not-fail-on-phpunit-deprecation'],
        ['--fail-on-phpunit-notice', '--do-not-fail-on-phpunit-notice'],
        ['--fail-on-phpunit-warning', '--do-not-fail-on-phpunit-warning'],
        ['--fail-on-empty-test-suite', '--do-not-fail-on-empty-test-suite'],
        ['--fail-on-incomplete', '--do-not-fail-on-incomplete'],
        ['--fail-on-notice', '--do-not-fail-on-notice'],
        ['--fail-on-risky', '--do-not-fail-on-risky'],
        ['--fail-on-skipped', '--do-not-fail-on-skipped'],
        ['--fail-on-warning', '--do-not-fail-on-warning'],
        ['--resolve-dependencies', '--ignore-dependencies'],
        ['--random-order', '--reverse-order'],
        ['--reseed-random-number-generators', '--do-not-reseed-random-number-generators'],
        ['--repeat', '--retry'],
        ['--generate-baseline', '--ignore-baseline'],
        ['--generate-baseline', '--use-baseline'],
        ['--no-output', '--compact'],
        ['--no-output', '--teamcity'],
        ['--no-output', '--testdox'],
        ['--no-output', '--testdox-summary'],
        ['--no-output', '--debug'],
        ['--compact', '--teamcity'],
        ['--compact', '--testdox'],
        ['--compact', '--testdox-summary'],
        ['--compact', '--debug'],
        ['--json', '--no-output'],
        ['--json', '--no-progress'],
        ['--json', '--no-results'],
        ['--json', '--stderr'],
        ['--json', '--compact'],
        ['--json', '--teamcity'],
        ['--json', '--testdox'],
        ['--json', '--testdox-summary'],
        ['--json', '--debug'],
    ];

    /**
     * @var list<non-empty-string>
     */
    private const array COMMAND_OPTIONS = [
        '--atleast-version',
        '--check-php-configuration',
        '--check-version',
        '--generate-configuration',
        '--help',
        '--list-groups',
        '--list-suites',
        '--list-test-files',
        '--list-test-ids',
        '--list-tests',
        '--list-tests-xml',
        '--migrate-configuration',
        '--show-effective-configuration',
        '--validate-configuration',
        '--version',
        '--warm-coverage-cache',
    ];

    /**
     * @var array<string, non-negative-int>
     */
    private array $processed = [];
    private readonly Emitter $emitter;

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    /**
     * @param list<string> $parameters
     *
     * @throws Exception
     */
    public function fromParameters(array $parameters): Configuration
    {
        try {
            $options = (new CliParser)->parse(
                $parameters,
                self::SHORT_OPTIONS,
                self::LONG_OPTIONS,
            );
        } catch (CliParserException $e) {
            throw new Exception(
                $e->getMessage(),
                $e->getCode(),
                $e,
            );
        }

        $all                                      = null;
        $atLeastVersion                           = null;
        $backupGlobals                            = null;
        $backupStaticProperties                   = null;
        $beStrictAboutChangesToGlobalState        = null;
        $bootstrap                                = null;
        $cacheDirectory                           = null;
        $recordTestRunHistory                     = null;
        $cacheTestIndex                           = null;
        $recordTestImpactData                     = null;
        $deriveTestImpactDataFromCoverageTargets  = null;
        $listTestsThatDependOn                    = null;
        $onlyImpacted                             = false;
        $explainImpacted                          = false;
        $impactedBy                               = null;
        $impactedByFile                           = null;
        $checkPhpConfiguration                    = false;
        $checkVersion                             = false;
        $colors                                   = null;
        $columns                                  = null;
        $configuration                            = null;
        $warmCoverageCache                        = false;
        $coverageFilter                           = null;
        $coverageClover                           = null;
        $coverageCobertura                        = null;
        $coverageCrap4J                           = null;
        $coverageHtml                             = null;
        $withoutClassView                         = null;
        $withoutFileView                          = null;
        $coverageJsonl                            = null;
        $gapsOnly                                 = null;
        $coverageOpenClover                       = null;
        $coveragePhp                              = null;
        $coverageText                             = null;
        $coverageTextShowUncoveredFiles           = null;
        $coverageTextShowOnlySummary              = null;
        $coverageXml                              = null;
        $excludeSourceFromXmlCoverage             = null;
        $pathCoverage                             = null;
        $branchCoverage                           = null;
        $defaultTimeLimit                         = null;
        $diffContext                              = null;
        $triggeringTestsLimit                     = null;
        $disableCodeCoverageIgnore                = null;
        $disableCoverageTargeting                 = null;
        $disallowTestOutput                       = null;
        $displayAllIssues                         = null;
        $displayIncomplete                        = null;
        $displaySkipped                           = null;
        $displayDeprecations                      = null;
        $displayPhpunitDeprecations               = null;
        $displayPhpunitNotices                    = null;
        $displayErrors                            = null;
        $displayNotices                           = null;
        $displayWarnings                          = null;
        $displayPropertyStatistics                = null;
        $enforceTimeLimit                         = null;
        $excludeGroups                            = null;
        $executionOrder                           = null;
        $failOnAllIssues                          = null;
        $failOnDeprecation                        = null;
        $failOnSelfDeprecation                    = null;
        $failOnDirectDeprecation                  = null;
        $failOnIndirectDeprecation                = null;
        $failOnPhpunitDeprecation                 = null;
        $failOnPhpunitNotice                      = null;
        $failOnPhpunitWarning                     = null;
        $failOnEmptyTestSuite                     = null;
        $failOnIncomplete                         = null;
        $failOnNotice                             = null;
        $failOnRisky                              = null;
        $failOnSkipped                            = null;
        $failOnWarning                            = null;
        $doNotFailOnDeprecation                   = null;
        $doNotFailOnSelfDeprecation               = null;
        $doNotFailOnDirectDeprecation             = null;
        $doNotFailOnIndirectDeprecation           = null;
        $doNotFailOnPhpunitDeprecation            = null;
        $doNotFailOnPhpunitNotice                 = null;
        $doNotFailOnPhpunitWarning                = null;
        $doNotFailOnEmptyTestSuite                = null;
        $doNotFailOnIncomplete                    = null;
        $doNotFailOnNotice                        = null;
        $doNotFailOnRisky                         = null;
        $doNotFailOnSkipped                       = null;
        $doNotFailOnWarning                       = null;
        $stopOnDefect                             = null;
        $stopOnDeprecation                        = null;
        $specificDeprecationToStopOn              = null;
        $stopOnError                              = null;
        $stopOnFailure                            = null;
        $stopOnIncomplete                         = null;
        $stopOnNotice                             = null;
        $stopOnRisky                              = null;
        $stopOnSkipped                            = null;
        $stopOnWarning                            = null;
        $filter                                   = null;
        $excludeFilter                            = null;
        $generateBaseline                         = null;
        $useBaseline                              = null;
        $ignoreBaseline                           = false;
        $generateConfiguration                    = false;
        $migrateConfiguration                     = false;
        $validateConfiguration                    = false;
        $showEffectiveConfiguration               = false;
        $groups                                   = null;
        $testsCovering                            = null;
        $testsUsing                               = null;
        $testsRequiringPhpExtension               = null;
        $help                                     = false;
        $includePath                              = null;
        $iniSettings                              = [];
        $jsonLogfile                              = null;
        $junitLogfile                             = null;
        $otrLogfile                               = null;
        $includeGitInformation                    = null;
        $listGroups                               = false;
        $listSuites                               = false;
        $listTestFiles                            = false;
        $listTestIds                              = false;
        $listTests                                = false;
        $listTestsXml                             = null;
        $noCoverage                               = null;
        $noExtensions                             = null;
        $noOutput                                 = null;
        $noProgress                               = null;
        $noResults                                = null;
        $noLogging                                = null;
        $processIsolation                         = null;
        $numberOfParallelWorkers                  = null;
        $numberOfTestClassesBeforeWorkerRecycling = null;
        $randomSeed                               = null;
        $randomSeedFromGitCommit                  = false;
        $reseedRandomNumberGenerators             = null;
        $propertyExamples                         = null;
        $propertyExamplesMultiplier               = null;
        $propertyMaximumShrinkingAttempts         = null;
        $repeat                                   = null;
        $retry                                    = null;
        $timeout                                  = null;
        $detailsLimit                             = null;
        $reportUselessTests                       = null;
        $resolveDependencies                      = null;
        $reverseList                              = null;
        $stderr                                   = null;
        $strictCoverage                           = null;
        $requireCoverageContribution              = null;
        $teamcityLogfile                          = null;
        $testdoxHtmlFile                          = null;
        $testdoxTextFile                          = null;
        $testSuffixes                             = null;
        $testSuite                                = null;
        $excludeTestSuite                         = null;
        $testFilesFile                            = null;
        $testIdFile                               = null;
        $testIdFilter                             = null;
        $useDefaultConfiguration                  = true;
        $version                                  = false;
        $logEventsText                            = null;
        $printerCompact                           = null;
        $printerJson                              = null;
        $printerTeamCity                          = null;
        $printerTestDox                           = null;
        $printerTestDoxSummary                    = null;
        $debug                                    = false;
        $withTelemetry                            = false;
        $extensions                               = [];
        $warnWhenPhpIsNotConfiguredForDevelopment = null;

        foreach ($options[0] as $option) {
            $optionAllowedMultipleTimes = false;

            switch ($option[0]) {
                case '--all':
                    $all = true;

                    break;

                case '--colors':
                    $colors = \PHPUnit\TextUI\Configuration\Configuration::COLOR_AUTO;

                    if ($option[1] !== null) {
                        $colors = $option[1];
                    }

                    break;

                case '--bootstrap':
                    $bootstrap = $option[1];

                    break;

                case '--cache-directory':
                    $cacheDirectory = $option[1];

                    break;

                case '--record-test-run-history':
                    $recordTestRunHistory = true;

                    break;

                case '--do-not-record-test-run-history':
                    $recordTestRunHistory = false;

                    break;

                case '--cache-test-index':
                    $cacheTestIndex = true;

                    break;

                case '--do-not-cache-test-index':
                    $cacheTestIndex = false;

                    break;

                case '--record-test-impact-data':
                    $recordTestImpactData = true;

                    break;

                case '--do-not-record-test-impact-data':
                    $recordTestImpactData = false;

                    break;

                case '--derive-test-impact-data-from-coverage-targets':
                    $deriveTestImpactDataFromCoverageTargets = true;

                    break;

                case '--do-not-derive-test-impact-data-from-coverage-targets':
                    $deriveTestImpactDataFromCoverageTargets = false;

                    break;

                case '--list-tests-that-depend-on':
                    $listTestsThatDependOn = $this->requireNonEmptyValue($option[1], '--list-tests-that-depend-on');

                    break;

                case '--only-impacted':
                    $onlyImpacted = true;

                    break;

                case '--explain-impacted':
                    $explainImpacted = true;

                    break;

                case '--impacted-by':
                    if ($impactedBy === null) {
                        $impactedBy = [];
                    }

                    $impactedBy[] = $this->requireNonEmptyValue($option[1], '--impacted-by');

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--impacted-by-file':
                    $impactedByFile = $this->requireNonEmptyValue($option[1], '--impacted-by-file');

                    break;

                case '--columns':
                    if (is_numeric($option[1])) {
                        $columns = (int) $option[1];
                    } elseif ($option[1] === 'max') {
                        $columns = 'max';
                    }

                    break;

                case 'c':
                case '--configuration':
                    $configuration = $option[1];

                    break;

                case '--warm-coverage-cache':
                    $warmCoverageCache = true;

                    break;

                case '--coverage-clover':
                    $coverageClover = $option[1];

                    break;

                case '--coverage-cobertura':
                    $coverageCobertura = $option[1];

                    break;

                case '--coverage-crap4j':
                    $coverageCrap4J = $option[1];

                    break;

                case '--coverage-html':
                    $coverageHtml = $option[1];

                    break;

                case '--without-class-view':
                    $withoutClassView = true;

                    break;

                case '--without-file-view':
                    $withoutFileView = true;

                    break;

                case '--coverage-jsonl':
                    $coverageJsonl = $option[1];

                    break;

                case '--gaps-only':
                    $gapsOnly = true;

                    break;

                case '--coverage-php':
                    $coveragePhp = $option[1];

                    break;

                case '--coverage-openclover':
                    $coverageOpenClover = $option[1];

                    break;

                case '--coverage-text':
                    if ($option[1] === null) {
                        $option[1] = 'php://stdout';
                    }

                    $coverageText = $option[1];

                    break;

                case '--only-summary-for-coverage-text':
                    $coverageTextShowOnlySummary = true;

                    break;

                case '--show-uncovered-for-coverage-text':
                    $coverageTextShowUncoveredFiles = true;

                    break;

                case '--coverage-xml':
                    $coverageXml = $option[1];

                    break;

                case '--exclude-source-from-xml-coverage':
                    $excludeSourceFromXmlCoverage = true;

                    break;

                case '--path-coverage':
                    $pathCoverage = true;

                    break;

                case '--branch-coverage':
                    $branchCoverage = true;

                    break;

                case 'd':
                    assert($option[1] !== null);

                    $tmp = explode('=', $option[1]);

                    if (isset($tmp[0])) {
                        assert($tmp[0] !== '');

                        if (isset($tmp[1])) {
                            assert($tmp[1] !== '');

                            $iniSettings[$tmp[0]] = $tmp[1];
                        } else {
                            $iniSettings[$tmp[0]] = '1';
                        }
                    }

                    $optionAllowedMultipleTimes = true;

                    break;

                case 'h':
                case '--help':
                    $help = true;

                    break;

                case '--filter':
                    $filter = $option[1];

                    break;

                case '--exclude-filter':
                    $excludeFilter = $option[1];

                    break;

                case '--testsuite':
                    $testSuite = $option[1];

                    break;

                case '--exclude-testsuite':
                    $excludeTestSuite = $option[1];

                    break;

                case '--test-files-file':
                    $testFilesFile = $option[1];

                    break;

                case '--test-id-filter-file':
                    $testIdFile = $option[1];

                    break;

                case '--run-test-id':
                    $testIdFilter = $option[1];

                    break;

                case '--generate-baseline':
                    assert($option[1] !== null);

                    $generateBaseline = $option[1];

                    if (basename($generateBaseline) === $generateBaseline) {
                        $generateBaseline = getcwd() . DIRECTORY_SEPARATOR . $generateBaseline;
                    }

                    break;

                case '--use-baseline':
                    assert($option[1] !== null);

                    $useBaseline = $option[1];

                    if (basename($useBaseline) === $useBaseline && !is_file($useBaseline)) {
                        $useBaseline = getcwd() . DIRECTORY_SEPARATOR . $useBaseline;
                    }

                    break;

                case '--ignore-baseline':
                    $ignoreBaseline = true;

                    break;

                case '--generate-configuration':
                    $generateConfiguration = true;

                    break;

                case '--migrate-configuration':
                    $migrateConfiguration = true;

                    break;

                case '--validate-configuration':
                    $validateConfiguration = true;

                    break;

                case '--show-effective-configuration':
                    $showEffectiveConfiguration = true;

                    break;

                case '--group':
                    if ($groups === null) {
                        $groups = [];
                    }

                    $groups[] = $this->requireNonEmptyValue($option[1], '--group');

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--exclude-group':
                    if ($excludeGroups === null) {
                        $excludeGroups = [];
                    }

                    $excludeGroups[] = $this->requireNonEmptyValue($option[1], '--exclude-group');

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--covers':
                    if ($testsCovering === null) {
                        $testsCovering = [];
                    }

                    $testsCovering[] = strtolower($this->requireNonEmptyValue($option[1], '--covers'));

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--uses':
                    if ($testsUsing === null) {
                        $testsUsing = [];
                    }

                    $testsUsing[] = strtolower($this->requireNonEmptyValue($option[1], '--uses'));

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--requires-php-extension':
                    if ($testsRequiringPhpExtension === null) {
                        $testsRequiringPhpExtension = [];
                    }

                    $testsRequiringPhpExtension[] = strtolower($this->requireNonEmptyValue($option[1], '--requires-php-extension'));

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--test-suffix':
                    if ($testSuffixes === null) {
                        $testSuffixes = [];
                    }

                    $testSuffixes[] = $this->requireNonEmptyValue($option[1], '--test-suffix');

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--include-path':
                    $includePath = $option[1];

                    break;

                case '--list-groups':
                    $listGroups = true;

                    break;

                case '--list-suites':
                    $listSuites = true;

                    break;

                case '--list-test-files':
                    $listTestFiles = true;

                    break;

                case '--list-test-ids':
                    $listTestIds = true;

                    break;

                case '--list-tests':
                    $listTests = true;

                    break;

                case '--list-tests-xml':
                    $listTestsXml = $option[1];

                    break;

                case '--log-json':
                    $jsonLogfile = $option[1];

                    break;

                case '--log-junit':
                    $junitLogfile = $option[1];

                    break;

                case '--log-otr':
                    $otrLogfile = $option[1];

                    break;

                case '--include-git-information':
                    $includeGitInformation = true;

                    break;

                case '--log-teamcity':
                    $teamcityLogfile = $option[1];

                    break;

                case '--order-by':
                    assert($option[1] !== null);

                    try {
                        $executionOrder = (new ExecutionOrderParser)->parse(
                            $option[1],
                            ExecutionOrderSource::CommandLineOption,
                        );
                    } catch (InvalidExecutionOrderException $e) {
                        throw new Exception($e->getMessage());
                    }

                    break;

                case '--process-isolation':
                    $processIsolation = true;

                    break;

                case '--parallel':
                    if ($option[1] === 'auto') {
                        $numberOfParallelWorkers = (new CpuCoreCounter)->getAvailableForParallelisation()->availableCpus;

                        break;
                    }

                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--parallel %s" ignored because "%s" is neither a positive integer nor "auto"',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $numberOfParallelWorkers = (int) $option[1];

                    break;

                case '--recycle-workers-after':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 0) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--recycle-workers-after %s" ignored because "%s" is not a non-negative integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $numberOfTestClassesBeforeWorkerRecycling = (int) $option[1];

                    break;

                case '--stderr':
                    $stderr = true;

                    break;

                case '--fail-on-all-issues':
                    $failOnAllIssues = true;

                    break;

                case '--fail-on-deprecation':
                    $failOnDeprecation = true;

                    break;

                case '--fail-on-self-deprecation':
                    $failOnSelfDeprecation = true;

                    break;

                case '--fail-on-direct-deprecation':
                    $failOnDirectDeprecation = true;

                    break;

                case '--fail-on-indirect-deprecation':
                    $failOnIndirectDeprecation = true;

                    break;

                case '--fail-on-phpunit-deprecation':
                    $failOnPhpunitDeprecation = true;

                    break;

                case '--fail-on-phpunit-notice':
                    $failOnPhpunitNotice = true;

                    break;

                case '--fail-on-phpunit-warning':
                    $failOnPhpunitWarning = true;

                    break;

                case '--fail-on-empty-test-suite':
                    $failOnEmptyTestSuite = true;

                    break;

                case '--fail-on-incomplete':
                    $failOnIncomplete = true;

                    break;

                case '--fail-on-notice':
                    $failOnNotice = true;

                    break;

                case '--fail-on-risky':
                    $failOnRisky = true;

                    break;

                case '--fail-on-skipped':
                    $failOnSkipped = true;

                    break;

                case '--fail-on-warning':
                    $failOnWarning = true;

                    break;

                case '--do-not-fail-on-deprecation':
                    $doNotFailOnDeprecation = true;

                    break;

                case '--do-not-fail-on-self-deprecation':
                    $doNotFailOnSelfDeprecation = true;

                    break;

                case '--do-not-fail-on-direct-deprecation':
                    $doNotFailOnDirectDeprecation = true;

                    break;

                case '--do-not-fail-on-indirect-deprecation':
                    $doNotFailOnIndirectDeprecation = true;

                    break;

                case '--do-not-fail-on-phpunit-deprecation':
                    $doNotFailOnPhpunitDeprecation = true;

                    break;

                case '--do-not-fail-on-phpunit-notice':
                    $doNotFailOnPhpunitNotice = true;

                    break;

                case '--do-not-fail-on-phpunit-warning':
                    $doNotFailOnPhpunitWarning = true;

                    break;

                case '--do-not-fail-on-empty-test-suite':
                    $doNotFailOnEmptyTestSuite = true;

                    break;

                case '--do-not-fail-on-incomplete':
                    $doNotFailOnIncomplete = true;

                    break;

                case '--do-not-fail-on-notice':
                    $doNotFailOnNotice = true;

                    break;

                case '--do-not-fail-on-risky':
                    $doNotFailOnRisky = true;

                    break;

                case '--do-not-fail-on-skipped':
                    $doNotFailOnSkipped = true;

                    break;

                case '--do-not-fail-on-warning':
                    $doNotFailOnWarning = true;

                    break;

                case '--stop-on-defect':
                    $stopOnDefect = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-deprecation':
                    $stopOnDeprecation = $this->parseStopOnValue($option[1]);

                    if ($option[1] !== null && !is_numeric($option[1])) {
                        $specificDeprecationToStopOn = $option[1];
                    }

                    break;

                case '--stop-on-error':
                    $stopOnError = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-failure':
                    $stopOnFailure = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-incomplete':
                    $stopOnIncomplete = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-notice':
                    $stopOnNotice = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-risky':
                    $stopOnRisky = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-skipped':
                    $stopOnSkipped = $this->parseStopOnValue($option[1]);

                    break;

                case '--stop-on-warning':
                    $stopOnWarning = $this->parseStopOnValue($option[1]);

                    break;

                case '--compact':
                    $printerCompact = true;

                    break;

                case '--json':
                    $printerJson = true;

                    break;

                case '--teamcity':
                    $printerTeamCity = true;

                    break;

                case '--testdox':
                    $printerTestDox = true;

                    break;

                case '--testdox-summary':
                    $printerTestDoxSummary = true;

                    break;

                case '--testdox-html':
                    $testdoxHtmlFile = $option[1];

                    break;

                case '--testdox-text':
                    $testdoxTextFile = $option[1];

                    break;

                case '--no-configuration':
                    $useDefaultConfiguration = false;

                    break;

                case '--no-extensions':
                    $noExtensions = true;

                    break;

                case '--no-coverage':
                    $noCoverage = true;

                    break;

                case '--no-logging':
                    $noLogging = true;

                    break;

                case '--no-output':
                    $noOutput = true;

                    break;

                case '--no-progress':
                    $noProgress = true;

                    break;

                case '--no-results':
                    $noResults = true;

                    break;

                case '--globals-backup':
                    $this->emitter->testRunnerTriggeredPhpunitDeprecation(
                        'The "--globals-backup" CLI option is deprecated and will be removed in PHPUnit 15.',
                    );

                    $backupGlobals = true;

                    break;

                case '--static-backup':
                    $this->emitter->testRunnerTriggeredPhpunitDeprecation(
                        'The "--static-backup" CLI option is deprecated and will be removed in PHPUnit 15.',
                    );

                    $backupStaticProperties = true;

                    break;

                case '--atleast-version':
                    $atLeastVersion = $option[1];

                    break;

                case '--version':
                    $version = true;

                    break;

                case '--do-not-report-useless-tests':
                    $reportUselessTests = false;

                    break;

                case '--strict-coverage':
                    $strictCoverage = true;

                    break;

                case '--require-coverage-contribution':
                    $requireCoverageContribution = true;

                    break;

                case '--disable-coverage-ignore':
                    $disableCodeCoverageIgnore = true;

                    break;

                case '--disable-coverage-targeting':
                    $disableCoverageTargeting = true;

                    break;

                case '--strict-global-state':
                    $this->emitter->testRunnerTriggeredPhpunitDeprecation(
                        'The "--strict-global-state" CLI option is deprecated and will be removed in PHPUnit 15.',
                    );

                    $beStrictAboutChangesToGlobalState = true;

                    break;

                case '--disallow-test-output':
                    $disallowTestOutput = true;

                    break;

                case '--display-all-issues':
                    $displayAllIssues = true;

                    break;

                case '--display-incomplete':
                    $displayIncomplete = true;

                    break;

                case '--display-skipped':
                    $displaySkipped = true;

                    break;

                case '--display-deprecations':
                    $displayDeprecations = true;

                    break;

                case '--display-phpunit-deprecations':
                    $displayPhpunitDeprecations = true;

                    break;

                case '--display-phpunit-notices':
                    $displayPhpunitNotices = true;

                    break;

                case '--display-errors':
                    $displayErrors = true;

                    break;

                case '--display-notices':
                    $displayNotices = true;

                    break;

                case '--display-warnings':
                    $displayWarnings = true;

                    break;

                case '--display-property-statistics':
                    $displayPropertyStatistics = true;

                    break;

                case '--default-time-limit':
                    $defaultTimeLimit = (int) $option[1];

                    break;

                case '--diff-context':
                    $diffContext = $this->requirePositiveIntValue($option[1], '--diff-context');

                    break;

                case '--triggering-tests-limit':
                    $triggeringTestsLimit = $this->requireNonNegativeIntValue($option[1], '--triggering-tests-limit');

                    break;

                case '--enforce-time-limit':
                    $enforceTimeLimit = true;

                    break;

                case '--reverse-list':
                    $reverseList = true;

                    break;

                case '--check-php-configuration':
                    $checkPhpConfiguration = true;

                    break;

                case '--warn-when-php-is-not-configured-for-development':
                    $warnWhenPhpIsNotConfiguredForDevelopment = true;

                    break;

                case '--do-not-warn-when-php-is-not-configured-for-development':
                    $warnWhenPhpIsNotConfiguredForDevelopment = false;

                    break;

                case '--check-version':
                    $checkVersion = true;

                    break;

                case '--coverage-filter':
                    if ($coverageFilter === null) {
                        $coverageFilter = [];
                    }

                    $coverageFilter[] = $this->requireNonEmptyValue($option[1], '--coverage-filter');

                    $optionAllowedMultipleTimes = true;

                    break;

                case '--random-order':
                    $executionOrder = [Order::Random];

                    break;

                case '--random-seed':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--random-seed %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $randomSeed = (int) $option[1];

                    break;

                case '--random-seed-from-git-commit':
                    $randomSeedFromGitCommit = true;

                    break;

                case '--reseed-random-number-generators':
                    $reseedRandomNumberGenerators = true;

                    break;

                case '--do-not-reseed-random-number-generators':
                    $reseedRandomNumberGenerators = false;

                    break;

                case '--repeat':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--repeat %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $repeat = (int) $option[1];

                    break;

                case '--retry':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--retry %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $retry = (int) $option[1];

                    break;

                case '--property-examples':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--property-examples %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $propertyExamples = (int) $option[1];

                    break;

                case '--property-examples-multiplier':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--property-examples-multiplier %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $propertyExamplesMultiplier = (int) $option[1];

                    break;

                case '--property-maximum-shrinking-attempts':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 0) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--property-maximum-shrinking-attempts %s" ignored because "%s" is not a non-negative integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $propertyMaximumShrinkingAttempts = (int) $option[1];

                    break;

                case '--timeout':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--timeout %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $timeout = (int) $option[1];

                    break;

                case '--details-limit':
                    if (!is_numeric($option[1]) ||
                        (string) (int) $option[1] !== $option[1] ||
                        (int) $option[1] < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Option "--details-limit %s" ignored because "%s" is not a positive integer',
                                $option[1],
                                $option[1],
                            ),
                        );

                        break;
                    }

                    $detailsLimit = (int) $option[1];

                    break;

                case '--resolve-dependencies':
                    $resolveDependencies = true;

                    break;

                case '--ignore-dependencies':
                    $resolveDependencies = false;

                    break;

                case '--reverse-order':
                    $executionOrder = [Order::Reverse];

                    break;

                case '--log-events-text':
                    $logEventsTextPath = $this->requireNonEmptyValue($option[1], '--log-events-text');
                    $logEventsText     = Filesystem::resolveStreamOrFile($logEventsTextPath);

                    if ($logEventsText === false) {
                        throw new Exception(
                            sprintf(
                                'The path "%s" specified for the --log-events-text option could not be resolved',
                                $logEventsTextPath,
                            ),
                        );
                    }

                    break;

                case '--debug':
                    $debug = true;

                    break;

                case '--with-telemetry':
                    $withTelemetry = true;

                    break;

                case '--extension':
                    $extensions[] = $this->requireNonEmptyValue($option[1], '--extension');

                    $optionAllowedMultipleTimes = true;

                    break;
            }

            if ($optionAllowedMultipleTimes) {
                $this->processed[$option[0]] = 1;
            } else {
                $this->markProcessed($option[0]);
            }
        }

        if ($iniSettings === []) {
            $iniSettings = null;
        }

        if ($extensions === []) {
            $extensions = null;
        }

        $this->warnAboutConflictingOptions();

        $arguments = [];

        foreach ($options[1] as $argument) {
            // @codeCoverageIgnoreStart
            if ($argument === '') {
                continue;
            }
            // @codeCoverageIgnoreEnd

            $arguments[] = $argument;
        }

        return new Configuration(
            $arguments,
            $testFilesFile,
            $testIdFile,
            $testIdFilter,
            $all,
            $atLeastVersion,
            $backupGlobals,
            $backupStaticProperties,
            $beStrictAboutChangesToGlobalState,
            $bootstrap,
            $cacheDirectory,
            $recordTestRunHistory,
            $checkPhpConfiguration,
            $warnWhenPhpIsNotConfiguredForDevelopment,
            $checkVersion,
            $colors,
            $columns,
            $configuration,
            $coverageClover,
            $coverageCobertura,
            $coverageCrap4J,
            $coverageHtml,
            $withoutClassView,
            $withoutFileView,
            $coverageJsonl,
            $gapsOnly,
            $coverageOpenClover,
            $coveragePhp,
            $coverageText,
            $coverageTextShowUncoveredFiles,
            $coverageTextShowOnlySummary,
            $coverageXml,
            $excludeSourceFromXmlCoverage,
            $pathCoverage,
            $branchCoverage,
            $warmCoverageCache,
            $defaultTimeLimit,
            $diffContext,
            $triggeringTestsLimit,
            $disableCodeCoverageIgnore,
            $disableCoverageTargeting,
            $disallowTestOutput,
            $enforceTimeLimit,
            $excludeGroups,
            $executionOrder,
            $failOnAllIssues,
            $failOnDeprecation,
            $failOnSelfDeprecation,
            $failOnDirectDeprecation,
            $failOnIndirectDeprecation,
            $failOnPhpunitDeprecation,
            $failOnPhpunitNotice,
            $failOnPhpunitWarning,
            $failOnEmptyTestSuite,
            $failOnIncomplete,
            $failOnNotice,
            $failOnRisky,
            $failOnSkipped,
            $failOnWarning,
            $doNotFailOnDeprecation,
            $doNotFailOnSelfDeprecation,
            $doNotFailOnDirectDeprecation,
            $doNotFailOnIndirectDeprecation,
            $doNotFailOnPhpunitDeprecation,
            $doNotFailOnPhpunitNotice,
            $doNotFailOnPhpunitWarning,
            $doNotFailOnEmptyTestSuite,
            $doNotFailOnIncomplete,
            $doNotFailOnNotice,
            $doNotFailOnRisky,
            $doNotFailOnSkipped,
            $doNotFailOnWarning,
            $stopOnDefect,
            $stopOnDeprecation,
            $specificDeprecationToStopOn,
            $stopOnError,
            $stopOnFailure,
            $stopOnIncomplete,
            $stopOnNotice,
            $stopOnRisky,
            $stopOnSkipped,
            $stopOnWarning,
            $filter,
            $excludeFilter,
            $generateBaseline,
            $useBaseline,
            $ignoreBaseline,
            $generateConfiguration,
            $migrateConfiguration,
            $validateConfiguration,
            $showEffectiveConfiguration,
            $groups,
            $testsCovering,
            $testsUsing,
            $testsRequiringPhpExtension,
            $help,
            $includePath,
            $iniSettings,
            $jsonLogfile,
            $junitLogfile,
            $otrLogfile,
            $includeGitInformation,
            $listGroups,
            $listSuites,
            $listTestFiles,
            $listTestIds,
            $listTests,
            $listTestsXml,
            $noCoverage,
            $noExtensions,
            $noOutput,
            $noProgress,
            $noResults,
            $noLogging,
            $processIsolation,
            $randomSeed,
            $randomSeedFromGitCommit,
            $reseedRandomNumberGenerators,
            $propertyExamples,
            $propertyExamplesMultiplier,
            $propertyMaximumShrinkingAttempts,
            $repeat,
            $retry,
            $timeout,
            $detailsLimit,
            $reportUselessTests,
            $resolveDependencies,
            $reverseList,
            $stderr,
            $strictCoverage,
            $requireCoverageContribution,
            $teamcityLogfile,
            $testdoxHtmlFile,
            $testdoxTextFile,
            $testSuffixes,
            $testSuite,
            $excludeTestSuite,
            $useDefaultConfiguration,
            $displayAllIssues,
            $displayIncomplete,
            $displaySkipped,
            $displayDeprecations,
            $displayPhpunitDeprecations,
            $displayPhpunitNotices,
            $displayErrors,
            $displayNotices,
            $displayWarnings,
            $displayPropertyStatistics,
            $version,
            $coverageFilter,
            $logEventsText,
            $printerCompact,
            $printerJson,
            $printerTeamCity,
            $printerTestDox,
            $printerTestDoxSummary,
            $debug,
            $withTelemetry,
            $extensions,
            $cacheTestIndex,
            $recordTestImpactData,
            $deriveTestImpactDataFromCoverageTargets,
            $listTestsThatDependOn,
            $onlyImpacted,
            $explainImpacted,
            $impactedBy,
            $impactedByFile,
            $numberOfParallelWorkers,
            $numberOfTestClassesBeforeWorkerRecycling,
        );
    }

    private function markProcessed(string $option): void
    {
        if (!isset($this->processed[$option])) {
            $this->processed[$option] = 1;

            return;
        }

        $this->processed[$option]++;

        if ($this->processed[$option] === 2) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Option %s cannot be used more than once',
                    $option,
                ),
            );
        }
    }

    private function warnAboutConflictingOptions(): void
    {
        foreach (self::CONFLICTING_OPTIONS as $conflictingOptions) {
            if (isset($this->processed[$conflictingOptions[0]], $this->processed[$conflictingOptions[1]])) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Options %s and %s cannot be used together',
                        $conflictingOptions[0],
                        $conflictingOptions[1],
                    ),
                );
            }
        }

        $usedCommandOption = null;

        foreach (self::COMMAND_OPTIONS as $commandOption) {
            if (!isset($this->processed[$commandOption])) {
                continue;
            }

            if ($usedCommandOption !== null) {
                throw new Exception(
                    sprintf(
                        'Options %s and %s cannot be used together',
                        $usedCommandOption,
                        $commandOption,
                    ),
                );
            }

            $usedCommandOption = $commandOption;
        }
    }

    /**
     * @return positive-int
     */
    private function parseStopOnValue(?string $value): int
    {
        if (is_numeric($value)) {
            return max(1, (int) $value);
        }

        return 1;
    }

    /**
     * @throws Exception
     *
     * @return non-empty-string
     */
    private function requireNonEmptyValue(?string $value, string $option): string
    {
        if ($value === null || $value === '') {
            throw new Exception(
                sprintf('Option %s requires a non-empty value', $option),
            );
        }

        return $value;
    }

    /**
     * @throws Exception
     *
     * @return non-negative-int
     */
    private function requireNonNegativeIntValue(?string $value, string $option): int
    {
        if (!is_numeric($value)) {
            throw new Exception(
                sprintf('Option %s requires a non-negative integer value', $option),
            );
        }

        $intValue = (int) $value;

        if ($intValue < 0) {
            throw new Exception(
                sprintf('Option %s requires a non-negative integer value', $option),
            );
        }

        return $intValue;
    }

    /**
     * @throws Exception
     *
     * @return positive-int
     */
    private function requirePositiveIntValue(?string $value, string $option): int
    {
        if (!is_numeric($value)) {
            throw new Exception(
                sprintf('Option %s requires a positive integer value', $option),
            );
        }

        $intValue = (int) $value;

        if ($intValue < 1) {
            throw new Exception(
                sprintf('Option %s requires a positive integer value', $option),
            );
        }

        return $intValue;
    }
}
