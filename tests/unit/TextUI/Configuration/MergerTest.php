<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\XmlConfiguration;

use const DIRECTORY_SEPARATOR;
use const PATH_SEPARATOR;
use function dirname;
use function realpath;
use function uniqid;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\ExecutionOrder\Order;
use PHPUnit\TextUI\CliArguments\Builder;
use PHPUnit\TextUI\Configuration\Configuration as MergedConfiguration;
use PHPUnit\TextUI\Configuration\DetailsLimitNotConfiguredException;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\Configuration\TimeoutNotConfiguredException;

#[CoversClass(Merger::class)]
#[Medium]
#[Group('textui')]
#[Group('textui/configuration')]
final class MergerTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: list<string>, 2: list<Order>}>
     */
    public static function executionOrderProvider(): array
    {
        return [
            'defects from XML configuration file' => [
                'configuration_execution_order_defects.xml',
                [],
                [Order::Defects],
            ],
            'option that does not configure the order' => [
                'configuration_execution_order_defects.xml',
                ['--ignore-dependencies'],
                [Order::Defects],
            ],
            'order without defects from command line' => [
                'configuration_execution_order_defects.xml',
                ['--order-by=random'],
                [Order::Random],
            ],
            'order from --random-order' => [
                'configuration_execution_order_defects.xml',
                ['--random-order'],
                [Order::Random],
            ],
            'order from --reverse-order' => [
                'configuration_execution_order_defects.xml',
                ['--reverse-order'],
                [Order::Reverse],
            ],
            'defects without order from command line' => [
                'configuration_execution_order_reverse.xml',
                ['--order-by=defects'],
                [Order::Defects],
            ],
            'order and defects from command line' => [
                'configuration_execution_order_reverse.xml',
                ['--order-by=random,defects'],
                [Order::Random, Order::Defects],
            ],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: list<string>, 2: bool, 3: bool}>
     */
    public static function reseedRandomNumberGeneratorsProvider(): array
    {
        return [
            'default order, no random seed, nothing configured' => [
                'configuration_empty.xml',
                [],
                false,
                false,
            ],
            'default order, no random seed, enabled in XML configuration file' => [
                'configuration_reseed_random_number_generators.xml',
                [],
                true,
                true,
            ],
            'default order, no random seed, disabled in XML configuration file' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                [],
                false,
                false,
            ],
            'default order, no random seed, enabled on command line' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--reseed-random-number-generators'],
                true,
                true,
            ],
            'default order, no random seed, disabled on command line' => [
                'configuration_reseed_random_number_generators.xml',
                ['--do-not-reseed-random-number-generators'],
                false,
                false,
            ],
            'default order, random seed, nothing configured' => [
                'configuration_empty.xml',
                ['--random-seed=1234'],
                true,
                true,
            ],
            'default order, random seed, enabled in XML configuration file' => [
                'configuration_reseed_random_number_generators.xml',
                ['--random-seed=1234'],
                true,
                true,
            ],
            'default order, random seed, disabled in XML configuration file' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--random-seed=1234'],
                true,
                true,
            ],
            'default order, random seed, enabled on command line' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--random-seed=1234', '--reseed-random-number-generators'],
                true,
                true,
            ],
            'default order, random seed, disabled on command line' => [
                'configuration_reseed_random_number_generators.xml',
                ['--random-seed=1234', '--do-not-reseed-random-number-generators'],
                true,
                false,
            ],
            'random order, no random seed, nothing configured' => [
                'configuration_empty.xml',
                ['--order-by=random'],
                true,
                true,
            ],
            'random order, no random seed, enabled in XML configuration file' => [
                'configuration_reseed_random_number_generators.xml',
                ['--order-by=random'],
                true,
                true,
            ],
            'random order, no random seed, disabled in XML configuration file' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--order-by=random'],
                false,
                false,
            ],
            'random order, no random seed, enabled on command line' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--order-by=random', '--reseed-random-number-generators'],
                true,
                true,
            ],
            'random order, no random seed, disabled on command line' => [
                'configuration_reseed_random_number_generators.xml',
                ['--order-by=random', '--do-not-reseed-random-number-generators'],
                false,
                false,
            ],
            'random order, random seed, nothing configured' => [
                'configuration_empty.xml',
                ['--order-by=random', '--random-seed=1234'],
                true,
                true,
            ],
            'random order, random seed, enabled in XML configuration file' => [
                'configuration_reseed_random_number_generators.xml',
                ['--order-by=random', '--random-seed=1234'],
                true,
                true,
            ],
            'random order, random seed, disabled in XML configuration file' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--order-by=random', '--random-seed=1234'],
                true,
                true,
            ],
            'random order, random seed, enabled on command line' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--order-by=random', '--random-seed=1234', '--reseed-random-number-generators'],
                true,
                true,
            ],
            'random order, random seed, disabled on command line' => [
                'configuration_reseed_random_number_generators.xml',
                ['--order-by=random', '--random-seed=1234', '--do-not-reseed-random-number-generators'],
                true,
                false,
            ],
            'random order from XML configuration file' => [
                'configuration_execution_order_random.xml',
                [],
                true,
                true,
            ],
            'random order from XML configuration file, disabled on command line' => [
                'configuration_execution_order_random.xml',
                ['--do-not-reseed-random-number-generators'],
                false,
                false,
            ],
            'random order from XML configuration file is replaced on command line' => [
                'configuration_execution_order_random.xml',
                ['--order-by=default'],
                false,
                false,
            ],
            'random order combined with defects' => [
                'configuration_empty.xml',
                ['--order-by=random,defects'],
                true,
                true,
            ],
            'invalid random seed, disabled in XML configuration file' => [
                'configuration_do_not_reseed_random_number_generators.xml',
                ['--order-by=random', '--random-seed=0'],
                false,
                false,
            ],
        ];
    }

    public function testNoLoggingShouldOnlyAffectXmlConfiguration(): void
    {
        $junitLog = uniqid('junit_log_');
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_logging.xml');

        $this->assertTrue($fromFile->logging()->hasTeamCity());
        $this->assertTrue($fromFile->logging()->hasTestDoxHtml());
        $this->assertTrue($fromFile->logging()->hasTestDoxText());

        $this->assertTrue($fromFile->logging()->hasJunit());
        $this->assertNotSame($junitLog, $fromFile->logging()->junit()->target()->path());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--no-logging',
            '--log-junit',
            $junitLog,
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->hasLogfileTeamcity());
        $this->assertFalse($mergedConfig->hasLogfileTestdoxHtml());
        $this->assertFalse($mergedConfig->hasLogfileTestdoxText());

        $this->assertTrue($mergedConfig->hasLogfileJunit());
        $this->assertSame($junitLog, $mergedConfig->logfileJunit());
    }

    public function testBranchCoverageCanBeEnabledFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $this->assertFalse($fromFile->codeCoverage()->branchCoverage());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--branch-coverage',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->branchCoverage());
    }

    public function testClassViewAndFileViewForHtmlCodeCoverageReportAreEnabledByDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->coverageHtmlClassView());
        $this->assertTrue($mergedConfig->coverageHtmlFileView());
    }

    public function testClassViewForHtmlCodeCoverageReportCanBeDisabledFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage_html_classview.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->coverageHtmlClassView());
        $this->assertTrue($mergedConfig->coverageHtmlFileView());
    }

    public function testClassViewForHtmlCodeCoverageReportCanBeDisabledFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--without-class-view',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->coverageHtmlClassView());
        $this->assertTrue($mergedConfig->coverageHtmlFileView());
    }

    public function testFileViewForHtmlCodeCoverageReportCanBeDisabledFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage_html_fileview.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->coverageHtmlClassView());
        $this->assertFalse($mergedConfig->coverageHtmlFileView());
    }

    public function testFileViewForHtmlCodeCoverageReportCanBeDisabledFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--without-file-view',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->coverageHtmlClassView());
        $this->assertFalse($mergedConfig->coverageHtmlFileView());
    }

    public function testCoverageTargetingCanBeDisabledFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--disable-coverage-targeting',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->disableCoverageTargeting());
    }

    public function testCoverageTargetingIsNotDisabledByDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->disableCoverageTargeting());
    }

    public function testCoverageDriverIsCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage_driver.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->hasCoverageDriver());
        $this->assertSame('My\Custom\Driver', $mergedConfig->coverageDriver());
    }

    public function testNoCoverageShouldOnlyAffectXmlConfiguration(): void
    {
        $phpCoverage = uniqid('php_coverage_');
        $fromFile    = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage.xml');

        $this->assertTrue($fromFile->codeCoverage()->hasClover());
        $this->assertTrue($fromFile->codeCoverage()->hasCobertura());
        $this->assertTrue($fromFile->codeCoverage()->hasCrap4j());
        $this->assertTrue($fromFile->codeCoverage()->hasHtml());
        $this->assertTrue($fromFile->codeCoverage()->hasJsonl());
        $this->assertTrue($fromFile->codeCoverage()->hasOpenClover());
        $this->assertTrue($fromFile->codeCoverage()->hasText());
        $this->assertTrue($fromFile->codeCoverage()->hasXml());

        $this->assertTrue($fromFile->codeCoverage()->hasPhp());
        $this->assertNotSame($phpCoverage, $fromFile->codeCoverage()->php()->target()->path());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--no-coverage',
            '--coverage-php',
            $phpCoverage,
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->hasCoverageClover());
        $this->assertFalse($mergedConfig->hasCoverageCobertura());
        $this->assertFalse($mergedConfig->hasCoverageCrap4j());
        $this->assertFalse($mergedConfig->hasCoverageHtml());
        $this->assertFalse($mergedConfig->hasCoverageJsonl());
        $this->assertFalse($mergedConfig->hasCoverageOpenClover());
        $this->assertFalse($mergedConfig->hasCoverageText());
        $this->assertFalse($mergedConfig->hasCoverageXml());

        $this->assertTrue($mergedConfig->hasCoveragePhp());
        $this->assertSame($phpCoverage, $mergedConfig->coveragePhp());
    }

    public function testLoggingConfigurationIsCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_logging.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertTrue($mergedConfig->hasLogfileTeamcity());
        $this->assertStringEndsWith('teamcity.txt', $mergedConfig->logfileTeamcity());

        $this->assertTrue($mergedConfig->hasLogfileJson());
        $this->assertStringEndsWith('result.json', $mergedConfig->logfileJson());

        $this->assertTrue($mergedConfig->hasLogfileJunit());
        $this->assertStringEndsWith('junit.xml', $mergedConfig->logfileJunit());

        $this->assertTrue($mergedConfig->hasLogfileOtr());
        $this->assertStringEndsWith('otr.xml', $mergedConfig->logfileOtr());
        $this->assertTrue($mergedConfig->includeGitInformationInOtrLogfile());

        $this->assertTrue($mergedConfig->hasLogfileTestdoxHtml());
        $this->assertStringEndsWith('testdox.html', $mergedConfig->logfileTestdoxHtml());

        $this->assertTrue($mergedConfig->hasLogfileTestdoxText());
        $this->assertStringEndsWith('testdox.txt', $mergedConfig->logfileTestdoxText());
    }

    public function testCodeCoverageReportsCanBeConfiguredFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--path-coverage',
            '--disable-coverage-ignore',
            '--coverage-clover',
            'clover.xml',
            '--coverage-cobertura',
            'cobertura.xml',
            '--coverage-crap4j',
            'crap4j.xml',
            '--coverage-html',
            'html',
            '--coverage-jsonl',
            'jsonl',
            '--gaps-only',
            '--coverage-openclover',
            'openclover.xml',
            '--coverage-text=coverage.txt',
            '--show-uncovered-for-coverage-text',
            '--only-summary-for-coverage-text',
            '--coverage-xml',
            'xml',
            '--exclude-source-from-xml-coverage',
            '--strict-coverage',
            '--require-coverage-contribution',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->pathCoverage());
        $this->assertTrue($mergedConfig->disableCodeCoverageIgnore());
        $this->assertSame('clover.xml', $mergedConfig->coverageClover());
        $this->assertSame('cobertura.xml', $mergedConfig->coverageCobertura());
        $this->assertSame('crap4j.xml', $mergedConfig->coverageCrap4j());
        $this->assertSame('html', $mergedConfig->coverageHtml());
        $this->assertSame('jsonl', $mergedConfig->coverageJsonl());
        $this->assertTrue($mergedConfig->coverageJsonlGapsOnly());
        $this->assertSame('openclover.xml', $mergedConfig->coverageOpenClover());
        $this->assertSame('coverage.txt', $mergedConfig->coverageText());
        $this->assertTrue($mergedConfig->coverageTextShowUncoveredFiles());
        $this->assertTrue($mergedConfig->coverageTextShowOnlySummary());
        $this->assertSame('xml', $mergedConfig->coverageXml());
        $this->assertFalse($mergedConfig->coverageXmlIncludeSource());
        $this->assertTrue($mergedConfig->strictCoverage());
        $this->assertTrue($mergedConfig->requireCoverageContribution());
    }

    public function testMiscellaneousOptionsCanBeConfiguredFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--stderr',
            '--no-extensions',
            '--fail-on-phpunit-warning',
            '--display-phpunit-notices',
            '--colors=always',
            '--include-path',
            '.' . PATH_SEPARATOR,
            '--default-time-limit=-1',
        ]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->outputToStandardErrorStream());
        $this->assertTrue($mergedConfig->noExtensions());
        $this->assertTrue($mergedConfig->failOnPhpunitWarning());
        $this->assertTrue($mergedConfig->displayDetailsOnPhpunitNotices());
        $this->assertTrue($mergedConfig->colors());
        $this->assertCount(1, $mergedConfig->php()->includePaths());
        $this->assertSame(0, $mergedConfig->defaultTimeLimit());
    }

    public function testTimeoutIsNotConfiguredByDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->hasTimeout());

        $this->expectException(TimeoutNotConfiguredException::class);

        $mergedConfig->timeout();
    }

    public function testTimeoutCanBeConfiguredFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--timeout=60']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->hasTimeout());
        $this->assertSame(60, $mergedConfig->timeout());
    }

    public function testDetailsLimitIsNotConfiguredByDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->hasDetailsLimit());

        $this->expectException(DetailsLimitNotConfiguredException::class);

        $mergedConfig->detailsLimit();
    }

    public function testDetailsLimitCanBeConfiguredFromCli(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--details-limit=2000']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->hasDetailsLimit());
        $this->assertSame(2000, $mergedConfig->detailsLimit());
    }

    public function testRandomNumberGeneratorsAreNotSeededByDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->seedRandomNumberGenerators());
    }

    public function testRandomNumberGeneratorsAreSeededWhenTestsAreRunInRandomOrder(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by=random']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->seedRandomNumberGenerators());
    }

    public function testResultInJsonFormatIsTheOnlyOutputWhenRequested(): void
    {
        $merger = new Merger($this->createStub(Emitter::class));

        $this->assertTrue(
            $merger->merge(
                new Builder($this->createStub(Emitter::class))->fromParameters(['--json']),
                DefaultConfiguration::create(),
            )->outputIsJson(),
        );

        $this->assertFalse(
            $merger->merge(
                new Builder($this->createStub(Emitter::class))->fromParameters([]),
                DefaultConfiguration::create(),
            )->outputIsJson(),
        );
    }

    public function testRandomNumberGeneratorsAreSeededWithRandomSeedFromCliConfigurationWhenTestsAreNotRunInRandomOrder(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--random-seed=1234']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->seedRandomNumberGenerators());
        $this->assertSame(1234, $mergedConfig->randomSeed());
    }

    public function testRandomSeedFromCliConfigurationTakesPrecedenceOverRandomSeedFromGitCommit(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--random-seed-from-git-commit', '--random-seed=1234']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->seedRandomNumberGenerators());
        $this->assertSame(1234, $mergedConfig->randomSeed());
    }

    /**
     * @param non-empty-string $xmlConfigurationFile
     * @param list<string>     $cliOptions
     */
    #[DataProvider('reseedRandomNumberGeneratorsProvider')]
    public function testDeterminesWhetherRandomNumberGeneratorsAreSeededAndReseeded(string $xmlConfigurationFile, array $cliOptions, bool $seed, bool $reseed): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . $xmlConfigurationFile);
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters($cliOptions);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertSame($seed, $mergedConfig->seedRandomNumberGenerators());
        $this->assertSame($reseed, $mergedConfig->reseedRandomNumberGenerators());
    }

    public function testNumberOfExamplesAndMaximumNumberOfShrinkingAttemptsForPropertiesAreCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(500, $mergedConfig->propertyExamples());
        $this->assertSame(50, $mergedConfig->propertyMaximumShrinkingAttempts());
    }

    public function testHealthChecksForPropertiesAreCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(5, $mergedConfig->propertyExamplesCheckedUntilHealthIsAssumed());
        $this->assertSame(25, $mergedConfig->propertyMaximumRejectedExamplesUntilHealthIsAssumed());
        $this->assertSame(15, $mergedConfig->propertyMaximumTooLargeExamplesUntilHealthIsAssumed());
    }

    public function testHealthChecksForPropertiesHaveDefaults(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(10, $mergedConfig->propertyExamplesCheckedUntilHealthIsAssumed());
        $this->assertSame(50, $mergedConfig->propertyMaximumRejectedExamplesUntilHealthIsAssumed());
        $this->assertSame(20, $mergedConfig->propertyMaximumTooLargeExamplesUntilHealthIsAssumed());
    }

    public function testNumberOfExamplesForPropertiesFromCliTakesPrecedenceOverXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-examples', '7']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertSame(7, $mergedConfig->propertyExamples());
    }

    public function testNumberOfExamplesAndMaximumNumberOfShrinkingAttemptsForPropertiesHaveDefaults(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(100, $mergedConfig->propertyExamples());
        $this->assertSame(1000, $mergedConfig->propertyMaximumShrinkingAttempts());
    }

    public function testMultiplierForNumberOfExamplesOfPropertiesIsCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(10, $mergedConfig->propertyExamplesMultiplier());
    }

    public function testMultiplierForNumberOfExamplesOfPropertiesFromCliTakesPrecedenceOverXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-examples-multiplier', '3']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertSame(3, $mergedConfig->propertyExamplesMultiplier());
    }

    public function testMultiplierForNumberOfExamplesOfPropertiesHasDefault(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_empty.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame(1, $mergedConfig->propertyExamplesMultiplier());
    }

    public function testMaximumNumberOfShrinkingAttemptsFromCliTakesPrecedenceOverXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-maximum-shrinking-attempts', '0']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertSame(0, $mergedConfig->propertyMaximumShrinkingAttempts());
    }

    public function testIncludePathsAreCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_edge_case_values.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertCount(2, $mergedConfig->php()->includePaths());
    }

    public function testFilesThatAreWatchedForTestImpactAnalysisAreCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_test_impact_analysis.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertSame($fromFile->testImpactAnalysis(), $mergedConfig->testImpactAnalysis());
    }

    public function testColorsCanBeEnabledFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration.colors.true.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertTrue($mergedConfig->colors());
    }

    public function testThresholdsForHtmlCodeCoverageReportAreResetWhenTheyAreInconsistent(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage_html_custom.xml');

        $this->assertSame(90, $fromFile->codeCoverage()->html()->lowUpperBound());
        $this->assertSame(50, $fromFile->codeCoverage()->html()->highLowerBound());

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertLessThanOrEqual(
            $mergedConfig->coverageHtmlHighLowerBound(),
            $mergedConfig->coverageHtmlLowUpperBound(),
        );
    }

    public function testCustomCssFileForHtmlCodeCoverageReportIsCarriedOverFromXmlConfiguration(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_codecoverage_html_custom.xml');

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(new Builder($this->createStub(Emitter::class))->fromParameters([]), $fromFile);

        $this->assertTrue($mergedConfig->hasCoverageHtmlCustomCssFile());
        $this->assertStringEndsWith('custom.css', $mergedConfig->coverageHtmlCustomCssFile());
    }

    public function testWarningIsTriggeredWhenIssueTriggerIdentificationIsDisabledButNeeded(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_source_without_issue_trigger_identification.xml');

        $this->assertTrue($fromFile->source()->ignoreSelfDeprecations());
        $this->assertFalse($fromFile->source()->identifyIssueTrigger());

        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->atLeastOnce())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->seal();

        $mergedConfig = new Merger($emitter)->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters([]),
            $fromFile,
        );

        $this->assertTrue($mergedConfig->source()->ignoreSelfDeprecations());
    }

    public function testTestRunHistoryFileIsLocatedNextToTheScriptThatIsRunning(): void
    {
        $mergedConfig = $this->mergeWithPhpSelf(
            'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
        );

        $this->assertSame(
            dirname(realpath(__DIR__ . '/../../../../vendor/autoload.php')) . DIRECTORY_SEPARATOR . '.phpunit.result.cache',
            $mergedConfig->testRunHistoryFile(),
        );
    }

    public function testTestRunHistoryFileIsLocatedInTheCurrentWorkingDirectoryWhenTheScriptThatIsRunningIsUnknown(): void
    {
        $mergedConfig = $this->mergeWithPhpSelf(null);

        $this->assertSame('.phpunit.result.cache', $mergedConfig->testRunHistoryFile());
    }

    public function testCacheDirectoryConfiguredOnCommandLineIsKeptWhenItCannotBeCreated(): void
    {
        // a directory cannot be created below a file
        $cacheDirectory = __FILE__ . DIRECTORY_SEPARATOR . 'cache';

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--cache-directory', $cacheDirectory]),
            DefaultConfiguration::create(),
        );

        $this->assertTrue($mergedConfig->hasCacheDirectory());
        $this->assertSame($cacheDirectory, $mergedConfig->cacheDirectory());
        $this->assertTrue($mergedConfig->hasCoverageCacheDirectory());
        $this->assertSame($cacheDirectory . DIRECTORY_SEPARATOR . 'code-coverage', $mergedConfig->coverageCacheDirectory());
        $this->assertSame($cacheDirectory . DIRECTORY_SEPARATOR . 'test-run-history', $mergedConfig->testRunHistoryFile());
    }

    public function testEmptyValueOnCommandLineDoesNotConfigureCacheDirectory(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--cache-directory', '']),
            DefaultConfiguration::create(),
        );

        $this->assertFalse($mergedConfig->hasCacheDirectory());
        $this->assertFalse($mergedConfig->hasCoverageCacheDirectory());
    }

    public function testCacheDirectoryConfiguredInXmlConfigurationFileIsKeptWhenItCannotBeCreated(): void
    {
        $configurationFile = TEST_FILES_PATH . 'configuration_cache_directory_that_cannot_be_created.xml';

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters([]),
            new Loader($this->createStub(Emitter::class))->load($configurationFile),
        );

        $this->assertTrue($mergedConfig->hasCacheDirectory());
        $this->assertSame(dirname($configurationFile) . DIRECTORY_SEPARATOR . 'configuration_cache_directory_that_cannot_be_created.xml/cache', $mergedConfig->cacheDirectory());
    }

    public function testCacheDirectoryConfiguredOnCommandLineThatCannotBeCreatedIsNotReplacedByCacheDirectoryConfiguredInXmlConfigurationFile(): void
    {
        // a directory cannot be created below a file
        $cacheDirectory = __FILE__ . DIRECTORY_SEPARATOR . 'cache';

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--cache-directory', $cacheDirectory]),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_cache_directory_that_cannot_be_created.xml'),
        );

        $this->assertSame($cacheDirectory, $mergedConfig->cacheDirectory());
    }

    #[Group('regression')]
    #[Group('regression/6340')]
    public function testIssue6340(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-issue-6340.xml');

        $this->assertTrue($fromFile->phpunit()->failOnPhpunitDeprecation());
        $this->assertTrue($fromFile->phpunit()->failOnPhpunitNotice());
        $this->assertTrue($fromFile->phpunit()->failOnDeprecation());
        $this->assertTrue($fromFile->phpunit()->failOnNotice());
        $this->assertTrue($fromFile->phpunit()->failOnWarning());
        $this->assertTrue($fromFile->phpunit()->failOnIncomplete());
        $this->assertTrue($fromFile->phpunit()->failOnSkipped());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--do-not-fail-on-phpunit-deprecation',
            '--do-not-fail-on-phpunit-notice',
            '--do-not-fail-on-deprecation',
            '--do-not-fail-on-notice',
            '--do-not-fail-on-warning',
            '--do-not-fail-on-incomplete',
            '--do-not-fail-on-skipped',
        ]);

        $this->assertTrue($fromCli->doNotFailOnPhpunitDeprecation());
        $this->assertTrue($fromCli->doNotFailOnPhpunitNotice());
        $this->assertTrue($fromCli->doNotFailOnDeprecation());
        $this->assertTrue($fromCli->doNotFailOnNotice());
        $this->assertTrue($fromCli->doNotFailOnWarning());
        $this->assertTrue($fromCli->doNotFailOnIncomplete());
        $this->assertTrue($fromCli->doNotFailOnSkipped());

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->doNotFailOnPhpunitDeprecation());
        $this->assertTrue($mergedConfig->doNotFailOnPhpunitNotice());
        $this->assertTrue($mergedConfig->doNotFailOnDeprecation());
        $this->assertTrue($mergedConfig->doNotFailOnNotice());
        $this->assertTrue($mergedConfig->doNotFailOnWarning());
        $this->assertTrue($mergedConfig->doNotFailOnIncomplete());
        $this->assertTrue($mergedConfig->doNotFailOnSkipped());

        $this->assertFalse($mergedConfig->displayDetailsOnPhpunitDeprecations());
        $this->assertFalse($mergedConfig->displayDetailsOnPhpunitNotices());
        $this->assertFalse($mergedConfig->displayDetailsOnTestsThatTriggerDeprecations());
        $this->assertFalse($mergedConfig->displayDetailsOnTestsThatTriggerNotices());
        $this->assertFalse($mergedConfig->displayDetailsOnTestsThatTriggerWarnings());
        $this->assertFalse($mergedConfig->displayDetailsOnIncompleteTests());
        $this->assertFalse($mergedConfig->displayDetailsOnSkippedTests());
    }

    #[Group('issue-6484')]
    public function testFailOnDeprecationTriggerOptionsCanBeConfiguredUsingXmlConfigurationFile(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-issue-6484.xml');

        $this->assertTrue($fromFile->phpunit()->failOnSelfDeprecation());
        $this->assertTrue($fromFile->phpunit()->failOnDirectDeprecation());
        $this->assertTrue($fromFile->phpunit()->failOnIndirectDeprecation());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->failOnSelfDeprecation());
        $this->assertTrue($mergedConfig->failOnDirectDeprecation());
        $this->assertTrue($mergedConfig->failOnIndirectDeprecation());

        $this->assertFalse($mergedConfig->doNotFailOnSelfDeprecation());
        $this->assertFalse($mergedConfig->doNotFailOnDirectDeprecation());
        $this->assertFalse($mergedConfig->doNotFailOnIndirectDeprecation());

        $this->assertTrue($mergedConfig->displayDetailsOnTestsThatTriggerDeprecations());
    }

    #[Group('issue-6484')]
    public function testFailOnDeprecationTriggerOptionsCanBeConfiguredUsingCommandLineOptions(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-issue-6484.xml');

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--do-not-fail-on-self-deprecation',
            '--do-not-fail-on-direct-deprecation',
            '--do-not-fail-on-indirect-deprecation',
        ]);

        $this->assertTrue($fromCli->doNotFailOnSelfDeprecation());
        $this->assertTrue($fromCli->doNotFailOnDirectDeprecation());
        $this->assertTrue($fromCli->doNotFailOnIndirectDeprecation());

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertTrue($mergedConfig->doNotFailOnSelfDeprecation());
        $this->assertTrue($mergedConfig->doNotFailOnDirectDeprecation());
        $this->assertTrue($mergedConfig->doNotFailOnIndirectDeprecation());

        $this->assertFalse($mergedConfig->displayDetailsOnTestsThatTriggerDeprecations());

        $fromCli = new Builder($this->createStub(Emitter::class))->fromParameters([
            '--fail-on-self-deprecation',
            '--fail-on-direct-deprecation',
            '--fail-on-indirect-deprecation',
        ]);

        $this->assertTrue($fromCli->failOnSelfDeprecation());
        $this->assertTrue($fromCli->failOnDirectDeprecation());
        $this->assertTrue($fromCli->failOnIndirectDeprecation());

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-issue-6340.xml'));

        $this->assertTrue($mergedConfig->failOnSelfDeprecation());
        $this->assertTrue($mergedConfig->failOnDirectDeprecation());
        $this->assertTrue($mergedConfig->failOnIndirectDeprecation());

        $this->assertTrue($mergedConfig->displayDetailsOnTestsThatTriggerDeprecations());
    }

    /**
     * @param non-empty-string $configurationFile
     * @param list<string>     $parameters
     * @param list<Order>      $executionOrder
     */
    #[DataProvider('executionOrderProvider')]
    public function testOrderConfiguredOnCommandLineReplacesOrderConfiguredInXmlConfigurationFileAsAWhole(string $configurationFile, array $parameters, array $executionOrder): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . $configurationFile);
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters($parameters);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertSame($executionOrder, $mergedConfig->executionOrder());
    }

    public function testResolutionOfDependenciesConfiguredInXmlConfigurationFileIsKeptWhenOrderIsConfiguredOnCommandLine(): void
    {
        $fromFile = new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration_execution_order_defects.xml');
        $fromCli  = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by=random']);

        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge($fromCli, $fromFile);

        $this->assertFalse($mergedConfig->resolveDependencies());
    }

    /**
     * Working out what each test depends on from the code coverage targets it
     * declares is a way of recording test impact data, and not something that
     * is done in addition to recording it.
     */
    public function testDerivingTestImpactDataFromCoverageTargetsCanBeRequestedOnTheCommandLine(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--derive-test-impact-data-from-coverage-targets']),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-require-coverage-metadata.xml'),
        );

        $this->assertTrue($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertTrue($mergedConfig->recordTestImpactData());
    }

    /**
     * What each test depends on can only be worked out from the code coverage
     * targets it declares when every test has to declare them.
     */
    public function testDerivingTestImpactDataFromCoverageTargetsIsDeclinedWhenCoverageMetadataIsNotRequired(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--derive-test-impact-data-from-coverage-targets']),
            DefaultConfiguration::create(),
        );

        $this->assertFalse($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertFalse($mergedConfig->recordTestImpactData());
    }

    public function testDerivingTestImpactDataFromCoverageTargetsIsDeclinedWhenCoverageMetadataIsNotRequiredOnTestsOfACertainSize(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters([]),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-derive-test-impact-data-from-coverage-targets-without-required-coverage-metadata-on-large-tests.xml'),
        );

        $this->assertFalse($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertFalse($mergedConfig->recordTestImpactData());
    }

    public function testDerivingTestImpactDataFromCoverageTargetsCanBeDeclinedOnTheCommandLine(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters([
                '--record-test-impact-data',
                '--do-not-derive-test-impact-data-from-coverage-targets',
            ]),
            DefaultConfiguration::create(),
        );

        $this->assertFalse($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertTrue($mergedConfig->recordTestImpactData());
    }

    public function testRecordingTestImpactDataCanBeDeclinedOnTheCommandLineWhenTheConfigurationFileAsksForItToBeDerived(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-record-test-impact-data']),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-derive-test-impact-data-from-coverage-targets.xml'),
        );

        $this->assertFalse($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertFalse($mergedConfig->recordTestImpactData());
    }

    public function testDerivingTestImpactDataFromCoverageTargetsIsRequestedByTheConfigurationFile(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters([]),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-derive-test-impact-data-from-coverage-targets.xml'),
        );

        $this->assertTrue($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertTrue($mergedConfig->recordTestImpactData());
    }

    /**
     * Recording which source files each test executed is collecting code
     * coverage, whatever is done with what is collected.
     */
    public function testRecordingTestImpactDataIsDeclinedByNotCollectingCodeCoverage(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--no-coverage']),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-record-test-impact-data.xml'),
        );

        $this->assertFalse($mergedConfig->recordTestImpactData());
    }

    public function testDerivingTestImpactDataFromCoverageTargetsIsNotDeclinedByNotCollectingCodeCoverage(): void
    {
        $mergedConfig = new Merger($this->createStub(Emitter::class))->merge(
            new Builder($this->createStub(Emitter::class))->fromParameters(['--no-coverage']),
            new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . 'configuration-derive-test-impact-data-from-coverage-targets.xml'),
        );

        $this->assertTrue($mergedConfig->deriveTestImpactDataFromCoverageTargets());
        $this->assertTrue($mergedConfig->recordTestImpactData());
    }

    private function mergeWithPhpSelf(?string $phpSelf): MergedConfiguration
    {
        $backup = null;

        if (isset($_SERVER['PHP_SELF'])) {
            $backup = $_SERVER['PHP_SELF'];
        }

        if ($phpSelf === null) {
            unset($_SERVER['PHP_SELF']);
        } else {
            $_SERVER['PHP_SELF'] = $phpSelf;
        }

        try {
            return new Merger($this->createStub(Emitter::class))->merge(
                new Builder($this->createStub(Emitter::class))->fromParameters([]),
                DefaultConfiguration::create(),
            );
        } finally {
            if ($backup === null) {
                unset($_SERVER['PHP_SELF']);
            } else {
                $_SERVER['PHP_SELF'] = $backup;
            }
        }
    }
}
