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

use function sprintf;
use Fidry\CpuCoreCounter\CpuCoreCounter;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\ExecutionOrder\Order;

#[CoversClass(Builder::class)]
#[CoversClass(Configuration::class)]
#[Small]
#[TestDox('CLI Options Parser')]
#[Group('textui')]
#[Group('textui/configuration')]
#[Group('textui/configuration/cli')]
final class BuilderTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function optionsThatConflictWithJsonOutput(): array
    {
        return [
            '--no-output'       => ['--no-output'],
            '--no-progress'     => ['--no-progress'],
            '--no-results'      => ['--no-results'],
            '--stderr'          => ['--stderr'],
            '--compact'         => ['--compact'],
            '--teamcity'        => ['--teamcity'],
            '--testdox'         => ['--testdox'],
            '--testdox-summary' => ['--testdox-summary'],
            '--debug'           => ['--debug'],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{string}>
     */
    public static function valuesThatAreNotPositiveIntegers(): array
    {
        return [
            'zero'             => ['0'],
            'negative integer' => ['-1'],
            'not an integer'   => ['1.5'],
            'not a number'     => ['many'],
        ];
    }

    #[TestDox('argument')]
    public function testArguments(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['command', 'argument']);

        $this->assertSame(['argument'], $configuration->arguments());
    }

    #[TestDox('--test-files-file tests.txt')]
    public function testTestFilesFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--test-files-file', 'tests.txt']);

        $this->assertTrue($configuration->hasTestFilesFile());
        $this->assertSame('tests.txt', $configuration->testFilesFile());
    }

    public function testTestFilesFileMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestFilesFile());

        $this->expectException(Exception::class);

        $configuration->testFilesFile();
    }

    #[TestDox('--test-id-filter-file test-ids.txt')]
    public function testTestIdFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--test-id-filter-file', 'test-ids.txt']);

        $this->assertTrue($configuration->hasTestIdFile());
        $this->assertSame('test-ids.txt', $configuration->testIdFile());
    }

    public function testTestIdFileMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestIdFile());

        $this->expectException(Exception::class);

        $configuration->testIdFile();
    }

    #[TestDox('--run-test-id Foo::testBar')]
    public function testTestIdFilter(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--run-test-id', 'Foo::testBar']);

        $this->assertTrue($configuration->hasTestIdFilter());
        $this->assertSame('Foo::testBar', $configuration->testIdFilter());
    }

    public function testTestIdFilterMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestIdFilter());

        $this->expectException(Exception::class);

        $configuration->testIdFilter();
    }

    #[TestDox('--all')]
    public function testAll(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--all']);

        $this->assertTrue($configuration->hasAll());
        $this->assertTrue($configuration->all());
    }

    public function testAllMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasAll());

        $this->expectException(Exception::class);

        $configuration->all();
    }

    #[TestDox('--colors')]
    public function testColorsImplicitAuto(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--colors']);

        $this->assertTrue($configuration->hasColors());
        $this->assertSame('auto', $configuration->colors());
    }

    #[TestDox('--colors=auto')]
    public function testColorsExplicitAuto(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--colors=auto']);

        $this->assertTrue($configuration->hasColors());
        $this->assertSame('auto', $configuration->colors());
    }

    #[TestDox('--colors=always')]
    public function testColorsAlways(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--colors=always']);

        $this->assertTrue($configuration->hasColors());
        $this->assertSame('always', $configuration->colors());
    }

    #[TestDox('--colors=never')]
    public function testColorsNever(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--colors=never']);

        $this->assertTrue($configuration->hasColors());
        $this->assertSame('never', $configuration->colors());
    }

    public function testColorsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasColors());

        $this->expectException(Exception::class);

        $configuration->colors();
    }

    #[TestDox('--bootstrap script.php')]
    public function testBootstrap(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--bootstrap', 'script.php']);

        $this->assertTrue($configuration->hasBootstrap());
        $this->assertSame('script.php', $configuration->bootstrap());
    }

    public function testBootstrapMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasBootstrap());

        $this->expectException(Exception::class);

        $configuration->bootstrap();
    }

    #[TestDox('--cache-directory directory')]
    public function testCacheDirectory(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--cache-directory', 'directory']);

        $this->assertTrue($configuration->hasCacheDirectory());
        $this->assertSame('directory', $configuration->cacheDirectory());
    }

    public function testCacheDirectoryMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCacheDirectory());

        $this->expectException(Exception::class);

        $configuration->cacheDirectory();
    }

    #[TestDox('--record-test-run-history')]
    public function testRecordTestRunHistory(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--record-test-run-history']);

        $this->assertTrue($configuration->hasRecordTestRunHistory());
        $this->assertTrue($configuration->recordTestRunHistory());
    }

    #[TestDox('--do-not-record-test-run-history')]
    public function testDoNotRecordTestRunHistory(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-record-test-run-history']);

        $this->assertTrue($configuration->hasRecordTestRunHistory());
        $this->assertFalse($configuration->recordTestRunHistory());
    }

    public function testRecordTestRunHistoryMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRecordTestRunHistory());

        $this->expectException(Exception::class);

        $configuration->recordTestRunHistory();
    }

    #[TestDox('--cache-test-index')]
    public function testCacheTestIndex(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--cache-test-index']);

        $this->assertTrue($configuration->hasCacheTestIndex());
        $this->assertTrue($configuration->cacheTestIndex());
    }

    #[TestDox('--do-not-cache-test-index')]
    public function testDoNotCacheTestIndex(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-cache-test-index']);

        $this->assertTrue($configuration->hasCacheTestIndex());
        $this->assertFalse($configuration->cacheTestIndex());
    }

    #[TestDox('--record-test-impact-data')]
    public function testRecordTestImpactData(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--record-test-impact-data']);

        $this->assertTrue($configuration->hasRecordTestImpactData());
        $this->assertTrue($configuration->recordTestImpactData());
    }

    #[TestDox('--do-not-record-test-impact-data')]
    public function testDoNotRecordTestImpactData(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-record-test-impact-data']);

        $this->assertTrue($configuration->hasRecordTestImpactData());
        $this->assertFalse($configuration->recordTestImpactData());
    }

    public function testRecordTestImpactDataMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRecordTestImpactData());

        $this->expectException(Exception::class);

        $configuration->recordTestImpactData();
    }

    #[TestDox('--derive-test-impact-data-from-coverage-targets')]
    public function testDeriveTestImpactDataFromCoverageTargets(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--derive-test-impact-data-from-coverage-targets']);

        $this->assertTrue($configuration->hasDeriveTestImpactDataFromCoverageTargets());
        $this->assertTrue($configuration->deriveTestImpactDataFromCoverageTargets());
    }

    #[TestDox('--do-not-derive-test-impact-data-from-coverage-targets')]
    public function testDoNotDeriveTestImpactDataFromCoverageTargets(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-derive-test-impact-data-from-coverage-targets']);

        $this->assertTrue($configuration->hasDeriveTestImpactDataFromCoverageTargets());
        $this->assertFalse($configuration->deriveTestImpactDataFromCoverageTargets());
    }

    public function testDeriveTestImpactDataFromCoverageTargetsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDeriveTestImpactDataFromCoverageTargets());

        $this->expectException(Exception::class);

        $configuration->deriveTestImpactDataFromCoverageTargets();
    }

    #[TestDox('--list-tests-that-depend-on <file>')]
    public function testListTestsThatDependOn(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-tests-that-depend-on', 'src/Foo.php']);

        $this->assertTrue($configuration->hasListTestsThatDependOn());
        $this->assertSame('src/Foo.php', $configuration->listTestsThatDependOn());
    }

    #[TestDox('--list-tests-that-depend-on requires a non-empty value')]
    public function testListTestsThatDependOnRejectsEmptyValue(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --list-tests-that-depend-on requires a non-empty value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--list-tests-that-depend-on', '']);
    }

    #[TestDox('--only-impacted')]
    public function testOnlyImpacted(): void
    {
        $this->assertTrue(new Builder($this->createStub(Emitter::class))->fromParameters(['--only-impacted'])->onlyImpacted());
    }

    #[TestDox('--explain-impacted')]
    public function testExplainImpacted(): void
    {
        $this->assertTrue(new Builder($this->createStub(Emitter::class))->fromParameters(['--explain-impacted'])->explainImpacted());
    }

    #[TestDox('--impacted-by <path>')]
    public function testImpactedBy(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--impacted-by', 'src/Foo.php', '--impacted-by', 'src/Bar.php']);

        $this->assertTrue($configuration->hasImpactedBy());
        $this->assertSame(['src/Foo.php', 'src/Bar.php'], $configuration->impactedBy());
    }

    public function testImpactedByMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasImpactedBy());

        $this->expectException(Exception::class);

        $configuration->impactedBy();
    }

    #[TestDox('--impacted-by-file <file>')]
    public function testImpactedByFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--impacted-by-file', 'changed.txt']);

        $this->assertTrue($configuration->hasImpactedByFile());
        $this->assertSame('changed.txt', $configuration->impactedByFile());
    }

    public function testImpactedByFileMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasImpactedByFile());

        $this->expectException(Exception::class);

        $configuration->impactedByFile();
    }

    public function testOnlyImpactedIsNotTheDefault(): void
    {
        $this->assertFalse(new Builder($this->createStub(Emitter::class))->fromParameters([])->onlyImpacted());
    }

    public function testListTestsThatDependOnMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasListTestsThatDependOn());

        $this->expectException(Exception::class);

        $configuration->listTestsThatDependOn();
    }

    public function testCacheTestIndexMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCacheTestIndex());

        $this->expectException(Exception::class);

        $configuration->cacheTestIndex();
    }

    #[TestDox('--columns <n>')]
    public function testColumnsNumber(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--columns', '100']);

        $this->assertTrue($configuration->hasColumns());
        $this->assertSame(100, $configuration->columns());
    }

    #[TestDox('--columns max')]
    public function testColumnsMax(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--columns', 'max']);

        $this->assertTrue($configuration->hasColumns());
        $this->assertSame('max', $configuration->columns());
    }

    public function testColumnsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasColumns());

        $this->expectException(Exception::class);

        $configuration->columns();
    }

    #[TestDox('-c file')]
    public function testConfigurationShort(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['-c', 'file']);

        $this->assertTrue($configuration->hasConfigurationFile());
        $this->assertSame('file', $configuration->configurationFile());
    }

    #[TestDox('--configuration file')]
    public function testConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--configuration', 'file']);

        $this->assertTrue($configuration->hasConfigurationFile());
        $this->assertSame('file', $configuration->configurationFile());
    }

    public function testConfigurationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasConfigurationFile());

        $this->expectException(Exception::class);

        $configuration->configurationFile();
    }

    #[TestDox('--warm-coverage-cache')]
    public function testWarmCoverageCache(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--warm-coverage-cache']);

        $this->assertTrue($configuration->warmCoverageCache());
    }

    public function testWarmCoverageCacheMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->warmCoverageCache());
    }

    #[TestDox('--coverage-clover file')]
    public function testCoverageClover(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-clover', 'file']);

        $this->assertTrue($configuration->hasCoverageClover());
        $this->assertSame('file', $configuration->coverageClover());
    }

    public function testCoverageCloverMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageClover());

        $this->expectException(Exception::class);

        $configuration->coverageClover();
    }

    #[TestDox('--coverage-cobertura file')]
    public function testCoverageCobertura(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-cobertura', 'file']);

        $this->assertTrue($configuration->hasCoverageCobertura());
        $this->assertSame('file', $configuration->coverageCobertura());
    }

    public function testCoverageCoberturaMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageCobertura());

        $this->expectException(Exception::class);

        $configuration->coverageCobertura();
    }

    #[TestDox('--coverage-jsonl directory')]
    public function testCoverageJsonl(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-jsonl', 'directory']);

        $this->assertTrue($configuration->hasCoverageJsonl());
        $this->assertSame('directory', $configuration->coverageJsonl());
    }

    public function testCoverageJsonlMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageJsonl());

        $this->expectException(Exception::class);

        $configuration->coverageJsonl();
    }

    #[TestDox('--gaps-only')]
    public function testGapsOnly(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--gaps-only']);

        $this->assertTrue($configuration->hasGapsOnly());
        $this->assertTrue($configuration->gapsOnly());
    }

    public function testGapsOnlyMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasGapsOnly());

        $this->expectException(Exception::class);

        $configuration->gapsOnly();
    }

    #[TestDox('--coverage-crap4j file')]
    public function testCoverageCrap4j(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-crap4j', 'file']);

        $this->assertTrue($configuration->hasCoverageCrap4J());
        $this->assertSame('file', $configuration->coverageCrap4J());
    }

    public function testCoverageCrap4jMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageCrap4J());

        $this->expectException(Exception::class);

        $configuration->coverageCrap4J();
    }

    #[TestDox('--coverage-html directory')]
    public function testCoverageHtml(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-html', 'directory']);

        $this->assertTrue($configuration->hasCoverageHtml());
        $this->assertSame('directory', $configuration->coverageHtml());
    }

    public function testCoverageHtmlMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageHtml());

        $this->expectException(Exception::class);

        $configuration->coverageHtml();
    }

    #[TestDox('--without-class-view')]
    public function testWithoutClassView(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--without-class-view']);

        $this->assertTrue($configuration->hasWithoutClassView());
        $this->assertTrue($configuration->withoutClassView());
    }

    public function testWithoutClassViewMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasWithoutClassView());

        $this->expectException(Exception::class);

        $configuration->withoutClassView();
    }

    #[TestDox('--without-file-view')]
    public function testWithoutFileView(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--without-file-view']);

        $this->assertTrue($configuration->hasWithoutFileView());
        $this->assertTrue($configuration->withoutFileView());
    }

    public function testWithoutFileViewMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasWithoutFileView());

        $this->expectException(Exception::class);

        $configuration->withoutFileView();
    }

    #[TestDox('--coverage-openclover file')]
    public function testCoverageOpenClover(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-openclover', 'file']);

        $this->assertTrue($configuration->hasCoverageOpenClover());
        $this->assertSame('file', $configuration->coverageOpenClover());
    }

    public function testCoverageOpenCloverMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageOpenClover());

        $this->expectException(Exception::class);

        $configuration->coverageOpenClover();
    }

    #[TestDox('--coverage-php file')]
    public function testCoveragePhp(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-php', 'file']);

        $this->assertTrue($configuration->hasCoveragePhp());
        $this->assertSame('file', $configuration->coveragePhp());
    }

    public function testCoveragePhpMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoveragePhp());

        $this->expectException(Exception::class);

        $configuration->coveragePhp();
    }

    #[TestDox('--coverage-text')]
    public function testCoverageText(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-text']);

        $this->assertTrue($configuration->hasCoverageText());
        $this->assertSame('php://stdout', $configuration->coverageText());
    }

    #[TestDox('--coverage-text=file')]
    public function testCoverageTextFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-text=file']);

        $this->assertTrue($configuration->hasCoverageText());
        $this->assertSame('file', $configuration->coverageText());
    }

    public function testCoverageTextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageText());

        $this->expectException(Exception::class);

        $configuration->coverageText();
    }

    #[TestDox('--only-summary-for-coverage-text')]
    public function testOnlySummaryForCoverageText(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--only-summary-for-coverage-text']);

        $this->assertTrue($configuration->hasCoverageTextShowOnlySummary());
        $this->assertTrue($configuration->coverageTextShowOnlySummary());
    }

    public function testOnlySummaryForCoverageTextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageTextShowOnlySummary());

        $this->expectException(Exception::class);

        $configuration->coverageTextShowOnlySummary();
    }

    #[TestDox('--show-uncovered-for-coverage-text')]
    public function testShowUncoveredForCoverageText(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--show-uncovered-for-coverage-text']);

        $this->assertTrue($configuration->hasCoverageTextShowUncoveredFiles());
        $this->assertTrue($configuration->coverageTextShowUncoveredFiles());
    }

    public function testShowUncoveredForCoverageTextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageTextShowUncoveredFiles());

        $this->expectException(Exception::class);

        $configuration->coverageTextShowUncoveredFiles();
    }

    #[TestDox('--coverage-xml directory')]
    public function testCoverageXml(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-xml', 'directory']);

        $this->assertTrue($configuration->hasCoverageXml());
        $this->assertSame('directory', $configuration->coverageXml());
    }

    public function testCoverageXmlMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageXml());

        $this->expectException(Exception::class);

        $configuration->coverageXml();
    }

    #[TestDox('--exclude-source-from-xml-coverage=')]
    public function testExcludeSourceFromXmlCoverage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--exclude-source-from-xml-coverage']);

        $this->assertTrue($configuration->hasExcludeSourceFromXmlCoverage());
        $this->assertTrue($configuration->excludeSourceFromXmlCoverage());
    }

    public function testExcludeSourceFromXmlCoverageMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasExcludeSourceFromXmlCoverage());

        $this->expectException(Exception::class);

        $configuration->excludeSourceFromXmlCoverage();
    }

    #[TestDox('--path-coverage')]
    public function testPathCoverage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--path-coverage']);

        $this->assertTrue($configuration->hasPathCoverage());
        $this->assertTrue($configuration->pathCoverage());
    }

    public function testPathCoverageMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasPathCoverage());

        $this->expectException(Exception::class);

        $configuration->pathCoverage();
    }

    #[TestDox('--branch-coverage')]
    public function testBranchCoverage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--branch-coverage']);

        $this->assertTrue($configuration->hasBranchCoverage());
        $this->assertTrue($configuration->branchCoverage());
    }

    public function testBranchCoverageMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasBranchCoverage());

        $this->expectException(Exception::class);

        $configuration->branchCoverage();
    }

    #[TestDox('-d foo=bar')]
    public function testIniSetting(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['-d', 'foo=bar']);

        $this->assertTrue($configuration->hasIniSettings());
        $this->assertSame(['foo' => 'bar'], $configuration->iniSettings());
    }

    #[TestDox('-d foo')]
    public function testIniSetting2(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['-d', 'foo']);

        $this->assertTrue($configuration->hasIniSettings());
        $this->assertSame(['foo' => '1'], $configuration->iniSettings());
    }

    public function testIniSettingMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasIniSettings());

        $this->expectException(Exception::class);

        $configuration->iniSettings();
    }

    #[TestDox('-h')]
    public function testHelpShort(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['-h']);

        $this->assertTrue($configuration->help());
    }

    #[TestDox('--help')]
    public function testHelp(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--help']);

        $this->assertTrue($configuration->help());
    }

    public function testHelpMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->help());
    }

    #[TestDox('--filter string')]
    public function testFilter(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--filter', 'string']);

        $this->assertTrue($configuration->hasFilter());
        $this->assertSame('string', $configuration->filter());
    }

    public function testFilterMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFilter());

        $this->expectException(Exception::class);

        $configuration->filter();
    }

    #[TestDox('--exclude-filter string')]
    public function testExcludeFilter(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--exclude-filter', 'string']);

        $this->assertTrue($configuration->hasExcludeFilter());
        $this->assertSame('string', $configuration->excludeFilter());
    }

    public function testExcludeFilterMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasExcludeFilter());

        $this->expectException(Exception::class);

        $configuration->excludeFilter();
    }

    #[TestDox('--testsuite string')]
    public function testTestSuite(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--testsuite', 'string']);

        $this->assertTrue($configuration->hasTestSuite());
        $this->assertSame('string', $configuration->testSuite());
    }

    public function testTestSuiteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestSuite());

        $this->expectException(Exception::class);

        $configuration->testSuite();
    }

    #[TestDox('--exclude-testsuite string')]
    public function testExcludeTestSuite(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--exclude-testsuite', 'string']);

        $this->assertTrue($configuration->hasExcludedTestSuite());
        $this->assertSame('string', $configuration->excludedTestSuite());
    }

    public function testExcludeTestSuiteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasExcludedTestSuite());

        $this->expectException(Exception::class);

        $configuration->excludedTestSuite();
    }

    #[TestDox('--generate-baseline file')]
    public function testGenerateBaseline(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--generate-baseline', 'file']);

        $this->assertTrue($configuration->hasGenerateBaseline());
        $this->assertStringEndsWith('file', $configuration->generateBaseline());
    }

    #[TestDox('--generate-baseline /path/to/file')]
    public function testGenerateBaselineWithPathToFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--generate-baseline', '/path/to/file']);

        $this->assertTrue($configuration->hasGenerateBaseline());
        $this->assertSame('/path/to/file', $configuration->generateBaseline());
    }

    public function testGenerateBaselineMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasGenerateBaseline());

        $this->expectException(Exception::class);

        $configuration->generateBaseline();
    }

    #[TestDox('--use-baseline file')]
    public function testUseBaseline(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--use-baseline', 'file']);

        $this->assertTrue($configuration->hasUseBaseline());
        $this->assertStringEndsWith('file', $configuration->useBaseline());
    }

    #[TestDox('--use-baseline /path/to/file')]
    public function testUseBaselineWithPathToFile(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--use-baseline', '/path/to/file']);

        $this->assertTrue($configuration->hasUseBaseline());
        $this->assertSame('/path/to/file', $configuration->useBaseline());
    }

    public function testUseBaselineMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasUseBaseline());

        $this->expectException(Exception::class);

        $configuration->useBaseline();
    }

    #[TestDox('--ignore-baseline')]
    public function testIgnoreBaseline(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--ignore-baseline']);

        $this->assertTrue($configuration->ignoreBaseline());
    }

    #[TestDox('--generate-configuration')]
    public function testGenerateConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--generate-configuration']);

        $this->assertTrue($configuration->generateConfiguration());
    }

    #[TestDox('--migrate-configuration')]
    public function testMigrateConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--migrate-configuration']);

        $this->assertTrue($configuration->migrateConfiguration());
    }

    #[TestDox('--group string')]
    public function testGroup(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--group', 'string']);

        $this->assertTrue($configuration->hasGroups());
        $this->assertSame(['string'], $configuration->groups());
    }

    #[TestDox('--group string --group another-string')]
    public function testGroups(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--group', 'string', '--group', 'another-string']);

        $this->assertTrue($configuration->hasGroups());
        $this->assertSame(['string', 'another-string'], $configuration->groups());
    }

    public function testGroupMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasGroups());

        $this->expectException(Exception::class);

        $configuration->groups();
    }

    #[TestDox('--exclude-group string')]
    public function testExcludeGroup(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--exclude-group', 'string']);

        $this->assertTrue($configuration->hasExcludeGroups());
        $this->assertSame(['string'], $configuration->excludeGroups());
    }

    #[TestDox('--exclude-group string --exclude-group another-string')]
    public function testExcludeGroups(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--exclude-group', 'string', '--exclude-group', 'another-string']);

        $this->assertTrue($configuration->hasExcludeGroups());
        $this->assertSame(['string', 'another-string'], $configuration->excludeGroups());
    }

    public function testExcludeGroupMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasGroups());

        $this->expectException(Exception::class);

        $configuration->excludeGroups();
    }

    #[TestDox('--covers Foo\\Bar\\Baz')]
    public function testCovers(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--covers', 'Foo\\Bar\\Baz']);

        $this->assertTrue($configuration->hasTestsCovering());
        $this->assertSame(['foo\\bar\\baz'], $configuration->testsCovering());
    }

    public function testCoversMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestsCovering());

        $this->expectException(Exception::class);

        $configuration->testsCovering();
    }

    #[TestDox('--uses Foo\\Bar\\Baz')]
    public function testUses(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--uses', 'Foo\\Bar\\Baz']);

        $this->assertTrue($configuration->hasTestsUsing());
        $this->assertSame(['foo\\bar\\baz'], $configuration->testsUsing());
    }

    public function testUsesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestsUsing());

        $this->expectException(Exception::class);

        $configuration->testsUsing();
    }

    #[TestDox('--requires-php-extension extension')]
    public function testRequiresPhpExtension(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--requires-php-extension', 'extension']);

        $this->assertTrue($configuration->hasTestsRequiringPhpExtension());
        $this->assertSame(['extension'], $configuration->testsRequiringPhpExtension());
    }

    public function testRequiresPhpExtensionMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestsRequiringPhpExtension());

        $this->expectException(Exception::class);

        $configuration->testsRequiringPhpExtension();
    }

    #[TestDox('--test-suffix string')]
    public function testTestSuffix(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--test-suffix', 'string']);

        $this->assertTrue($configuration->hasTestSuffixes());
        $this->assertSame(['string'], $configuration->testSuffixes());
    }

    #[TestDox('--test-suffix string --test-suffix another-string')]
    public function testTestSuffixes(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--test-suffix', 'string', '--test-suffix', 'another-string']);

        $this->assertTrue($configuration->hasTestSuffixes());
        $this->assertSame(['string', 'another-string'], $configuration->testSuffixes());
    }

    public function testTestSuffixMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestSuffixes());

        $this->expectException(Exception::class);

        $configuration->testSuffixes();
    }

    #[TestDox('--include-path string')]
    public function testIncludePath(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--include-path', 'string']);

        $this->assertTrue($configuration->hasIncludePath());
        $this->assertSame('string', $configuration->includePath());
    }

    public function testIncludePathMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasIncludePath());

        $this->expectException(Exception::class);

        $configuration->includePath();
    }

    #[TestDox('--list-groups')]
    public function testListGroups(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-groups']);

        $this->assertTrue($configuration->listGroups());
    }

    #[TestDox('--list-suites')]
    public function testListSuites(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-suites']);

        $this->assertTrue($configuration->listSuites());
    }

    #[TestDox('--list-test-files')]
    public function testListTestFiles(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-test-files']);

        $this->assertTrue($configuration->listTestFiles());
    }

    #[TestDox('--list-test-ids')]
    public function testListTestIds(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-test-ids']);

        $this->assertTrue($configuration->listTestIds());
    }

    public function testListTestIdsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->listTestIds());
    }

    #[TestDox('--list-tests')]
    public function testListTests(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-tests']);

        $this->assertTrue($configuration->listTests());
    }

    #[TestDox('--list-tests-xml file')]
    public function testListTestsXml(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--list-tests-xml', 'file']);

        $this->assertTrue($configuration->hasListTestsXml());
        $this->assertSame('file', $configuration->listTestsXml());
    }

    public function testListTestsXmlMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasListTestsXml());

        $this->expectException(Exception::class);

        $configuration->listTestsXml();
    }

    #[TestDox('--log-events-text file')]
    public function testEventsText(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--log-events-text', 'file']);

        $this->assertTrue($configuration->hasLogEventsText());
        $this->assertStringEndsWith('file', $configuration->logEventsText());
    }

    #[TestDox('--log-events-text /invalid/path')]
    public function testEventsTextInvalidPath(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('The path "/invalid/path" specified for the --log-events-text option could not be resolved');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--log-events-text', '/invalid/path']);
    }

    public function testEventsTextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasLogEventsText());

        $this->expectException(Exception::class);

        $configuration->logEventsText();
    }

    #[TestDox('--log-json file')]
    public function testLogJson(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--log-json', 'file']);

        $this->assertTrue($configuration->hasJsonLogfile());
        $this->assertSame('file', $configuration->jsonLogfile());
    }

    public function testLogJsonMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasJsonLogfile());

        $this->expectException(Exception::class);

        $configuration->jsonLogfile();
    }

    #[TestDox('--log-junit file')]
    public function testLogJunit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--log-junit', 'file']);

        $this->assertTrue($configuration->hasJunitLogfile());
        $this->assertSame('file', $configuration->junitLogfile());
    }

    public function testLogJunitMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasJunitLogfile());

        $this->expectException(Exception::class);

        $configuration->junitLogfile();
    }

    #[TestDox('--log-otr file')]
    public function testLogOtr(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--log-otr', 'file']);

        $this->assertTrue($configuration->hasOtrLogfile());
        $this->assertSame('file', $configuration->otrLogfile());
    }

    public function testLogOtrMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasOtrLogfile());

        $this->expectException(Exception::class);

        $configuration->otrLogfile();
    }

    #[TestDox('--include-git-information')]
    public function testIncludeGitInformation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--include-git-information']);

        $this->assertTrue($configuration->hasIncludeGitInformation());
        $this->assertTrue($configuration->includeGitInformation());
    }

    public function testIncludeGitInformationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasIncludeGitInformation());

        $this->expectException(Exception::class);

        $configuration->includeGitInformation();
    }

    #[TestDox('--log-teamcity file')]
    public function testLogTeamcity(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--log-teamcity', 'file']);

        $this->assertTrue($configuration->hasTeamcityLogfile());
        $this->assertSame('file', $configuration->teamcityLogfile());
    }

    public function testLogTeamcityMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTeamcityLogfile());

        $this->expectException(Exception::class);

        $configuration->teamcityLogfile();
    }

    #[TestDox('--order-by default')]
    public function testOrderByDefault(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'default']);

        $this->assertTrue($configuration->hasExecutionOrder());
        $this->assertSame([], $configuration->executionOrder());
        $this->assertFalse($configuration->hasResolveDependencies());
    }

    #[TestDox('--order-by defects')]
    public function testOrderByDefects(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'defects']);

        $this->assertSame([Order::Defects], $configuration->executionOrder());
        $this->assertFalse($configuration->hasResolveDependencies());
    }

    #[TestDox('--order-by duration-ascending')]
    public function testOrderByDurationAscending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'duration-ascending']);

        $this->assertSame([Order::DurationAscending], $configuration->executionOrder());
    }

    #[TestDox('--order-by duration-descending')]
    public function testOrderByDurationDescending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'duration-descending']);

        $this->assertSame([Order::DurationDescending], $configuration->executionOrder());
    }

    #[TestDox('--order-by modified-ascending')]
    public function testOrderByModifiedAscending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'modified-ascending']);

        $this->assertSame([Order::ModifiedAscending], $configuration->executionOrder());
    }

    #[TestDox('--order-by modified-descending')]
    public function testOrderByModifiedDescending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'modified-descending']);

        $this->assertSame([Order::ModifiedDescending], $configuration->executionOrder());
    }

    #[TestDox('--order-by random')]
    public function testOrderByRandom(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'random']);

        $this->assertSame([Order::Random], $configuration->executionOrder());
    }

    #[TestDox('--order-by reverse')]
    public function testOrderByReverse(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'reverse']);

        $this->assertSame([Order::Reverse], $configuration->executionOrder());
    }

    #[TestDox('--order-by size-ascending')]
    public function testOrderBySizeAscending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'size-ascending']);

        $this->assertSame([Order::SizeAscending], $configuration->executionOrder());
    }

    #[TestDox('--order-by size-descending')]
    public function testOrderBySizeDescending(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'size-descending']);

        $this->assertSame([Order::SizeDescending], $configuration->executionOrder());
    }

    #[TestDox('--order-by applies the strategies in the order in which they are written')]
    public function testOrderByAppliesTheStrategiesInTheOrderInWhichTheyAreWritten(): void
    {
        $this->assertSame(
            [Order::DurationAscending, Order::Defects],
            new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'duration-ascending,defects'])->executionOrder(),
        );

        $this->assertSame(
            [Order::Defects, Order::DurationAscending],
            new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'defects,duration-ascending'])->executionOrder(),
        );
    }

    #[TestDox('--order-by invalid')]
    public function testOrderByInvalid(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Unknown value "invalid" for --order-by');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'invalid']);
    }

    #[TestDox('--order-by depends')]
    public function testOrderByDepends(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('"depends" is no longer supported for --order-by, use the --resolve-dependencies CLI option instead');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'depends']);
    }

    #[TestDox('--order-by no-depends')]
    public function testOrderByNoDepends(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('"no-depends" is no longer supported for --order-by, use the --ignore-dependencies CLI option instead');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'no-depends']);
    }

    #[TestDox('--order-by duration')]
    public function testOrderByDuration(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('"duration" is no longer supported for --order-by, use "duration-ascending" instead');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'duration']);
    }

    #[TestDox('--order-by size')]
    public function testOrderBySize(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('"size" is no longer supported for --order-by, use "size-ascending" instead');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'size']);
    }

    #[TestDox('--order-by with more than one order')]
    public function testOrderByWithMoreThanOneOrder(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Cannot use more than one order for --order-by: "random" and "reverse"');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--order-by', 'random,reverse']);
    }

    public function testExecutionOrderMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasExecutionOrder());

        $this->expectException(Exception::class);

        $configuration->executionOrder();
    }

    public function testResolveDependenciesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasResolveDependencies());

        $this->expectException(Exception::class);

        $configuration->resolveDependencies();
    }

    #[TestDox('--process-isolation')]
    public function testProcessIsolation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--process-isolation']);

        $this->assertTrue($configuration->hasProcessIsolation());
        $this->assertTrue($configuration->processIsolation());
    }

    public function testProcessIsolationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasProcessIsolation());

        $this->expectException(Exception::class);

        $configuration->processIsolation();
    }

    #[TestDox('--parallel')]
    public function testParallel(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--parallel', '4']);

        $this->assertTrue($configuration->hasNumberOfParallelWorkers());
        $this->assertSame(4, $configuration->numberOfParallelWorkers());
    }

    #[TestDox('--parallel auto')]
    public function testParallelAuto(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--parallel', 'auto']);

        $this->assertTrue($configuration->hasNumberOfParallelWorkers());
        $this->assertSame(
            (new CpuCoreCounter)->getAvailableForParallelisation()->availableCpus,
            $configuration->numberOfParallelWorkers(),
        );
    }

    #[TestDox('--recycle-workers-after')]
    public function testRecycleWorkersAfter(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--recycle-workers-after', '25']);

        $this->assertTrue($configuration->hasNumberOfTestClassesBeforeWorkerRecycling());
        $this->assertSame(25, $configuration->numberOfTestClassesBeforeWorkerRecycling());
    }

    #[TestDox('--recycle-workers-after 0')]
    public function testRecycleWorkersAfterZero(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--recycle-workers-after', '0']);

        $this->assertTrue($configuration->hasNumberOfTestClassesBeforeWorkerRecycling());
        $this->assertSame(0, $configuration->numberOfTestClassesBeforeWorkerRecycling());
    }

    public function testNumberOfTestClassesBeforeWorkerRecyclingMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNumberOfTestClassesBeforeWorkerRecycling());

        $this->expectException(Exception::class);

        $configuration->numberOfTestClassesBeforeWorkerRecycling();
    }

    public function testNumberOfParallelWorkersMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNumberOfParallelWorkers());

        $this->expectException(Exception::class);

        $configuration->numberOfParallelWorkers();
    }

    #[TestDox('--stderr')]
    public function testStderr(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stderr']);

        $this->assertTrue($configuration->hasStderr());
        $this->assertTrue($configuration->stderr());
    }

    public function testStderrMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStderr());

        $this->expectException(Exception::class);

        $configuration->stderr();
    }

    #[TestDox('--fail-on-all-issues')]
    public function testFailOnAllIssues(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-all-issues']);

        $this->assertTrue($configuration->hasFailOnAllIssues());
        $this->assertTrue($configuration->failOnAllIssues());
    }

    public function testFailOnAllIssuesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnAllIssues());

        $this->expectException(Exception::class);

        $configuration->failOnAllIssues();
    }

    #[TestDox('--fail-on-deprecation')]
    public function testFailOnDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-deprecation']);

        $this->assertTrue($configuration->hasFailOnDeprecation());
        $this->assertTrue($configuration->failOnDeprecation());
    }

    public function testFailOnDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnDeprecation());

        $this->expectException(Exception::class);

        $configuration->failOnDeprecation();
    }

    #[TestDox('--fail-on-self-deprecation')]
    public function testFailOnSelfDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-self-deprecation']);

        $this->assertTrue($configuration->hasFailOnSelfDeprecation());
        $this->assertTrue($configuration->failOnSelfDeprecation());
    }

    public function testFailOnSelfDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnSelfDeprecation());

        $this->expectException(Exception::class);

        $configuration->failOnSelfDeprecation();
    }

    #[TestDox('--fail-on-direct-deprecation')]
    public function testFailOnDirectDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-direct-deprecation']);

        $this->assertTrue($configuration->hasFailOnDirectDeprecation());
        $this->assertTrue($configuration->failOnDirectDeprecation());
    }

    public function testFailOnDirectDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnDirectDeprecation());

        $this->expectException(Exception::class);

        $configuration->failOnDirectDeprecation();
    }

    #[TestDox('--fail-on-indirect-deprecation')]
    public function testFailOnIndirectDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-indirect-deprecation']);

        $this->assertTrue($configuration->hasFailOnIndirectDeprecation());
        $this->assertTrue($configuration->failOnIndirectDeprecation());
    }

    public function testFailOnIndirectDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnIndirectDeprecation());

        $this->expectException(Exception::class);

        $configuration->failOnIndirectDeprecation();
    }

    #[TestDox('--fail-on-phpunit-deprecation')]
    public function testFailOnPhpunitDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-phpunit-deprecation']);

        $this->assertTrue($configuration->hasFailOnPhpunitDeprecation());
        $this->assertTrue($configuration->failOnPhpunitDeprecation());
    }

    public function testFailOnPhpunitDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnPhpunitDeprecation());

        $this->expectException(Exception::class);

        $configuration->failOnPhpunitDeprecation();
    }

    #[TestDox('--fail-on-phpunit-notice')]
    public function testFailOnPhpunitNotice(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-phpunit-notice']);

        $this->assertTrue($configuration->hasFailOnPhpunitNotice());
        $this->assertTrue($configuration->failOnPhpunitNotice());
    }

    public function testFailOnPhpunitNoticeMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnPhpunitNotice());

        $this->expectException(Exception::class);

        $configuration->failOnPhpunitNotice();
    }

    #[TestDox('--fail-on-phpunit-warning')]
    public function testFailOnPhpunitWarning(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-phpunit-warning']);

        $this->assertTrue($configuration->hasFailOnPhpunitWarning());
        $this->assertTrue($configuration->failOnPhpunitWarning());
    }

    public function testFailOnPhpunitWarningMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnPhpunitWarning());

        $this->expectException(Exception::class);

        $configuration->failOnPhpunitWarning();
    }

    #[TestDox('--fail-on-empty-test-suite')]
    public function testFailOnEmptyTestSuite(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-empty-test-suite']);

        $this->assertTrue($configuration->hasFailOnEmptyTestSuite());
        $this->assertTrue($configuration->failOnEmptyTestSuite());
    }

    public function testFailOnEmptyTestSuiteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnEmptyTestSuite());

        $this->expectException(Exception::class);

        $configuration->failOnEmptyTestSuite();
    }

    #[TestDox('--fail-on-incomplete')]
    public function testFailOnIncomplete(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-incomplete']);

        $this->assertTrue($configuration->hasFailOnIncomplete());
        $this->assertTrue($configuration->failOnIncomplete());
    }

    public function testFailOnIncompleteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnIncomplete());

        $this->expectException(Exception::class);

        $configuration->failOnIncomplete();
    }

    #[TestDox('--fail-on-notice')]
    public function testFailOnNotice(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-notice']);

        $this->assertTrue($configuration->hasFailOnNotice());
        $this->assertTrue($configuration->failOnNotice());
    }

    public function testFailOnNoticeMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnNotice());

        $this->expectException(Exception::class);

        $configuration->failOnNotice();
    }

    #[TestDox('--fail-on-risky')]
    public function testFailOnRisky(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-risky']);

        $this->assertTrue($configuration->hasFailOnRisky());
        $this->assertTrue($configuration->failOnRisky());
    }

    public function testFailOnRiskyMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnRisky());

        $this->expectException(Exception::class);

        $configuration->failOnRisky();
    }

    #[TestDox('--fail-on-skipped')]
    public function testFailOnSkipped(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-skipped']);

        $this->assertTrue($configuration->hasFailOnSkipped());
        $this->assertTrue($configuration->failOnSkipped());
    }

    public function testFailOnSkippedMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnSkipped());

        $this->expectException(Exception::class);

        $configuration->failOnSkipped();
    }

    #[TestDox('--fail-on-warning')]
    public function testFailOnWarning(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--fail-on-warning']);

        $this->assertTrue($configuration->hasFailOnWarning());
        $this->assertTrue($configuration->failOnWarning());
    }

    public function testFailOnWarningMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasFailOnWarning());

        $this->expectException(Exception::class);

        $configuration->failOnWarning();
    }

    #[TestDox('--do-not-fail-on-deprecation')]
    public function testDoNotFailOnDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-deprecation']);

        $this->assertTrue($configuration->hasDoNotFailOnDeprecation());
        $this->assertTrue($configuration->doNotFailOnDeprecation());
    }

    public function testDoNotFailOnDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnDeprecation());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnDeprecation();
    }

    #[TestDox('--do-not-fail-on-self-deprecation')]
    public function testDoNotFailOnSelfDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-self-deprecation']);

        $this->assertTrue($configuration->hasDoNotFailOnSelfDeprecation());
        $this->assertTrue($configuration->doNotFailOnSelfDeprecation());
    }

    public function testDoNotFailOnSelfDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnSelfDeprecation());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnSelfDeprecation();
    }

    #[TestDox('--do-not-fail-on-direct-deprecation')]
    public function testDoNotFailOnDirectDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-direct-deprecation']);

        $this->assertTrue($configuration->hasDoNotFailOnDirectDeprecation());
        $this->assertTrue($configuration->doNotFailOnDirectDeprecation());
    }

    public function testDoNotFailOnDirectDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnDirectDeprecation());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnDirectDeprecation();
    }

    #[TestDox('--do-not-fail-on-indirect-deprecation')]
    public function testDoNotFailOnIndirectDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-indirect-deprecation']);

        $this->assertTrue($configuration->hasDoNotFailOnIndirectDeprecation());
        $this->assertTrue($configuration->doNotFailOnIndirectDeprecation());
    }

    public function testDoNotFailOnIndirectDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnIndirectDeprecation());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnIndirectDeprecation();
    }

    #[TestDox('--do-not-fail-on-phpunit-deprecation')]
    public function testDoNotFailOnPhpunitDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-phpunit-deprecation']);

        $this->assertTrue($configuration->hasDoNotFailOnPhpunitDeprecation());
        $this->assertTrue($configuration->doNotFailOnPhpunitDeprecation());
    }

    public function testDoNotFailOnPhpunitDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnPhpunitDeprecation());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnPhpunitDeprecation();
    }

    #[TestDox('--do-not-fail-on-phpunit-notice')]
    public function testDoNotFailOnPhpunitNotice(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-phpunit-notice']);

        $this->assertTrue($configuration->hasDoNotFailOnPhpunitNotice());
        $this->assertTrue($configuration->doNotFailOnPhpunitNotice());
    }

    public function testDoNotFailOnPhpunitNoticeMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnPhpunitNotice());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnPhpunitNotice();
    }

    #[TestDox('--do-not-fail-on-phpunit-warning')]
    public function testDoNotFailOnPhpunitWarning(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-phpunit-warning']);

        $this->assertTrue($configuration->hasDoNotFailOnPhpunitWarning());
        $this->assertTrue($configuration->doNotFailOnPhpunitWarning());
    }

    public function testDoNotFailOnPhpunitWarningMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnPhpunitWarning());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnPhpunitWarning();
    }

    #[TestDox('--do-not-fail-on-empty-test-suite')]
    public function testDoNotFailOnEmptyTestSuite(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-empty-test-suite']);

        $this->assertTrue($configuration->hasDoNotFailOnEmptyTestSuite());
        $this->assertTrue($configuration->doNotFailOnEmptyTestSuite());
    }

    public function testDoNotFailOnEmptyTestSuiteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnEmptyTestSuite());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnEmptyTestSuite();
    }

    #[TestDox('--do-not-fail-on-incomplete')]
    public function testDoNotFailOnIncomplete(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-incomplete']);

        $this->assertTrue($configuration->hasDoNotFailOnIncomplete());
        $this->assertTrue($configuration->doNotFailOnIncomplete());
    }

    public function testDoNotFailOnIncompleteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnIncomplete());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnIncomplete();
    }

    #[TestDox('--do-not-fail-on-notice')]
    public function testDoNotFailOnNotice(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-notice']);

        $this->assertTrue($configuration->hasDoNotFailOnNotice());
        $this->assertTrue($configuration->doNotFailOnNotice());
    }

    public function testDoNotFailOnNoticeMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnNotice());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnNotice();
    }

    #[TestDox('--do-not-fail-on-risky')]
    public function testDoNotFailOnRisky(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-risky']);

        $this->assertTrue($configuration->hasDoNotFailOnRisky());
        $this->assertTrue($configuration->doNotFailOnRisky());
    }

    public function testDoNotFailOnRiskyMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnRisky());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnRisky();
    }

    #[TestDox('--do-not-fail-on-skipped')]
    public function testDoNotFailOnSkipped(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-skipped']);

        $this->assertTrue($configuration->hasDoNotFailOnSkipped());
        $this->assertTrue($configuration->doNotFailOnSkipped());
    }

    public function testDoNotFailOnSkippedMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnSkipped());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnSkipped();
    }

    #[TestDox('--do-not-fail-on-warning')]
    public function testDoNotFailOnWarning(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-fail-on-warning']);

        $this->assertTrue($configuration->hasDoNotFailOnWarning());
        $this->assertTrue($configuration->doNotFailOnWarning());
    }

    public function testDoNotFailOnWarningMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDoNotFailOnWarning());

        $this->expectException(Exception::class);

        $configuration->doNotFailOnWarning();
    }

    #[TestDox('--stop-on-defect')]
    public function testStopOnDefect(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-defect']);

        $this->assertTrue($configuration->hasStopOnDefect());
        $this->assertSame(1, $configuration->stopOnDefect());
    }

    #[TestDox('--stop-on-defect=<n>')]
    public function testStopOnDefectWithThreshold(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-defect=5']);

        $this->assertTrue($configuration->hasStopOnDefect());
        $this->assertSame(5, $configuration->stopOnDefect());
    }

    public function testStopOnDefectMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnDefect());

        $this->expectException(Exception::class);

        $configuration->stopOnDefect();
    }

    #[TestDox('--stop-on-deprecation')]
    public function testStopOnDeprecation(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-deprecation']);

        $this->assertTrue($configuration->hasStopOnDeprecation());
        $this->assertSame(1, $configuration->stopOnDeprecation());

        $this->expectException(Exception::class);

        $configuration->specificDeprecationToStopOn();
    }

    #[TestDox('--stop-on-deprecation=message')]
    public function testStopOnDeprecationMessage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-deprecation=message']);

        $this->assertTrue($configuration->hasStopOnDeprecation());
        $this->assertSame(1, $configuration->stopOnDeprecation());
        $this->assertTrue($configuration->hasSpecificDeprecationToStopOn());
        $this->assertSame('message', $configuration->specificDeprecationToStopOn());
    }

    #[TestDox('--stop-on-deprecation=<n>')]
    public function testStopOnDeprecationWithThreshold(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-deprecation=3']);

        $this->assertTrue($configuration->hasStopOnDeprecation());
        $this->assertSame(3, $configuration->stopOnDeprecation());
        $this->assertFalse($configuration->hasSpecificDeprecationToStopOn());
    }

    public function testStopOnDeprecationMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnDeprecation());

        $this->expectException(Exception::class);

        $configuration->stopOnDeprecation();
    }

    #[TestDox('--stop-on-error')]
    public function testStopOnError(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-error']);

        $this->assertTrue($configuration->hasStopOnError());
        $this->assertSame(1, $configuration->stopOnError());
    }

    public function testStopOnErrorMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnError());

        $this->expectException(Exception::class);

        $configuration->stopOnError();
    }

    #[TestDox('--stop-on-failure')]
    public function testStopOnFailure(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-failure']);

        $this->assertTrue($configuration->hasStopOnFailure());
        $this->assertSame(1, $configuration->stopOnFailure());
    }

    public function testStopOnFailureMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnFailure());

        $this->expectException(Exception::class);

        $configuration->stopOnFailure();
    }

    #[TestDox('--stop-on-incomplete')]
    public function testStopOnIncomplete(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-incomplete']);

        $this->assertTrue($configuration->hasStopOnIncomplete());
        $this->assertSame(1, $configuration->stopOnIncomplete());
    }

    public function testStopOnIncompleteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnIncomplete());

        $this->expectException(Exception::class);

        $configuration->stopOnIncomplete();
    }

    #[TestDox('--stop-on-notice')]
    public function testStopOnNotice(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-notice']);

        $this->assertTrue($configuration->hasStopOnNotice());
        $this->assertSame(1, $configuration->stopOnNotice());
    }

    public function testStopOnNoticeMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnNotice());

        $this->expectException(Exception::class);

        $configuration->stopOnNotice();
    }

    #[TestDox('--stop-on-risky')]
    public function testStopOnRisky(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-risky']);

        $this->assertTrue($configuration->hasStopOnRisky());
        $this->assertSame(1, $configuration->stopOnRisky());
    }

    public function testStopOnRiskyMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnRisky());

        $this->expectException(Exception::class);

        $configuration->stopOnRisky();
    }

    #[TestDox('--stop-on-skipped')]
    public function testStopOnSkipped(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-skipped']);

        $this->assertTrue($configuration->hasStopOnSkipped());
        $this->assertSame(1, $configuration->stopOnSkipped());
    }

    public function testStopOnSkippedMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnSkipped());

        $this->expectException(Exception::class);

        $configuration->stopOnSkipped();
    }

    #[TestDox('--stop-on-warning')]
    public function testStopOnWarning(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--stop-on-warning']);

        $this->assertTrue($configuration->hasStopOnWarning());
        $this->assertSame(1, $configuration->stopOnWarning());
    }

    public function testStopOnWarningMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStopOnWarning());

        $this->expectException(Exception::class);

        $configuration->stopOnWarning();
    }

    #[TestDox('--compact')]
    public function testCompact(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--compact']);

        $this->assertTrue($configuration->hasCompactPrinter());
        $this->assertTrue($configuration->compactPrinter());
    }

    public function testCompactMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCompactPrinter());

        $this->expectException(Exception::class);

        $configuration->compactPrinter();
    }

    #[TestDox('--json')]
    public function testJson(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--json']);

        $this->assertTrue($configuration->hasJsonPrinter());
        $this->assertTrue($configuration->jsonPrinter());
    }

    public function testJsonMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasJsonPrinter());

        $this->expectException(Exception::class);

        $configuration->jsonPrinter();
    }

    /**
     * @param non-empty-string $option
     */
    #[DataProvider('optionsThatConflictWithJsonOutput')]
    #[TestDox('--json cannot be used together with $option')]
    public function testJsonCannotBeUsedTogetherWithOptionForOtherOutput(string $option): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Options --json and ' . $option . ' cannot be used together');

        new Builder($emitter)->fromParameters(['--json', $option]);
    }

    #[TestDox('--teamcity')]
    public function testTeamcity(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--teamcity']);

        $this->assertTrue($configuration->hasTeamCityPrinter());
        $this->assertTrue($configuration->teamCityPrinter());
    }

    public function testTeamcityMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTeamCityPrinter());

        $this->expectException(Exception::class);

        $configuration->teamCityPrinter();
    }

    #[TestDox('--testdox')]
    public function testTestDox(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--testdox']);

        $this->assertTrue($configuration->hasTestDoxPrinter());
        $this->assertTrue($configuration->testdoxPrinter());
    }

    public function testTestDoxMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestDoxPrinter());

        $this->expectException(Exception::class);

        $configuration->testdoxPrinter();
    }

    #[TestDox('--testdox-summary')]
    public function testTestDoxPrinterSummary(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--testdox-summary']);

        $this->assertTrue($configuration->hasTestDoxPrinterSummary());
        $this->assertTrue($configuration->testdoxPrinterSummary());
    }

    public function testTestDoxPrinterSummaryMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestDoxPrinterSummary());

        $this->expectException(Exception::class);

        $configuration->testdoxPrinterSummary();
    }

    #[TestDox('--testdox-html file')]
    public function testTestDoxHtml(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--testdox-html', 'file']);

        $this->assertTrue($configuration->hasTestdoxHtmlFile());
        $this->assertSame('file', $configuration->testdoxHtmlFile());
    }

    public function testTestDoxHtmlMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestdoxHtmlFile());

        $this->expectException(Exception::class);

        $configuration->testdoxHtmlFile();
    }

    #[TestDox('--testdox-text file')]
    public function testTestDoxText(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--testdox-text', 'file']);

        $this->assertTrue($configuration->hasTestdoxTextFile());
        $this->assertSame('file', $configuration->testdoxTextFile());
    }

    public function testTestDoxTextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTestdoxTextFile());

        $this->expectException(Exception::class);

        $configuration->testdoxTextFile();
    }

    #[TestDox('--no-configuration')]
    public function testNoConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-configuration']);

        $this->assertFalse($configuration->useDefaultConfiguration());
    }

    #[TestDox('--no-extensions')]
    public function testNoExtensions(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-extensions']);

        $this->assertTrue($configuration->hasNoExtensions());
        $this->assertTrue($configuration->noExtensions());
    }

    public function testNoExtensionsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoExtensions());

        $this->expectException(Exception::class);

        $configuration->noExtensions();
    }

    #[TestDox('--no-coverage')]
    public function testNoCoverage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-coverage']);

        $this->assertTrue($configuration->hasNoCoverage());
        $this->assertTrue($configuration->noCoverage());
    }

    public function testNoCoverageMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoCoverage());

        $this->expectException(Exception::class);

        $configuration->noCoverage();
    }

    #[TestDox('--no-logging')]
    public function testNoLogging(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-logging']);

        $this->assertTrue($configuration->hasNoLogging());
        $this->assertTrue($configuration->noLogging());
    }

    public function testNoLoggingMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoLogging());

        $this->expectException(Exception::class);

        $configuration->noLogging();
    }

    #[TestDox('--no-output')]
    public function testNoOutput(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-output']);

        $this->assertTrue($configuration->hasNoOutput());
        $this->assertTrue($configuration->noOutput());
    }

    public function testNoOutputMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoOutput());

        $this->expectException(Exception::class);

        $configuration->noOutput();
    }

    #[TestDox('--no-progress')]
    public function testNoProgress(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-progress']);

        $this->assertTrue($configuration->hasNoProgress());
        $this->assertTrue($configuration->noProgress());
    }

    public function testNoProgressMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoProgress());

        $this->expectException(Exception::class);

        $configuration->noProgress();
    }

    #[TestDox('--no-results')]
    public function testNoResults(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--no-results']);

        $this->assertTrue($configuration->hasNoResults());
        $this->assertTrue($configuration->noResults());
    }

    public function testNoResultsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasNoResults());

        $this->expectException(Exception::class);

        $configuration->noResults();
    }

    #[TestDox('--globals-backup')]
    public function testGlobalsBackup(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitDeprecation')
            ->with('The "--globals-backup" CLI option is deprecated and will be removed in PHPUnit 15.')
            ->seal();

        $configuration = new Builder($emitter)->fromParameters(['--globals-backup']);

        $this->assertTrue($configuration->hasBackupGlobals());
        $this->assertTrue($configuration->backupGlobals());
    }

    public function testGlobalsBackupMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasBackupGlobals());

        $this->expectException(Exception::class);

        $configuration->backupGlobals();
    }

    #[TestDox('--static-backup')]
    public function testStaticBackup(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitDeprecation')
            ->with('The "--static-backup" CLI option is deprecated and will be removed in PHPUnit 15.')
            ->seal();

        $configuration = new Builder($emitter)->fromParameters(['--static-backup']);

        $this->assertTrue($configuration->hasBackupStaticProperties());
        $this->assertTrue($configuration->backupStaticProperties());
    }

    public function testStaticBackupMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasBackupStaticProperties());

        $this->expectException(Exception::class);

        $configuration->backupStaticProperties();
    }

    #[TestDox('--atleast-version string')]
    public function testAtLeastVersion(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--atleast-version', 'string']);

        $this->assertTrue($configuration->hasAtLeastVersion());
        $this->assertSame('string', $configuration->atLeastVersion());
    }

    public function testAtLeastVersionMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasAtLeastVersion());

        $this->expectException(Exception::class);

        $configuration->atLeastVersion();
    }

    #[TestDox('--version')]
    public function testVersion(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--version']);

        $this->assertTrue($configuration->version());
    }

    #[TestDox('--do-not-report-useless-tests')]
    public function testDoNotReportUselessTests(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-report-useless-tests']);

        $this->assertTrue($configuration->hasReportUselessTests());
        $this->assertFalse($configuration->reportUselessTests());
    }

    public function testDoNotReportUselessTestsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasReportUselessTests());

        $this->expectException(Exception::class);

        $configuration->reportUselessTests();
    }

    #[TestDox('--strict-coverage')]
    public function testStrictCoverage(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--strict-coverage']);

        $this->assertTrue($configuration->hasStrictCoverage());
        $this->assertTrue($configuration->strictCoverage());
    }

    public function testStrictCoverageMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasStrictCoverage());

        $this->expectException(Exception::class);

        $configuration->strictCoverage();
    }

    #[TestDox('--disable-coverage-ignore')]
    public function testDisableCoverageIgnore(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--disable-coverage-ignore']);

        $this->assertTrue($configuration->hasDisableCodeCoverageIgnore());
        $this->assertTrue($configuration->disableCodeCoverageIgnore());
    }

    public function testDisableCoverageIgnoreMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisableCodeCoverageIgnore());

        $this->expectException(Exception::class);

        $configuration->disableCodeCoverageIgnore();
    }

    #[TestDox('--disable-coverage-targeting')]
    public function testDisableCoverageTargeting(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--disable-coverage-targeting']);

        $this->assertTrue($configuration->hasDisableCoverageTargeting());
        $this->assertTrue($configuration->disableCoverageTargeting());
    }

    public function testDisableCoverageTargetingMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisableCoverageTargeting());

        $this->expectException(Exception::class);

        $configuration->disableCoverageTargeting();
    }

    #[TestDox('--strict-global-state')]
    public function testStrictGlobalState(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitDeprecation')
            ->with('The "--strict-global-state" CLI option is deprecated and will be removed in PHPUnit 15.')
            ->seal();

        $configuration = new Builder($emitter)->fromParameters(['--strict-global-state']);

        $this->assertTrue($configuration->hasBeStrictAboutChangesToGlobalState());
        $this->assertTrue($configuration->beStrictAboutChangesToGlobalState());
    }

    public function testStrictGlobalStateMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasBeStrictAboutChangesToGlobalState());

        $this->expectException(Exception::class);

        $configuration->beStrictAboutChangesToGlobalState();
    }

    #[TestDox('--disallow-test-output')]
    public function testDisallowTestOutput(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--disallow-test-output']);

        $this->assertTrue($configuration->hasDisallowTestOutput());
        $this->assertTrue($configuration->disallowTestOutput());
    }

    public function testDisallowTestOutputMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisallowTestOutput());

        $this->expectException(Exception::class);

        $configuration->disallowTestOutput();
    }

    #[TestDox('--display-all-issues')]
    public function testDisplayAllIssues(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-all-issues']);

        $this->assertTrue($configuration->hasDisplayDetailsOnAllIssues());
        $this->assertTrue($configuration->displayDetailsOnAllIssues());
    }

    public function testDisplayAllIssuesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnAllIssues());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnAllIssues();
    }

    #[TestDox('--display-incomplete')]
    public function testDisplayIncomplete(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-incomplete']);

        $this->assertTrue($configuration->hasDisplayDetailsOnIncompleteTests());
        $this->assertTrue($configuration->displayDetailsOnIncompleteTests());
    }

    public function testDisplayIncompleteMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnIncompleteTests());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnIncompleteTests();
    }

    #[TestDox('--display-skipped')]
    public function testDisplaySkipped(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-skipped']);

        $this->assertTrue($configuration->hasDisplayDetailsOnSkippedTests());
        $this->assertTrue($configuration->displayDetailsOnSkippedTests());
    }

    public function testDisplaySkippedMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnSkippedTests());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnSkippedTests();
    }

    #[TestDox('--display-property-statistics')]
    public function testDisplayPropertyStatistics(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-property-statistics']);

        $this->assertTrue($configuration->hasDisplayPropertyStatistics());
        $this->assertTrue($configuration->displayPropertyStatistics());
    }

    public function testDisplayPropertyStatisticsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayPropertyStatistics());

        $this->expectException(Exception::class);

        $configuration->displayPropertyStatistics();
    }

    #[TestDox('--display-deprecations')]
    public function testDisplayDeprecations(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-deprecations']);

        $this->assertTrue($configuration->hasDisplayDetailsOnTestsThatTriggerDeprecations());
        $this->assertTrue($configuration->displayDetailsOnTestsThatTriggerDeprecations());
    }

    public function testDisplayDeprecationsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnTestsThatTriggerDeprecations());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnTestsThatTriggerDeprecations();
    }

    #[TestDox('--display-phpunit-deprecations')]
    public function testDisplayPhpunitDeprecations(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-phpunit-deprecations']);

        $this->assertTrue($configuration->hasDisplayDetailsOnPhpunitDeprecations());
        $this->assertTrue($configuration->displayDetailsOnPhpunitDeprecations());
    }

    public function testDisplayPhpunitDeprecationsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnPhpunitDeprecations());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnPhpunitDeprecations();
    }

    #[TestDox('--display-phpunit-notices')]
    public function testDisplayPhpunitNotices(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-phpunit-notices']);

        $this->assertTrue($configuration->hasDisplayDetailsOnPhpunitNotices());
        $this->assertTrue($configuration->displayDetailsOnPhpunitNotices());
    }

    public function testDisplayPhpunitNoticesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnPhpunitNotices());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnPhpunitNotices();
    }

    #[TestDox('--display-errors')]
    public function testDisplayErrors(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-errors']);

        $this->assertTrue($configuration->hasDisplayDetailsOnTestsThatTriggerErrors());
        $this->assertTrue($configuration->displayDetailsOnTestsThatTriggerErrors());
    }

    public function testDisplayErrorsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnTestsThatTriggerErrors());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnTestsThatTriggerErrors();
    }

    #[TestDox('--display-notices')]
    public function testDisplayNotices(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-notices']);

        $this->assertTrue($configuration->hasDisplayDetailsOnTestsThatTriggerNotices());
        $this->assertTrue($configuration->displayDetailsOnTestsThatTriggerNotices());
    }

    public function testDisplayNoticesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnTestsThatTriggerNotices());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnTestsThatTriggerNotices();
    }

    #[TestDox('--display-warnings')]
    public function testDisplayWarnings(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--display-warnings']);

        $this->assertTrue($configuration->hasDisplayDetailsOnTestsThatTriggerWarnings());
        $this->assertTrue($configuration->displayDetailsOnTestsThatTriggerWarnings());
    }

    public function testDisplayWarningsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDisplayDetailsOnTestsThatTriggerWarnings());

        $this->expectException(Exception::class);

        $configuration->displayDetailsOnTestsThatTriggerWarnings();
    }

    #[TestDox('--default-time-limit <n>')]
    public function testDefaultTimeLimit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--default-time-limit', '10']);

        $this->assertTrue($configuration->hasDefaultTimeLimit());
        $this->assertSame(10, $configuration->defaultTimeLimit());
    }

    public function testDefaultTimeLimitMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDefaultTimeLimit());

        $this->expectException(Exception::class);

        $configuration->defaultTimeLimit();
    }

    #[TestDox('--diff-context <n>')]
    public function testDiffContext(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--diff-context', '5']);

        $this->assertTrue($configuration->hasDiffContext());
        $this->assertSame(5, $configuration->diffContext());
    }

    public function testDiffContextMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDiffContext());

        $this->expectException(Exception::class);

        $configuration->diffContext();
    }

    #[TestDox('--triggering-tests-limit <n>')]
    public function testTriggeringTestsLimit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--triggering-tests-limit', '5']);

        $this->assertTrue($configuration->hasTriggeringTestsLimit());
        $this->assertSame(5, $configuration->triggeringTestsLimit());
    }

    #[TestDox('--triggering-tests-limit 0')]
    public function testTriggeringTestsLimitCanBeDisabled(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--triggering-tests-limit', '0']);

        $this->assertTrue($configuration->hasTriggeringTestsLimit());
        $this->assertSame(0, $configuration->triggeringTestsLimit());
    }

    public function testTriggeringTestsLimitMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTriggeringTestsLimit());

        $this->expectException(Exception::class);

        $configuration->triggeringTestsLimit();
    }

    #[TestDox('--enforce-time-limit')]
    public function testEnforceTimeLimit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--enforce-time-limit']);

        $this->assertTrue($configuration->hasEnforceTimeLimit());
        $this->assertTrue($configuration->enforceTimeLimit());
    }

    public function testEnforceTimeLimitMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasEnforceTimeLimit());

        $this->expectException(Exception::class);

        $configuration->enforceTimeLimit();
    }

    #[TestDox('--reverse-list')]
    public function testReverseList(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--reverse-list']);

        $this->assertTrue($configuration->hasReverseList());
        $this->assertTrue($configuration->reverseList());
    }

    public function testReverseListMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasReverseList());

        $this->expectException(Exception::class);

        $configuration->reverseList();
    }

    #[TestDox('--check-version')]
    public function testCheckVersion(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--check-version']);

        $this->assertTrue($configuration->checkVersion());
    }

    #[TestDox('--coverage-filter directory')]
    public function testCoverageFilterDirectory(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-filter', 'directory']);

        $this->assertTrue($configuration->hasCoverageFilter());
        $this->assertSame(['directory'], $configuration->coverageFilter());
    }

    #[TestDox('--coverage-filter directory --coverage-filter another-directory')]
    public function testCoverageFilterDirectories(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--coverage-filter', 'directory', '--coverage-filter', 'another-directory']);

        $this->assertTrue($configuration->hasCoverageFilter());
        $this->assertSame(['directory', 'another-directory'], $configuration->coverageFilter());
    }

    public function testCoverageFilterMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasCoverageFilter());

        $this->expectException(Exception::class);

        $configuration->coverageFilter();
    }

    #[TestDox('--random-order')]
    public function testRandomOrder(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--random-order']);

        $this->assertTrue($configuration->hasExecutionOrder());
        $this->assertSame([Order::Random], $configuration->executionOrder());
    }

    #[TestDox('--resolve-dependencies')]
    public function testResolveDependencies(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--resolve-dependencies']);

        $this->assertTrue($configuration->hasResolveDependencies());
        $this->assertTrue($configuration->resolveDependencies());
    }

    #[TestDox('--ignore-dependencies')]
    public function testIgnoreDependencies(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--ignore-dependencies']);

        $this->assertTrue($configuration->hasResolveDependencies());
        $this->assertFalse($configuration->resolveDependencies());
    }

    #[TestDox('--reverse-order')]
    public function testReverseOrder(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--reverse-order']);

        $this->assertTrue($configuration->hasExecutionOrder());
        $this->assertSame([Order::Reverse], $configuration->executionOrder());
    }

    #[TestDox('--random-seed')]
    public function testRandomSeed(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--random-order', '--random-seed', '1234']);

        $this->assertTrue($configuration->hasRandomSeed());
        $this->assertSame(1234, $configuration->randomSeed());
    }

    public function testRandomSeedMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRandomSeed());

        $this->expectException(Exception::class);

        $configuration->randomSeed();
    }

    #[TestDox('--reseed-random-number-generators')]
    public function testReseedRandomNumberGenerators(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--reseed-random-number-generators']);

        $this->assertTrue($configuration->hasReseedRandomNumberGenerators());
        $this->assertTrue($configuration->reseedRandomNumberGenerators());
    }

    #[TestDox('--do-not-reseed-random-number-generators')]
    public function testDoNotReseedRandomNumberGenerators(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-reseed-random-number-generators']);

        $this->assertTrue($configuration->hasReseedRandomNumberGenerators());
        $this->assertFalse($configuration->reseedRandomNumberGenerators());
    }

    public function testReseedRandomNumberGeneratorsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasReseedRandomNumberGenerators());

        $this->expectException(Exception::class);

        $configuration->reseedRandomNumberGenerators();
    }

    #[TestDox('--reseed-random-number-generators and --do-not-reseed-random-number-generators cannot be used together')]
    public function testReseedRandomNumberGeneratorsConflictsWithDoNotReseedRandomNumberGenerators(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Options --reseed-random-number-generators and --do-not-reseed-random-number-generators cannot be used together');

        new Builder($emitter)->fromParameters(['--reseed-random-number-generators', '--do-not-reseed-random-number-generators']);
    }

    #[TestDox('--random-seed with a value that is not a positive integer is ignored')]
    public function testRandomSeedIsIgnoredWhenValueIsNotAPositiveInteger(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Option "--random-seed 0" ignored because "0" is not a positive integer');

        $configuration = new Builder($emitter)->fromParameters(['--random-order', '--random-seed', '0']);

        $this->assertFalse($configuration->hasRandomSeed());
    }

    #[TestDox('--random-seed without random execution order does not trigger warning')]
    public function testRandomSeedWithoutRandomExecutionOrderDoesNotTriggerWarning(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->never())
            ->method('testRunnerTriggeredPhpunitWarning');

        $configuration = new Builder($emitter)->fromParameters(['--random-seed', '1234']);

        $this->assertSame(1234, $configuration->randomSeed());
    }

    #[TestDox('--random-seed-from-git-commit')]
    public function testRandomSeedFromGitCommit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--random-seed-from-git-commit']);

        $this->assertTrue($configuration->randomSeedFromGitCommit());
    }

    public function testRandomSeedIsNotDerivedFromGitCommitByDefault(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->randomSeedFromGitCommit());
    }

    #[TestDox('--debug')]
    public function testDebug(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--debug']);

        $this->assertTrue($configuration->debug());
    }

    #[TestDox('--with-telemetry')]
    public function testWithTelemetry(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--with-telemetry']);

        $this->assertTrue($configuration->withTelemetry());
    }

    #[TestDox('--extension')]
    public function testExtension(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--extension', 'ExtensionClass']);

        $this->assertTrue($configuration->hasExtensions());
        $this->assertSame(['ExtensionClass'], $configuration->extensions());
    }

    public function testExtensionMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasExtensions());

        $this->expectException(Exception::class);

        $configuration->extensions();
    }

    #[TestDox('--repeat')]
    public function testRepeat(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--repeat', '3']);

        $this->assertTrue($configuration->hasRepeat());
        $this->assertSame(3, $configuration->repeat());
    }

    public function testRepeatMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRepeat());

        $this->expectException(Exception::class);

        $configuration->repeat();
    }

    #[TestDox('--retry')]
    public function testRetry(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--retry', '3']);

        $this->assertTrue($configuration->hasRetry());
        $this->assertSame(3, $configuration->retry());
    }

    public function testRetryMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRetry());

        $this->expectException(Exception::class);

        $configuration->retry();
    }

    #[TestDox('--property-examples')]
    public function testPropertyExamples(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-examples', '500']);

        $this->assertTrue($configuration->hasPropertyExamples());
        $this->assertSame(500, $configuration->propertyExamples());
    }

    public function testPropertyExamplesMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasPropertyExamples());

        $this->expectException(Exception::class);

        $configuration->propertyExamples();
    }

    #[TestDox('--property-examples with a value that is not a positive integer is ignored')]
    public function testPropertyExamplesIsIgnoredWhenValueIsNotAPositiveInteger(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Option "--property-examples 0" ignored because "0" is not a positive integer');

        $configuration = new Builder($emitter)->fromParameters(['--property-examples', '0']);

        $this->assertFalse($configuration->hasPropertyExamples());
    }

    #[TestDox('--property-examples-multiplier')]
    public function testPropertyExamplesMultiplier(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-examples-multiplier', '10']);

        $this->assertTrue($configuration->hasPropertyExamplesMultiplier());
        $this->assertSame(10, $configuration->propertyExamplesMultiplier());
    }

    public function testPropertyExamplesMultiplierMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasPropertyExamplesMultiplier());

        $this->expectException(Exception::class);

        $configuration->propertyExamplesMultiplier();
    }

    #[TestDox('--property-examples-multiplier with a value that is not a positive integer is ignored')]
    public function testPropertyExamplesMultiplierIsIgnoredWhenValueIsNotAPositiveInteger(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Option "--property-examples-multiplier 0" ignored because "0" is not a positive integer');

        $configuration = new Builder($emitter)->fromParameters(['--property-examples-multiplier', '0']);

        $this->assertFalse($configuration->hasPropertyExamplesMultiplier());
    }

    #[TestDox('--property-maximum-shrinking-attempts')]
    public function testPropertyMaximumShrinkingAttempts(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--property-maximum-shrinking-attempts', '0']);

        $this->assertTrue($configuration->hasPropertyMaximumShrinkingAttempts());
        $this->assertSame(0, $configuration->propertyMaximumShrinkingAttempts());
    }

    public function testPropertyMaximumShrinkingAttemptsMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasPropertyMaximumShrinkingAttempts());

        $this->expectException(Exception::class);

        $configuration->propertyMaximumShrinkingAttempts();
    }

    #[TestDox('--property-maximum-shrinking-attempts with a value that is not a non-negative integer is ignored')]
    public function testPropertyMaximumShrinkingAttemptsIsIgnoredWhenValueIsNotANonNegativeInteger(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Option "--property-maximum-shrinking-attempts -1" ignored because "-1" is not a non-negative integer');

        $configuration = new Builder($emitter)->fromParameters(['--property-maximum-shrinking-attempts', '-1']);

        $this->assertFalse($configuration->hasPropertyMaximumShrinkingAttempts());
    }

    #[TestDox('--timeout')]
    public function testTimeout(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--timeout', '60']);

        $this->assertTrue($configuration->hasTimeout());
        $this->assertSame(60, $configuration->timeout());
    }

    public function testTimeoutMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasTimeout());

        $this->expectException(Exception::class);

        $configuration->timeout();
    }

    #[TestDox('--timeout with a value that is not a positive integer is ignored')]
    public function testTimeoutIsIgnoredWhenValueIsNotAPositiveInteger(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Option "--timeout 0" ignored because "0" is not a positive integer');

        $configuration = new Builder($emitter)->fromParameters(['--timeout', '0']);

        $this->assertFalse($configuration->hasTimeout());
    }

    #[TestDox('--details-limit <n>')]
    public function testDetailsLimit(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--details-limit', '2000']);

        $this->assertTrue($configuration->hasDetailsLimit());
        $this->assertSame(2000, $configuration->detailsLimit());
    }

    public function testDetailsLimitMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasDetailsLimit());

        $this->expectException(Exception::class);

        $configuration->detailsLimit();
    }

    #[TestDox('--details-limit with a value that is not a positive integer is ignored')]
    #[DataProvider('valuesThatAreNotPositiveIntegers')]
    public function testDetailsLimitIsIgnoredWhenValueIsNotAPositiveInteger(string $value): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with(sprintf('Option "--details-limit %s" ignored because "%s" is not a positive integer', $value, $value));

        $configuration = new Builder($emitter)->fromParameters(['--details-limit', $value]);

        $this->assertFalse($configuration->hasDetailsLimit());
    }

    public function testInvalidOption(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Unknown option "--invalid-option". Most similar options are --include-path, --configuration, --log-otr, --no-logging, --no-output');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--invalid-option']);
    }

    #[TestDox('--validate-configuration')]
    public function testValidateConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--validate-configuration']);

        $this->assertTrue($configuration->validateConfiguration());
    }

    public function testValidateConfigurationDefaultsToFalse(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->validateConfiguration());
    }

    #[TestDox('--show-effective-configuration')]
    public function testShowEffectiveConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--show-effective-configuration']);

        $this->assertTrue($configuration->showEffectiveConfiguration());
    }

    public function testShowEffectiveConfigurationDefaultsToFalse(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->showEffectiveConfiguration());
    }

    #[TestDox('--check-php-configuration')]
    public function testCheckPhpConfiguration(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--check-php-configuration']);

        $this->assertTrue($configuration->checkPhpConfiguration());
    }

    public function testCheckPhpConfigurationDefaultsToFalse(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->checkPhpConfiguration());
    }

    #[TestDox('--warn-when-php-is-not-configured-for-development')]
    public function testWarnWhenPhpIsNotConfiguredForDevelopment(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--warn-when-php-is-not-configured-for-development']);

        $this->assertTrue($configuration->hasWarnWhenPhpIsNotConfiguredForDevelopment());
        $this->assertTrue($configuration->warnWhenPhpIsNotConfiguredForDevelopment());
    }

    #[TestDox('--do-not-warn-when-php-is-not-configured-for-development')]
    public function testDoNotWarnWhenPhpIsNotConfiguredForDevelopment(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--do-not-warn-when-php-is-not-configured-for-development']);

        $this->assertTrue($configuration->hasWarnWhenPhpIsNotConfiguredForDevelopment());
        $this->assertFalse($configuration->warnWhenPhpIsNotConfiguredForDevelopment());
    }

    public function testWarnWhenPhpIsNotConfiguredForDevelopmentMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasWarnWhenPhpIsNotConfiguredForDevelopment());

        $this->expectException(Exception::class);

        $configuration->warnWhenPhpIsNotConfiguredForDevelopment();
    }

    #[TestDox('--require-coverage-contribution')]
    public function testRequireCoverageContribution(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['--require-coverage-contribution']);

        $this->assertTrue($configuration->hasRequireCoverageContribution());
        $this->assertTrue($configuration->requireCoverageContribution());
    }

    public function testRequireCoverageContributionMayNotBeConfigured(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters([]);

        $this->assertFalse($configuration->hasRequireCoverageContribution());

        $this->expectException(Exception::class);

        $configuration->requireCoverageContribution();
    }

    public function testCommandOptionsCannotBeUsedTogether(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Options --check-version and --help cannot be used together');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--check-version', '--help']);
    }

    public function testEmptyArgumentsAreIgnored(): void
    {
        $configuration = new Builder($this->createStub(Emitter::class))->fromParameters(['command', '', 'argument']);

        $this->assertSame(['argument'], $configuration->arguments());
    }

    #[TestDox('--group requires a non-empty value')]
    public function testOptionThatRequiresNonEmptyValueRejectsEmptyValue(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --group requires a non-empty value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--group', '']);
    }

    #[TestDox('--diff-context requires a numeric value')]
    public function testOptionThatRequiresPositiveIntegerValueRejectsValueThatIsNotNumeric(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --diff-context requires a positive integer value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--diff-context', 'not-a-number']);
    }

    #[TestDox('--diff-context requires a positive value')]
    public function testOptionThatRequiresPositiveIntegerValueRejectsValueThatIsNotPositive(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --diff-context requires a positive integer value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--diff-context', '0']);
    }

    #[TestDox('--triggering-tests-limit requires a numeric value')]
    public function testOptionThatRequiresNonNegativeIntegerValueRejectsValueThatIsNotNumeric(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --triggering-tests-limit requires a non-negative integer value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--triggering-tests-limit', 'not-a-number']);
    }

    #[TestDox('--triggering-tests-limit requires a non-negative value')]
    public function testOptionThatRequiresNonNegativeIntegerValueRejectsNegativeValue(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Option --triggering-tests-limit requires a non-negative integer value');

        new Builder($this->createStub(Emitter::class))->fromParameters(['--triggering-tests-limit', '-1']);
    }
}
