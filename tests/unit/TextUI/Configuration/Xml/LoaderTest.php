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
use const PHP_EOL;
use const PHP_VERSION;
use function define;
use function file_put_contents;
use function iterator_to_array;
use function realpath;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnorePhpunitDeprecations;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\ExecutionOrder\Order;
use PHPUnit\TextUI\Configuration\Configuration;
use SebastianBergmann\CodeCoverage\Report\Html\Colors;
use SebastianBergmann\CodeCoverage\Report\Thresholds;

#[CoversNamespace('PHPUnit\TextUI\XmlConfiguration')]
#[Medium]
#[Group('textui')]
#[Group('textui/configuration')]
#[Group('textui/configuration/xml')]
final class LoaderTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool|int|string}>
     */
    public static function configurationRootOptionsProvider(): array
    {
        return [
            'executionOrder default'             => ['executionOrder', 'default', []],
            'executionOrder random'              => ['executionOrder', 'random', [Order::Random]],
            'executionOrder reverse'             => ['executionOrder', 'reverse', [Order::Reverse]],
            'executionOrder duration-ascending'  => ['executionOrder', 'duration-ascending', [Order::DurationAscending]],
            'executionOrder duration-descending' => ['executionOrder', 'duration-descending', [Order::DurationDescending]],
            'executionOrder modified-ascending'  => ['executionOrder', 'modified-ascending', [Order::ModifiedAscending]],
            'executionOrder modified-descending' => ['executionOrder', 'modified-descending', [Order::ModifiedDescending]],
            'executionOrder size-ascending'      => ['executionOrder', 'size-ascending', [Order::SizeAscending]],
            'executionOrder size-descending'     => ['executionOrder', 'size-descending', [Order::SizeDescending]],
            'cacheDirectory absolute path'       => ['cacheDirectory', '/path/to/cache', '/path/to/cache'],
            'recordTestRunHistory=false'         => ['recordTestRunHistory', 'false', false],
            'recordTestRunHistory=true'          => ['recordTestRunHistory', 'true', true],
            'columns'                            => ['columns', 'max', 'max'],
            'stopOnFailure'                      => ['stopOnFailure', 'true', true],
            'stopOnWarning'                      => ['stopOnWarning', 'true', true],
            'stopOnIncomplete'                   => ['stopOnIncomplete', 'true', true],
            'stopOnRisky'                        => ['stopOnRisky', 'true', true],
            'stopOnSkipped'                      => ['stopOnSkipped', 'true', true],
            'failOnEmptyTestSuite'               => ['failOnEmptyTestSuite', 'true', true],
            'failOnWarning'                      => ['failOnWarning', 'true', true],
            'failOnRisky'                        => ['failOnRisky', 'true', true],
            'processIsolation'                   => ['processIsolation', 'true', true],
            'reverseDefectList'                  => ['reverseDefectList', 'true', true],
            'displayPropertyStatistics'          => ['displayPropertyStatistics', 'true', true],
            'diffContext'                        => ['diffContext', '5', 5],
            'triggeringTestsLimit'               => ['triggeringTestsLimit', '5', 5],
            'backupGlobals'                      => ['backupGlobals', 'true', true],
            'backupStaticProperties'             => ['backupStaticProperties', 'true', true],
            'beStrictAboutChangesToGlobalState'  => ['beStrictAboutChangesToGlobalState', 'true', true],
        ];
    }

    /**
     * @return non-empty-list<array{non-empty-string, non-empty-string}>
     */
    public static function rejectedExecutionOrderProvider(): array
    {
        return [
            'unknown value' => [
                'does-not-exist',
                'Unknown value "does-not-exist" for the executionOrder attribute',
            ],
            'depends' => [
                'depends',
                '"depends" is no longer supported for the executionOrder attribute, use the resolveDependencies="true" XML configuration attribute instead',
            ],
            'no-depends' => [
                'no-depends',
                '"no-depends" is no longer supported for the executionOrder attribute, use the resolveDependencies="false" XML configuration attribute instead',
            ],
            'duration' => [
                'duration',
                '"duration" is no longer supported for the executionOrder attribute, use "duration-ascending" instead',
            ],
            'size' => [
                'size',
                '"size" is no longer supported for the executionOrder attribute, use "size-ascending" instead',
            ],
            'more than one order' => [
                'random,reverse',
                'Cannot use more than one order for the executionOrder attribute: "random" and "reverse"',
            ],
        ];
    }

    /**
     * @return array<non-empty-string, array{non-empty-string, 'false'|'true'}>
     */
    public static function deprecatedAttributesForGlobalStateProvider(): array
    {
        return [
            'backupGlobals=false'                     => ['backupGlobals', 'false'],
            'backupGlobals=true'                      => ['backupGlobals', 'true'],
            'backupStaticProperties=false'            => ['backupStaticProperties', 'false'],
            'backupStaticProperties=true'             => ['backupStaticProperties', 'true'],
            'beStrictAboutChangesToGlobalState=false' => ['beStrictAboutChangesToGlobalState', 'false'],
            'beStrictAboutChangesToGlobalState=true'  => ['beStrictAboutChangesToGlobalState', 'true'],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function configurationThatContainsPhpCodeProvider(): array
    {
        return [
            'processing instruction'                         => ['<phpunit><?php print 1; ?></phpunit>'],
            'processing instruction, uppercase'              => ['<phpunit><?PHP print 1; ?></phpunit>'],
            'processing instruction, short opening tag'      => ['<phpunit><?print 1; ?></phpunit>'],
            'processing instruction before the root element' => ['<?php print 1; ?><phpunit/>'],
            'processing instruction after the root element'  => ['<phpunit/><?php print 1; ?>'],
            'comment'                                        => ['<phpunit><!-- <?php print 1; ?> --></phpunit>'],
            'comment, opening tag with echo'                 => ['<phpunit><!-- <?= 1 ?> --></phpunit>'],
            'comment, short opening tag'                     => ['<phpunit><!-- <? print 1; ?> --></phpunit>'],
            'CDATA section'                                  => ['<phpunit><testsuites><testsuite name="default"><file><![CDATA[<?php print 1; ?>]]></file></testsuite></testsuites></phpunit>'],
            'entity declaration'                             => ['<!DOCTYPE phpunit [<!ENTITY example "<?php print 1; ?>">]><phpunit/>'],
            'after an XML declaration'                       => ['<?xml version="1.0" encoding="UTF-8"?><phpunit><?php print 1; ?></phpunit>'],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function configurationThatDoesNotContainPhpCodeProvider(): array
    {
        return [
            'XML declaration'                       => ['<?xml version="1.0" encoding="UTF-8"?><phpunit/>'],
            'xml-model processing instruction'      => ['<?xml version="1.0" encoding="UTF-8"?><?xml-model href="phpunit.xsd"?><phpunit/>'],
            'xml-stylesheet processing instruction' => ['<?xml version="1.0" encoding="UTF-8"?><?xml-stylesheet href="phpunit.xsl"?><phpunit/>'],
            'escaped opening tag'                   => ['<phpunit><php><const name="example" value="&lt;?php print 1; ?&gt;"/></php></phpunit>'],
        ];
    }

    public function testExceptionIsThrownForNotExistingConfigurationFile(): void
    {
        $this->expectException(Exception::class);

        /* @noinspection UnusedFunctionResultInspection */
        $this->configuration('not_existing_file.xml');
    }

    public function testExceptionIsThrownForConfigurationFileThatDoesNotValidateAgainstAnySupportedSchema(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains("does not validate against any supported PHPUnit schema:\n");

        /* @noinspection UnusedFunctionResultInspection */
        $this->configuration('configuration_invalid_root_element.xml');
    }

    #[DataProvider('configurationThatContainsPhpCodeProvider')]
    public function testExceptionIsThrownForConfigurationFileThatContainsPhpCode(string $xml): void
    {
        $filename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';

        file_put_contents($filename, $xml);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('contains PHP code, which is not permitted');

        try {
            /* @noinspection UnusedFunctionResultInspection */
            new Loader($this->createStub(Emitter::class))->load($filename);
        } finally {
            unlink($filename);
        }
    }

    #[DataProvider('configurationThatDoesNotContainPhpCodeProvider')]
    public function testConfigurationFileThatDoesNotContainPhpCodeIsLoaded(string $xml): void
    {
        $filename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';

        file_put_contents($filename, $xml);

        try {
            $this->assertFalse(new Loader($this->createStub(Emitter::class))->load($filename)->hasValidationErrors());
        } finally {
            unlink($filename);
        }
    }

    public function testShouldReadColorsWhenTrueInConfigurationFile(): void
    {
        $phpunit = $this->configuration('configuration.colors.true.xml')->phpunit();

        $this->assertEquals(Configuration::COLOR_ALWAYS, $phpunit->colors());
    }

    public function testShouldReadColorsWhenFalseInConfigurationFile(): void
    {
        $phpunit = $this->configuration('configuration.colors.false.xml')->phpunit();

        $this->assertEquals(Configuration::COLOR_NEVER, $phpunit->colors());
    }

    public function testShouldReadColorsWhenEmptyInConfigurationFile(): void
    {
        $phpunit = $this->configuration('configuration.colors.empty.xml')->phpunit();

        $this->assertEquals(Configuration::COLOR_NEVER, $phpunit->colors());
    }

    public function testShouldReadColorsWhenInvalidInConfigurationFile(): void
    {
        $phpunit = $this->configuration('configuration.colors.invalid.xml')->phpunit();

        $this->assertEquals(Configuration::COLOR_NEVER, $phpunit->colors());
    }

    public function testInvalidConfigurationGeneratesValidationErrors(): void
    {
        $configuration = $this->configuration('configuration.colors.invalid.xml');

        $this->assertTrue($configuration->hasValidationErrors());
    }

    public function testShouldUseDefaultValuesForInvalidIntegers(): void
    {
        $phpunit = $this->configuration('configuration.columns.default.xml')->phpunit();

        $this->assertEquals(80, $phpunit->columns());
    }

    #[DataProvider('configurationRootOptionsProvider')]
    #[IgnorePhpunitDeprecations]
    public function testShouldParseXmlConfigurationRootAttributes(string $optionName, string $optionValue, array|bool|int|string $expected): void
    {
        $tmpFilename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . $optionName . uniqid('', true) . '.xml';
        $xml         = "<phpunit {$optionName}='{$optionValue}'></phpunit>" . PHP_EOL;
        file_put_contents($tmpFilename, $xml);

        $configuration = new Loader($this->createStub(Emitter::class))->load($tmpFilename);

        $this->assertFalse($configuration->hasValidationErrors());

        $this->assertEquals($expected, $configuration->phpunit()->{$optionName}());

        @unlink($tmpFilename);
    }

    #[DataProvider('deprecatedAttributesForGlobalStateProvider')]
    #[TestDox('Triggers a deprecation for $attribute="$value"')]
    public function testTriggersDeprecationForAttributeForGlobalState(string $attribute, string $value): void
    {
        $filename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . $attribute . uniqid('', true) . '.xml';

        file_put_contents($filename, "<phpunit {$attribute}='{$value}'></phpunit>\n");

        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitDeprecation')
            ->with('The "' . $attribute . '" attribute is deprecated and will be removed in PHPUnit 15.')
            ->seal();

        try {
            $configuration = new Loader($emitter)->load($filename);
        } finally {
            @unlink($filename);
        }

        $this->assertFalse($configuration->hasValidationErrors());
    }

    public function testShouldParseXmlConfigurationExecutionOrderWithDefectsAfterOrder(): void
    {
        $tmpFilename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';
        $xml         = "<phpunit executionOrder='duration-ascending,defects'></phpunit>" . PHP_EOL;
        file_put_contents($tmpFilename, $xml);

        $configuration = new Loader($this->createStub(Emitter::class))->load($tmpFilename);

        $this->assertFalse($configuration->hasValidationErrors());

        $this->assertSame(
            [Order::DurationAscending, Order::Defects],
            $configuration->phpunit()->executionOrder(),
        );

        @unlink($tmpFilename);
    }

    #[TestDox('Applies the strategies in the order in which they are written')]
    public function testAppliesTheStrategiesInTheOrderInWhichTheyAreWritten(): void
    {
        $tmpFilename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';
        $xml         = "<phpunit executionOrder='defects,duration-ascending'></phpunit>" . PHP_EOL;
        file_put_contents($tmpFilename, $xml);

        $configuration = new Loader($this->createStub(Emitter::class))->load($tmpFilename);

        $this->assertSame(
            [Order::Defects, Order::DurationAscending],
            $configuration->phpunit()->executionOrder(),
        );

        @unlink($tmpFilename);
    }

    /**
     * @param non-empty-string $value
     * @param non-empty-string $message
     */
    #[DataProvider('rejectedExecutionOrderProvider')]
    public function testRejectsUnsupportedExecutionOrder(string $value, string $message): void
    {
        $tmpFilename = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit.' . uniqid('', true) . '.xml';
        $xml         = "<phpunit executionOrder='" . $value . "'></phpunit>" . PHP_EOL;
        file_put_contents($tmpFilename, $xml);

        try {
            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains($message);

            new Loader($this->createStub(Emitter::class))->load($tmpFilename);
        } finally {
            @unlink($tmpFilename);
        }
    }

    public function testSourceConfigurationIsReadCorrectly(): void
    {
        $source = $this->configuration('configuration_codecoverage.xml')->source();

        $this->assertTrue($source->hasBaseline());
        $this->assertSame(realpath(__DIR__ . '/../../../../_files') . DIRECTORY_SEPARATOR . '.phpunit/baseline.xml', $source->baseline());

        $directory = iterator_to_array($source->includeDirectories(), false)[0];

        $this->assertSame('/path/to/files', $directory->path());
        $this->assertSame('', $directory->prefix());
        $this->assertSame('.php', $directory->suffix());

        $file = iterator_to_array($source->includeFiles(), false)[0];
        $this->assertSame('/path/to/file', $file->path());

        $file = iterator_to_array($source->includeFiles(), false)[1];
        $this->assertSame('/path/to/file', $file->path());

        $directory = iterator_to_array($source->excludeDirectories(), false)[0];
        $this->assertSame('/path/to/files', $directory->path());
        $this->assertSame('', $directory->prefix());
        $this->assertSame('.php', $directory->suffix());

        $file = iterator_to_array($source->excludeFiles(), false)[0];
        $this->assertSame('/path/to/file', $file->path());

        $this->assertSame(
            [
                'functions' => [
                    'PHPUnit\TestFixture\DeprecationTrigger\trigger_deprecation',
                ],
                'methods' => [
                    'PHPUnit\TestFixture\DeprecationTrigger\DeprecationTrigger::triggerDeprecation',
                ],
                'ignoreUndefinedTriggers' => false,
            ],
            $source->deprecationTriggers(),
        );

        $this->assertTrue($source->ignoreSelfDeprecations());
        $this->assertTrue($source->ignoreDirectDeprecations());
        $this->assertTrue($source->ignoreIndirectDeprecations());

        $this->assertSame(
            [
                'PHPUnit\TestFixture\IssueTriggerResolver\FirstResolver',
                'PHPUnit\TestFixture\IssueTriggerResolver\SecondResolver',
            ],
            $source->issueTriggerResolvers(),
        );
    }

    public function testTestImpactAnalysisConfigurationIsReadCorrectly(): void
    {
        $testImpactAnalysis = $this->configuration('configuration_test_impact_analysis.xml')->testImpactAnalysis();

        $directories = $testImpactAnalysis->watchedDirectories()->asArray();

        $this->assertCount(2, $directories);
        $this->assertSame(TEST_FILES_PATH . 'config', $directories[0]->path());
        $this->assertSame('', $directories[0]->prefix());
        $this->assertSame('.php', $directories[0]->suffix());
        $this->assertSame('/path/to/config', $directories[1]->path());
        $this->assertSame('services', $directories[1]->prefix());
        $this->assertSame('.yaml', $directories[1]->suffix());

        $files = $testImpactAnalysis->watchedFiles()->asArray();

        $this->assertCount(1, $files);
        $this->assertSame(TEST_FILES_PATH . '.env.testing', $files[0]->path());
    }

    public function testNothingIsWatchedForTestImpactAnalysisWhenNothingIsConfigured(): void
    {
        $testImpactAnalysis = $this->configuration('configuration_deprecation_filters.xml')->testImpactAnalysis();

        $this->assertCount(0, $testImpactAnalysis->watchedDirectories());
        $this->assertCount(0, $testImpactAnalysis->watchedFiles());
    }

    public function testWhereAddedFilesAreReachedThroughChangesIsReadCorrectly(): void
    {
        $addedFilesAreReachedThroughChanges = $this->configuration('configuration_added_files_are_reached_through_changes.xml')->testImpactAnalysis()->addedFilesAreReachedThroughChanges();

        $includeDirectories = $addedFilesAreReachedThroughChanges->includeDirectories()->asArray();

        $this->assertCount(1, $includeDirectories);
        $this->assertSame(TEST_FILES_PATH . 'app', $includeDirectories[0]->path());
        $this->assertSame('', $includeDirectories[0]->prefix());
        $this->assertSame('.php', $includeDirectories[0]->suffix());

        $includeFiles = $addedFilesAreReachedThroughChanges->includeFiles()->asArray();

        $this->assertCount(1, $includeFiles);
        $this->assertSame(TEST_FILES_PATH . 'bootstrap/helpers.php', $includeFiles[0]->path());

        $excludeDirectories = $addedFilesAreReachedThroughChanges->excludeDirectories()->asArray();

        $this->assertCount(1, $excludeDirectories);
        $this->assertSame(TEST_FILES_PATH . 'app/Listeners', $excludeDirectories[0]->path());
        $this->assertSame('Send', $excludeDirectories[0]->prefix());
        $this->assertSame('Listener.php', $excludeDirectories[0]->suffix());

        $excludeFiles = $addedFilesAreReachedThroughChanges->excludeFiles()->asArray();

        $this->assertCount(1, $excludeFiles);
        $this->assertSame(TEST_FILES_PATH . 'app/Kernel.php', $excludeFiles[0]->path());
    }

    public function testNoAddedFileIsReachedThroughChangesWhenNothingIsConfigured(): void
    {
        $addedFilesAreReachedThroughChanges = $this->configuration('configuration_deprecation_filters.xml')->testImpactAnalysis()->addedFilesAreReachedThroughChanges();

        $this->assertCount(0, $addedFilesAreReachedThroughChanges->includeDirectories());
        $this->assertCount(0, $addedFilesAreReachedThroughChanges->includeFiles());
        $this->assertCount(0, $addedFilesAreReachedThroughChanges->excludeDirectories());
        $this->assertCount(0, $addedFilesAreReachedThroughChanges->excludeFiles());
    }

    public function testDeprecationFiltersAreReadCorrectlyAndEmptyClassNamesAreIgnored(): void
    {
        $source = $this->configuration('configuration_deprecation_filters.xml')->source();

        $this->assertSame(
            [
                'PHPUnit\TestFixture\DeprecationFilter\FilterA',
            ],
            $source->deprecationFilters(),
        );
    }

    public function testBranchCoverageConfigurationIsReadCorrectly(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage_branchcoverage.xml')->codeCoverage();

        $this->assertTrue($codeCoverage->branchCoverage());
    }

    public function testClassViewForHtmlCodeCoverageReportCanBeDisabled(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage_html_classview.xml')->codeCoverage();

        $this->assertTrue($codeCoverage->hasHtml());
        $this->assertFalse($codeCoverage->html()->classView());
        $this->assertTrue($codeCoverage->html()->fileView());
    }

    public function testFileViewForHtmlCodeCoverageReportCanBeDisabled(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage_html_fileview.xml')->codeCoverage();

        $this->assertTrue($codeCoverage->hasHtml());
        $this->assertTrue($codeCoverage->html()->classView());
        $this->assertFalse($codeCoverage->html()->fileView());
    }

    public function testCodeCoverageConfigurationIsReadCorrectly(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage.xml')->codeCoverage();

        $this->assertFalse($codeCoverage->hasDriver());
        $this->assertTrue($codeCoverage->pathCoverage());
        $this->assertTrue($codeCoverage->includeUncoveredFiles());
        $this->assertTrue($codeCoverage->ignoreDeprecatedCodeUnits());
        $this->assertTrue($codeCoverage->disableCodeCoverageIgnore());

        $this->assertTrue($codeCoverage->hasClover());
        $this->assertSame(TEST_FILES_PATH . 'clover.xml', $codeCoverage->clover()->target()->path());

        $this->assertTrue($codeCoverage->hasOpenClover());
        $this->assertSame(TEST_FILES_PATH . 'openclover.xml', $codeCoverage->openClover()->target()->path());

        $this->assertTrue($codeCoverage->hasCobertura());
        $this->assertSame(TEST_FILES_PATH . 'cobertura.xml', $codeCoverage->cobertura()->target()->path());

        $this->assertTrue($codeCoverage->hasCrap4j());
        $this->assertSame(TEST_FILES_PATH . 'crap4j.xml', $codeCoverage->crap4j()->target()->path());

        $this->assertTrue($codeCoverage->hasJsonl());
        $this->assertSame(TEST_FILES_PATH . 'coverage-jsonl', $codeCoverage->jsonl()->target()->path());
        $this->assertTrue($codeCoverage->jsonl()->gapsOnly());

        $defaultColors     = Colors::default();
        $defaultThresholds = Thresholds::default();

        $this->assertTrue($codeCoverage->hasHtml());
        $this->assertSame(TEST_FILES_PATH . 'coverage', $codeCoverage->html()->target()->path());
        $this->assertTrue($codeCoverage->html()->classView());
        $this->assertTrue($codeCoverage->html()->fileView());
        $this->assertSame($defaultThresholds->lowUpperBound(), $codeCoverage->html()->lowUpperBound());
        $this->assertSame($defaultThresholds->highLowerBound(), $codeCoverage->html()->highLowerBound());
        $this->assertSame($defaultColors->successLow(), $codeCoverage->html()->colorSuccessLow());
        $this->assertSame($defaultColors->successLowDark(), $codeCoverage->html()->colorSuccessLowDark());
        $this->assertSame($defaultColors->successMedium(), $codeCoverage->html()->colorSuccessMedium());
        $this->assertSame($defaultColors->successMediumDark(), $codeCoverage->html()->colorSuccessMediumDark());
        $this->assertSame($defaultColors->successHigh(), $codeCoverage->html()->colorSuccessHigh());
        $this->assertSame($defaultColors->successHighDark(), $codeCoverage->html()->colorSuccessHighDark());
        $this->assertSame($defaultColors->successBar(), $codeCoverage->html()->colorSuccessBar());
        $this->assertSame($defaultColors->successBarDark(), $codeCoverage->html()->colorSuccessBarDark());
        $this->assertSame($defaultColors->warning(), $codeCoverage->html()->colorWarning());
        $this->assertSame($defaultColors->warningDark(), $codeCoverage->html()->colorWarningDark());
        $this->assertSame($defaultColors->warningBar(), $codeCoverage->html()->colorWarningBar());
        $this->assertSame($defaultColors->warningBarDark(), $codeCoverage->html()->colorWarningBarDark());
        $this->assertSame($defaultColors->danger(), $codeCoverage->html()->colorDanger());
        $this->assertSame($defaultColors->dangerDark(), $codeCoverage->html()->colorDangerDark());
        $this->assertSame($defaultColors->dangerBar(), $codeCoverage->html()->colorDangerBar());
        $this->assertSame($defaultColors->dangerBarDark(), $codeCoverage->html()->colorDangerBarDark());
        $this->assertSame($defaultColors->breadcrumbs(), $codeCoverage->html()->colorBreadcrumbs());
        $this->assertSame($defaultColors->breadcrumbsDark(), $codeCoverage->html()->colorBreadcrumbsDark());
        $this->assertFalse($codeCoverage->html()->hasCustomCssFile());

        $this->assertTrue($codeCoverage->hasPhp());
        $this->assertSame(TEST_FILES_PATH . 'coverage.php', $codeCoverage->php()->target()->path());

        $this->assertTrue($codeCoverage->hasText());
        $this->assertSame(TEST_FILES_PATH . 'coverage.txt', $codeCoverage->text()->target()->path());
        $this->assertFalse($codeCoverage->text()->showUncoveredFiles());
        $this->assertTrue($codeCoverage->text()->showOnlySummary());

        $this->assertTrue($codeCoverage->hasXml());
        $this->assertSame(TEST_FILES_PATH . 'coverage', $codeCoverage->xml()->target()->path());
    }

    public function testCodeCoverageDriverConfigurationIsReadCorrectly(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage_driver.xml')->codeCoverage();

        $this->assertTrue($codeCoverage->hasDriver());
        $this->assertSame('My\Custom\Driver', $codeCoverage->driver());
    }

    public function testCodeCoverageDriverAccessorThrowsWhenNotConfigured(): void
    {
        $codeCoverage = $this->configuration('configuration_codecoverage.xml')->codeCoverage();

        $this->assertFalse($codeCoverage->hasDriver());

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('Code Coverage driver has not been configured');

        $codeCoverage->driver();
    }

    public function testEmptyElementsAndAttributesAreIgnored(): void
    {
        $configuration = $this->configuration('configuration_edge_case_values.xml');

        $source = $configuration->source();

        $this->assertCount(1, $source->includeDirectories());
        $this->assertSame('Fixture', $source->includeDirectories()->asArray()[0]->prefix());

        $this->assertSame(
            ['PHPUnit\TestFixture\DeprecationTrigger\trigger_deprecation'],
            $source->deprecationTriggers()['functions'],
        );

        $this->assertSame(
            ['PHPUnit\TestFixture\DeprecationTrigger\DeprecationTrigger::triggerDeprecation'],
            $source->deprecationTriggers()['methods'],
        );

        $this->assertSame([], $source->issueTriggerResolvers());

        $this->assertCount(1, $configuration->groups()->include());
        $this->assertCount(1, $configuration->groups()->exclude());

        $this->assertCount(1, $configuration->php()->iniSettings());
        $this->assertCount(1, $configuration->php()->constants());
        $this->assertCount(1, $configuration->php()->globalVariables());

        $testSuite = $configuration->testSuite()->asArray()[0];

        $this->assertCount(1, $testSuite->directories());
        $this->assertCount(1, $testSuite->files());
        $this->assertSame(['first', 'second'], $testSuite->directories()->asArray()[0]->groups());
        $this->assertSame(['first', 'second'], $testSuite->files()->asArray()[0]->groups());
    }

    public function testInvalidValuesForNumericAttributesAreReplacedWithDefaultValues(): void
    {
        $configuration = $this->configuration('configuration_edge_case_values.xml');

        $this->assertSame(50, $configuration->codeCoverage()->html()->lowUpperBound());
        $this->assertSame(10, $configuration->phpunit()->timeoutForMediumTests());
        $this->assertSame(0, $configuration->phpunit()->shortenArraysForExportThreshold());
    }

    public function testEmptyColorAttributeIsReplacedWithDefaultValue(): void
    {
        $html = $this->configuration('configuration_edge_case_values.xml')->codeCoverage()->html();

        $this->assertSame('#123456', $html->colorSuccessLow());
        $this->assertNotSame('', $html->colorSuccessLowDark());
    }

    public function testEmptyCustomCssFileAttributeIsIgnored(): void
    {
        $this->assertFalse(
            $this->configuration('configuration_edge_case_values.xml')->codeCoverage()->html()->hasCustomCssFile(),
        );
    }

    public function testDependencyResolutionCanBeDisabled(): void
    {
        $this->assertFalse(
            $this->configuration('configuration_edge_case_values.xml')->phpunit()->resolveDependencies(),
        );
    }

    public function testReseedingOfRandomNumberGeneratorsCanBeEnabled(): void
    {
        $phpunit = $this->configuration('configuration_reseed_random_number_generators.xml')->phpunit();

        $this->assertTrue($phpunit->hasReseedRandomNumberGenerators());
        $this->assertTrue($phpunit->reseedRandomNumberGenerators());
    }

    public function testReseedingOfRandomNumberGeneratorsCanBeDisabled(): void
    {
        $phpunit = $this->configuration('configuration_do_not_reseed_random_number_generators.xml')->phpunit();

        $this->assertTrue($phpunit->hasReseedRandomNumberGenerators());
        $this->assertFalse($phpunit->reseedRandomNumberGenerators());
    }

    public function testReseedingOfRandomNumberGeneratorsMayNotBeConfigured(): void
    {
        $phpunit = $this->configuration('configuration_empty.xml')->phpunit();

        $this->assertFalse($phpunit->hasReseedRandomNumberGenerators());

        $this->expectException(Exception::class);

        $phpunit->reseedRandomNumberGenerators();
    }

    public function testBackupOfStaticPropertiesCanBeEnabled(): void
    {
        $this->assertTrue(
            $this->configuration('configuration_edge_case_values.xml')->phpunit()->backupStaticProperties(),
        );
    }

    public function testNonNumericValuesForNumericAttributesAreReplacedWithDefaultValues(): void
    {
        $configuration = $this->configuration('configuration_non_numeric_values.xml');

        $this->assertSame(1, $configuration->phpunit()->defaultTimeLimit());
        $this->assertSame(1, $configuration->phpunit()->timeoutForSmallTests());
    }

    #[RunInSeparateProcess]
    public function testAbsolutePathOnWindowsIsNotResolvedRelativeToConfigurationFile(): void
    {
        define('PHP_WINDOWS_VERSION_BUILD', 1);

        $this->assertSame(
            'C:\\Temp\\clover.xml',
            $this->configuration('configuration_windows_path.xml')->codeCoverage()->clover()->target()->path(),
        );
    }

    public function testConfigurationLoadedFromFileWasLoadedFromFile(): void
    {
        $configuration = $this->configuration('configuration.xml');

        $this->assertTrue($configuration->wasLoadedFromFile());
    }

    public function testDefaultConfigurationWasNotLoadedFromFile(): void
    {
        $configuration = DefaultConfiguration::create();

        $this->assertFalse($configuration->wasLoadedFromFile());
    }

    public function testGroupConfigurationIsReadCorrectly(): void
    {
        $groups = $this->configuration('configuration.xml')->groups();

        $this->assertSame(['name'], $groups->include()->asArrayOfStrings());
        $this->assertSame(['name'], $groups->exclude()->asArrayOfStrings());
    }

    public function testPropertyBasedTestingConfigurationIsReadCorrectly(): void
    {
        $propertyBasedTesting = $this->configuration('configuration.xml')->propertyBasedTesting();

        $this->assertSame(500, $propertyBasedTesting->examples());
        $this->assertSame(10, $propertyBasedTesting->examplesMultiplier());
        $this->assertSame(50, $propertyBasedTesting->maximumShrinkingAttempts());
        $this->assertSame(5, $propertyBasedTesting->examplesCheckedUntilHealthIsAssumed());
        $this->assertSame(25, $propertyBasedTesting->maximumRejectedExamplesUntilHealthIsAssumed());
        $this->assertSame(15, $propertyBasedTesting->maximumTooLargeExamplesUntilHealthIsAssumed());
    }

    public function testPropertyBasedTestingConfigurationHasDefaults(): void
    {
        $propertyBasedTesting = $this->configuration('configuration_empty.xml')->propertyBasedTesting();

        $this->assertSame(100, $propertyBasedTesting->examples());
        $this->assertSame(1, $propertyBasedTesting->examplesMultiplier());
        $this->assertSame(1000, $propertyBasedTesting->maximumShrinkingAttempts());
        $this->assertSame(10, $propertyBasedTesting->examplesCheckedUntilHealthIsAssumed());
        $this->assertSame(50, $propertyBasedTesting->maximumRejectedExamplesUntilHealthIsAssumed());
        $this->assertSame(20, $propertyBasedTesting->maximumTooLargeExamplesUntilHealthIsAssumed());
    }

    public function testExtensionConfigurationIsReadCorrectly(): void
    {
        $extensions = $this->configuration('configuration.xml')->extensions();

        $this->assertCount(1, $extensions->asArray());

        $extension = $extensions->asArray()[0];

        $this->assertSame('MyExtension', $extension->className());

        $this->assertSame(
            [
                'foo' => 'bar',
                'bar' => 'foo',
            ],
            $extension->parameters(),
        );
    }

    public function testLoggingConfigurationIsReadCorrectly(): void
    {
        $logging = $this->configuration('configuration_logging.xml')->logging();

        $this->assertTrue($logging->hasJson());
        $this->assertSame(TEST_FILES_PATH . 'result.json', $logging->json()->target()->path());

        $this->assertTrue($logging->hasJunit());
        $this->assertSame(TEST_FILES_PATH . 'junit.xml', $logging->junit()->target()->path());

        $this->assertTrue($logging->hasOtr());
        $this->assertSame(TEST_FILES_PATH . 'otr.xml', $logging->otr()->target()->path());
        $this->assertTrue($logging->otr()->includeGitInformation());

        $this->assertTrue($logging->hasTeamCity());
        $this->assertSame(TEST_FILES_PATH . 'teamcity.txt', $logging->teamCity()->target()->path());

        $this->assertTrue($logging->hasTestDoxHtml());
        $this->assertSame(TEST_FILES_PATH . 'testdox.html', $logging->testDoxHtml()->target()->path());

        $this->assertTrue($logging->hasTestDoxText());
        $this->assertSame(TEST_FILES_PATH . 'testdox.txt', $logging->testDoxText()->target()->path());
    }

    public function testPHPConfigurationIsReadCorrectly(): void
    {
        $php = $this->configuration('configuration.xml')->php();

        $this->assertSame(TEST_FILES_PATH . '.', $php->includePaths()->asArray()[0]->path());
        $this->assertSame('/path/to/lib', $php->includePaths()->asArray()[1]->path());

        $this->assertSame('highlight.keyword', $php->iniSettings()->asArray()[0]->name());
        $this->assertSame('#123456', $php->iniSettings()->asArray()[0]->value());

        $this->assertSame('FOO', $php->constants()->asArray()[0]->name());
        $this->assertFalse($php->constants()->asArray()[0]->value());
        $this->assertSame('BAR', $php->constants()->asArray()[1]->name());
        $this->assertTrue($php->constants()->asArray()[1]->value());

        $this->assertSame('foo', $php->globalVariables()->asArray()[0]->name());
        $this->assertFalse($php->globalVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->postVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->postVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->getVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->getVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->cookieVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->cookieVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->serverVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->serverVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->filesVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->filesVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->requestVariables()->asArray()[0]->name());
        $this->assertSame('bar', $php->requestVariables()->asArray()[0]->value());

        $this->assertSame('foo', $php->envVariables()->asArray()[0]->name());
        $this->assertTrue($php->envVariables()->asArray()[0]->value());
        $this->assertFalse($php->envVariables()->asArray()[0]->force());

        $this->assertSame('foo_force', $php->envVariables()->asArray()[1]->name());
        $this->assertSame('forced', $php->envVariables()->asArray()[1]->value());
        $this->assertTrue($php->envVariables()->asArray()[1]->force());

        $this->assertSame('bar', $php->envVariables()->asArray()[2]->name());
        $this->assertSame('true', $php->envVariables()->asArray()[2]->value());
        $this->assertFalse($php->envVariables()->asArray()[2]->force());
    }

    public function testPHPUnitConfigurationIsReadCorrectly(): void
    {
        $phpunit = $this->configuration('configuration.xml')->phpunit();

        $this->assertTrue($phpunit->backupGlobals());
        $this->assertFalse($phpunit->backupStaticProperties());
        $this->assertFalse($phpunit->beStrictAboutChangesToGlobalState());
        $this->assertSame('/path/to/bootstrap.php', $phpunit->bootstrap());
        $this->assertSame(80, $phpunit->columns());
        $this->assertSame('never', $phpunit->colors());
        $this->assertFalse($phpunit->stderr());
        $this->assertFalse($phpunit->requireCoverageMetadata());
        $this->assertSame(0, $phpunit->stopOnFailure());
        $this->assertSame(0, $phpunit->stopOnWarning());
        $this->assertFalse($phpunit->beStrictAboutTestsThatDoNotTestAnything());
        $this->assertFalse($phpunit->beStrictAboutCoverageMetadata());
        $this->assertFalse($phpunit->beStrictAboutOutputDuringTests());
        $this->assertSame(123, $phpunit->defaultTimeLimit());
        $this->assertSame(7, $phpunit->diffContext());
        $this->assertSame(3, $phpunit->triggeringTestsLimit());
        $this->assertFalse($phpunit->enforceTimeLimit());
        $this->assertSame('My Test Suite', $phpunit->defaultTestSuite());
        $this->assertSame(1, $phpunit->timeoutForSmallTests());
        $this->assertSame(10, $phpunit->timeoutForMediumTests());
        $this->assertSame(60, $phpunit->timeoutForLargeTests());
        $this->assertFalse($phpunit->failOnEmptyTestSuite());
        $this->assertFalse($phpunit->failOnIncomplete());
        $this->assertFalse($phpunit->failOnRisky());
        $this->assertFalse($phpunit->failOnSkipped());
        $this->assertFalse($phpunit->failOnWarning());
        $this->assertSame([], $phpunit->executionOrder());
        $this->assertTrue($phpunit->resolveDependencies());
        $this->assertTrue($phpunit->controlGarbageCollector());
        $this->assertSame(1000, $phpunit->numberOfTestsBeforeGarbageCollection());
        $this->assertSame(50, $phpunit->numberOfTestClassesBeforeWorkerRecycling());
        $this->assertSame(10, $phpunit->shortenArraysForExportThreshold());
        $this->assertTrue($phpunit->warnWhenPhpIsNotConfiguredForDevelopment());
    }

    public function test_TestDox_configuration_is_parsed_correctly(): void
    {
        $configuration = $this->configuration('configuration_testdox.xml')->phpunit();

        $this->assertTrue($configuration->testdoxPrinter());
        $this->assertTrue($configuration->testdoxPrinterSummary());
    }

    public function testConfigurationForSingleTestSuiteCanBeLoaded(): void
    {
        $testSuites = $this->configuration('configuration_testsuite.xml')->testSuite();

        $this->assertCount(1, $testSuites);

        $first = $testSuites->asArray()[0];
        $this->assertSame('first', $first->name());
        $this->assertCount(1, $first->directories());
        $this->assertSame(TEST_FILES_PATH . 'tests/first', $first->directories()->asArray()[0]->path());
        $this->assertSame('', $first->directories()->asArray()[0]->prefix());
        $this->assertSame('Test.php', $first->directories()->asArray()[0]->suffix());
        $this->assertSame(PHP_VERSION, $first->directories()->asArray()[0]->phpVersion());
        $this->assertSame('>=', $first->directories()->asArray()[0]->phpVersionOperator()->asString());
        $this->assertCount(0, $first->files());
        $this->assertCount(0, $first->exclude());
    }

    public function testConfigurationForMultipleTestSuitesCanBeLoaded(): void
    {
        $testSuites = $this->configuration('configuration_testsuites.xml')->testSuite();

        $this->assertCount(2, $testSuites);

        $first = $testSuites->asArray()[0];
        $this->assertSame('first', $first->name());
        $this->assertCount(1, $first->directories());
        $this->assertSame(TEST_FILES_PATH . 'tests/first', $first->directories()->asArray()[0]->path());
        $this->assertSame('', $first->directories()->asArray()[0]->prefix());
        $this->assertSame('Test.php', $first->directories()->asArray()[0]->suffix());
        $this->assertSame(PHP_VERSION, $first->directories()->asArray()[0]->phpVersion());
        $this->assertSame('>=', $first->directories()->asArray()[0]->phpVersionOperator()->asString());
        $this->assertCount(0, $first->files());
        $this->assertCount(0, $first->exclude());
        $this->assertSame(['foo'], $first->directories()->asArray()[0]->groups());

        $second = $testSuites->asArray()[1];
        $this->assertSame('second', $second->name());
        $this->assertSame(TEST_FILES_PATH . 'tests/second', $second->directories()->asArray()[0]->path());
        $this->assertSame('test', $second->directories()->asArray()[0]->prefix());
        $this->assertSame('.phpt', $second->directories()->asArray()[0]->suffix());
        $this->assertSame('1.2.3', $second->directories()->asArray()[0]->phpVersion());
        $this->assertSame('==', $second->directories()->asArray()[0]->phpVersionOperator()->asString());
        $this->assertCount(1, $second->files());
        $this->assertSame(TEST_FILES_PATH . 'tests/file.php', $second->files()->asArray()[0]->path());
        $this->assertSame('4.5.6', $second->files()->asArray()[0]->phpVersion());
        $this->assertSame('!=', $second->files()->asArray()[0]->phpVersionOperator()->asString());
        $this->assertCount(1, $second->exclude());
        $this->assertSame(TEST_FILES_PATH . 'tests/second/_files', $second->exclude()->asArray()[0]->path());
        $this->assertSame(['bar'], $second->directories()->asArray()[0]->groups());
        $this->assertSame(['baz'], $second->files()->asArray()[0]->groups());
    }

    private function configuration(string $filename): LoadedFromFileConfiguration
    {
        return new Loader($this->createStub(Emitter::class))->load(TEST_FILES_PATH . $filename);
    }
}
