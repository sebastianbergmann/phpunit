<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Metadata;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Version\ComparisonRequirement;
use PHPUnit\Util\VersionComparisonOperator;
use stdClass;

#[CoversClass(MetadataCollection::class)]
#[CoversClass(MetadataCollectionIterator::class)]
#[UsesClass(After::class)]
#[UsesClass(AfterClass::class)]
#[UsesClass(BackupGlobals::class)]
#[UsesClass(BackupStaticProperties::class)]
#[UsesClass(Before::class)]
#[UsesClass(BeforeClass::class)]
#[UsesClass(CoversClass::class)]
#[UsesClass(CoversFunction::class)]
#[UsesClass(CoversMethod::class)]
#[UsesClass(CoversNothing::class)]
#[UsesClass(DataProvider::class)]
#[UsesClass(DataProviderClosure::class)]
#[UsesClass(DependsOnClass::class)]
#[UsesClass(DependsOnMethod::class)]
#[UsesClass(DisableReturnValueGenerationForTestDoubles::class)]
#[UsesClass(DoesNotPerformAssertions::class)]
#[UsesClass(DoNotRunInParallel::class)]
#[UsesClass(Group::class)]
#[UsesClass(Metadata::class)]
#[UsesClass(PostCondition::class)]
#[UsesClass(PreCondition::class)]
#[UsesClass(PreserveGlobalState::class)]
#[UsesClass(Repeat::class)]
#[UsesClass(RequiresFunction::class)]
#[UsesClass(RequiresMethod::class)]
#[UsesClass(RequiresOperatingSystem::class)]
#[UsesClass(RequiresOperatingSystemFamily::class)]
#[UsesClass(RequiresPhp::class)]
#[UsesClass(RequiresPhpExtension::class)]
#[UsesClass(RequiresPhpunit::class)]
#[UsesClass(RequiresPhpunitExtension::class)]
#[UsesClass(RequiresEnvironmentVariable::class)]
#[UsesClass(RequiresSetting::class)]
#[UsesClass(RunInSeparateProcess::class)]
#[UsesClass(RunTestsInParallel::class)]
#[UsesClass(RunTestsInSeparateProcesses::class)]
#[UsesClass(Test::class)]
#[UsesClass(TestDox::class)]
#[UsesClass(TestWith::class)]
#[UsesClass(UsesClass::class)]
#[UsesClass(UsesFunction::class)]
#[Small]
#[Group('metadata')]
final class MetadataCollectionTest extends TestCase
{
    public function testCanBeEmpty(): void
    {
        $collection = MetadataCollection::fromArray([]);

        $this->assertCount(0, $collection);
        $this->assertTrue($collection->isEmpty());
        $this->assertFalse($collection->isNotEmpty());
    }

    public function testCanBeCreatedFromArray(): void
    {
        $metadata = Metadata::test();

        $collection = MetadataCollection::fromArray([$metadata]);

        $this->assertContains($metadata, $collection);
    }

    public function testIsCountable(): void
    {
        $metadata = Metadata::test();

        $collection = MetadataCollection::fromArray([$metadata]);

        $this->assertCount(1, $collection);
        $this->assertFalse($collection->isEmpty());
        $this->assertTrue($collection->isNotEmpty());
    }

    public function testIsIterable(): void
    {
        $metadata = Metadata::test();

        foreach (MetadataCollection::fromArray([$metadata]) as $key => $value) {
            $this->assertSame(0, $key);
            $this->assertSame($metadata, $value);
        }
    }

    public function testCanBeMerged(): void
    {
        $a = MetadataCollection::fromArray([Metadata::before(0)]);
        $b = MetadataCollection::fromArray([Metadata::after(0)]);
        $c = $a->mergeWith($b);

        $this->assertCount(2, $c);
        $this->assertTrue($c->asArray()[0]->isBefore());
        $this->assertTrue($c->asArray()[1]->isAfter());
    }

    public function test_Can_be_filtered_for_class_level_metadata(): void
    {
        $collection = MetadataCollection::fromArray(
            [
                Metadata::coversClass(''),
                Metadata::ignoreDeprecationsOnMethod(),
            ],
        );

        $this->assertCount(2, $collection);

        $this->assertCount(1, $collection->isClassLevel());
        $this->assertTrue($collection->isClassLevel()->asArray()[0]->isClassLevel());

        $this->assertCount(1, $collection->isMethodLevel());
        $this->assertTrue($collection->isMethodLevel()->asArray()[0]->isMethodLevel());
    }

    public function test_Can_be_filtered_for_AfterClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isAfterClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isAfterClass());
    }

    public function test_Can_be_filtered_for_After(): void
    {
        $collection = $this->collectionWithOneOfEach()->isAfter();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isAfter());
    }

    public function test_Can_be_filtered_for_AllowMockObjectsWithoutExpectations(): void
    {
        $collection = $this->collectionWithOneOfEach()->isAllowMockObjectsWithoutExpectations();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isAllowMockObjectsWithoutExpectations());
    }

    public function test_Can_be_filtered_for_BackupGlobals(): void
    {
        $collection = $this->collectionWithOneOfEach()->isBackupGlobals();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isBackupGlobals());
    }

    public function test_Can_be_filtered_for_BackupStaticProperties(): void
    {
        $collection = $this->collectionWithOneOfEach()->isBackupStaticProperties();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isBackupStaticProperties());
    }

    public function test_Can_be_filtered_for_BeforeClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isBeforeClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isBeforeClass());
    }

    public function test_Can_be_filtered_for_Before(): void
    {
        $collection = $this->collectionWithOneOfEach()->isBefore();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isBefore());
    }

    public function test_Can_be_filtered_for_CoversNamespace(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversNamespace();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversNamespace());
    }

    public function test_Can_be_filtered_for_CoversClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversClass());
    }

    public function test_Can_be_filtered_for_CoversClassesThatExtendClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversClassesThatExtendClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversClassesThatExtendClass());
    }

    public function test_Can_be_filtered_for_CoversClassesThatImplementInterface(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversClassesThatImplementInterface();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversClassesThatImplementInterface());
    }

    public function test_Can_be_filtered_for_CoversTrait(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversTrait();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversTrait());
    }

    public function test_Can_be_filtered_for_CoversFunction(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversFunction();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversFunction());
    }

    public function test_Can_be_filtered_for_CoversMethod(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversMethod();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversMethod());
    }

    public function test_Can_be_filtered_for_CoversFile(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversFile();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversFile());
    }

    public function test_Can_be_filtered_for_UsesFixture(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesFixture();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesFixture());
    }

    public function test_Can_be_filtered_for_CoversDirectory(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversDirectory();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversDirectory());
    }

    public function test_Can_be_filtered_for_CoversDirectoryRecursively(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversDirectoryRecursively();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversDirectoryRecursively());
    }

    public function test_Can_be_filtered_for_CoversNothing(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCoversNothing();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCoversNothing());
    }

    public function test_Can_be_filtered_for_DataProvider(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDataProvider();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDataProvider());
    }

    public function test_Can_be_filtered_for_DataProviderClosure(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDataProviderClosure();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDataProviderClosure());
    }

    public function test_Can_be_filtered_for_Depends(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDepends();

        $this->assertCount(2, $collection);
        $this->assertTrue($collection->asArray()[0]->isDependsOnClass());
        $this->assertTrue($collection->asArray()[1]->isDependsOnMethod());
    }

    public function test_Can_be_filtered_for_DependsOnClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDependsOnClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDependsOnClass());
    }

    public function test_Can_be_filtered_for_DependsOnMethod(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDependsOnMethod();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDependsOnMethod());
    }

    public function test_Can_be_filtered_for_DisableReturnValueGenerationForTestDoubles(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDisableReturnValueGenerationForTestDoubles();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDisableReturnValueGenerationForTestDoubles());
    }

    public function test_Can_be_filtered_for_DoesNotPerformAssertions(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDoesNotPerformAssertions();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDoesNotPerformAssertions());
    }

    public function test_Can_be_filtered_for_DoNotRunInParallel(): void
    {
        $collection = $this->collectionWithOneOfEach()->isDoNotRunInParallel();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isDoNotRunInParallel());
    }

    public function test_Can_be_filtered_for_ExcludeGlobalVariableFromBackup(): void
    {
        $collection = $this->collectionWithOneOfEach()->isExcludeGlobalVariableFromBackup();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isExcludeGlobalVariableFromBackup());
    }

    public function test_Can_be_filtered_for_ExcludeStaticPropertyFromBackup(): void
    {
        $collection = $this->collectionWithOneOfEach()->isExcludeStaticPropertyFromBackup();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isExcludeStaticPropertyFromBackup());
    }

    public function test_Can_be_filtered_for_Group(): void
    {
        $collection = $this->collectionWithOneOfEach()->isGroup();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isGroup());
    }

    public function test_Can_be_filtered_for_IgnoreDeprecations(): void
    {
        $collection = $this->collectionWithOneOfEach()->isIgnoreDeprecations();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isIgnoreDeprecations());
    }

    public function test_Can_be_filtered_for_IgnorePhpunitDeprecations(): void
    {
        $collection = $this->collectionWithOneOfEach()->isIgnorePhpunitDeprecations();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isIgnorePhpunitDeprecations());
    }

    public function test_Can_be_filtered_for_IgnorePhpunitWarnings(): void
    {
        $collection = $this->collectionWithOneOfEach()->isIgnorePhpunitWarnings();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isIgnorePhpunitWarnings());
    }

    public function test_Can_be_filtered_for_PostCondition(): void
    {
        $collection = $this->collectionWithOneOfEach()->isPostCondition();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isPostCondition());
    }

    public function test_Can_be_filtered_for_PreCondition(): void
    {
        $collection = $this->collectionWithOneOfEach()->isPreCondition();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isPreCondition());
    }

    public function test_Can_be_filtered_for_PreserveGlobalState(): void
    {
        $collection = $this->collectionWithOneOfEach()->isPreserveGlobalState();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isPreserveGlobalState());
    }

    public function test_Can_be_filtered_for_RequiresMethod(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresMethod();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresMethod());
    }

    public function test_Can_be_filtered_for_RequiresClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresClass());
    }

    public function test_Can_be_filtered_for_RequiresFunction(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresFunction();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresFunction());
    }

    public function test_Can_be_filtered_for_RequiresOperatingSystemFamily(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresOperatingSystemFamily();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresOperatingSystemFamily());
    }

    public function test_Can_be_filtered_for_RequiresOperatingSystem(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresOperatingSystem();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresOperatingSystem());
    }

    public function test_Can_be_filtered_for_RequiresPhpExtension(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresPhpExtension();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresPhpExtension());
    }

    public function test_Can_be_filtered_for_RequiresPhp(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresPhp();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresPhp());
    }

    public function test_Can_be_filtered_for_RequiresPhpunit(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresPhpunit();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresPhpunit());
    }

    public function test_Can_be_filtered_for_RequiresPhpunitExtension(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresPhpunitExtension();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresPhpunitExtension());
    }

    public function test_Can_be_filtered_for_RequiresEnvironmentVariable(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresEnvironmentVariable();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresEnvironmentVariable());
    }

    public function test_Can_be_filtered_for_WithEnvironmentVariable(): void
    {
        $collection = $this->collectionWithOneOfEach()->isWithEnvironmentVariable();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isWithEnvironmentVariable());
    }

    public function test_Can_be_filtered_for_RequiresSetting(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequiresSetting();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequiresSetting());
    }

    public function test_Can_be_filtered_for_RunInSeparateProcess(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRunInSeparateProcess();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRunInSeparateProcess());
    }

    public function test_Can_be_filtered_for_RunTestsInParallel(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRunTestsInParallel();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRunTestsInParallel());
    }

    public function test_Can_be_filtered_for_RunTestsInSeparateProcesses(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRunTestsInSeparateProcesses();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRunTestsInSeparateProcesses());
    }

    public function test_Can_be_filtered_for_TestDox(): void
    {
        $collection = $this->collectionWithOneOfEach()->isTestDox();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isTestDox());
    }

    public function test_Can_be_filtered_for_CounterexampleFormatter(): void
    {
        $collection = $this->collectionWithOneOfEach()->isCounterexampleFormatter();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isCounterexampleFormatter());
    }

    public function test_Can_be_filtered_for_TestDoxFormatter(): void
    {
        $collection = $this->collectionWithOneOfEach()->isTestDoxFormatter();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isTestDoxFormatter());
    }

    public function test_Can_be_filtered_for_Test(): void
    {
        $collection = $this->collectionWithOneOfEach()->isTest();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isTest());
    }

    public function test_Can_be_filtered_for_TestWith(): void
    {
        $collection = $this->collectionWithOneOfEach()->isTestWith();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isTestWith());
    }

    public function test_Can_be_filtered_for_UsesNamespace(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesNamespace();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesNamespace());
    }

    public function test_Can_be_filtered_for_UsesClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesClass());
    }

    public function test_Can_be_filtered_for_UsesClassesThatExtendClass(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesClassesThatExtendClass();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesClassesThatExtendClass());
    }

    public function test_Can_be_filtered_for_UsesClassesThatImplementInterface(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesClassesThatImplementInterface();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesClassesThatImplementInterface());
    }

    public function test_Can_be_filtered_for_UsesTrait(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesTrait();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesTrait());
    }

    public function test_Can_be_filtered_for_UsesFunction(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesFunction();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesFunction());
    }

    public function test_Can_be_filtered_for_UsesMethod(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesMethod();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesMethod());
    }

    public function test_Can_be_filtered_for_UsesFile(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesFile();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesFile());
    }

    public function test_Can_be_filtered_for_UsesDirectory(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesDirectory();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesDirectory());
    }

    public function test_Can_be_filtered_for_UsesDirectoryRecursively(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUsesDirectoryRecursively();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUsesDirectoryRecursively());
    }

    public function test_Can_be_filtered_for_Repeat(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRepeat();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRepeat());
    }

    public function test_Can_be_filtered_for_Retry(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRetry();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRetry());
    }

    public function test_Can_be_filtered_for_ForAll(): void
    {
        $collection = $this->collectionWithOneOfEach()->isForAll();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isForAll());
    }

    public function test_Can_be_filtered_for_GeneratorFor(): void
    {
        $collection = $this->collectionWithOneOfEach()->isGeneratorFor();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isGeneratorFor());
    }

    public function test_Can_be_filtered_for_RequireClassification(): void
    {
        $collection = $this->collectionWithOneOfEach()->isRequireClassification();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isRequireClassification());
    }

    public function test_Can_be_filtered_for_Rule(): void
    {
        $collection = $this->collectionWithOneOfEach()->isStateMachineRule();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isStateMachineRule());
    }

    public function test_Can_be_filtered_for_Initialize(): void
    {
        $collection = $this->collectionWithOneOfEach()->isInitializeStateMachine();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isInitializeStateMachine());
    }

    public function test_Can_be_filtered_for_Invariant(): void
    {
        $collection = $this->collectionWithOneOfEach()->isStateMachineInvariant();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isStateMachineInvariant());
    }

    public function test_Can_be_filtered_for_FromPool(): void
    {
        $collection = $this->collectionWithOneOfEach()->isFromPool();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isFromPool());
    }

    public function test_Can_be_filtered_for_UseGenerators(): void
    {
        $collection = $this->collectionWithOneOfEach()->isUseGenerators();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isUseGenerators());
    }

    public function test_Can_be_filtered_for_Property(): void
    {
        $collection = $this->collectionWithOneOfEach()->isProperty();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isProperty());
    }

    public function test_Can_be_filtered_for_WithoutErrorHandler(): void
    {
        $collection = $this->collectionWithOneOfEach()->isWithoutErrorHandler();

        $this->assertCount(1, $collection);
        $this->assertTrue($collection->asArray()[0]->isWithoutErrorHandler());
    }

    private function collectionWithOneOfEach(): MetadataCollection
    {
        $closure = static function (): void
        {
        };

        return MetadataCollection::fromArray(
            [
                Metadata::afterClass(0),
                Metadata::after(0),
                Metadata::allowMockObjectsWithoutExpectationsOnClass(),
                Metadata::backupGlobalsOnClass(true),
                Metadata::backupStaticPropertiesOnClass(true),
                Metadata::beforeClass(0),
                Metadata::before(0),
                Metadata::coversNamespace(''),
                Metadata::coversClass(''),
                Metadata::coversClassesThatExtendClass(''),
                Metadata::coversClassesThatImplementInterface(''),
                Metadata::coversTrait(''),
                Metadata::coversFunction(''),
                Metadata::coversMethod('', ''),
                Metadata::coversFile(''),
                Metadata::usesFixtureOnClass('', ''),
                Metadata::coversDirectory(''),
                Metadata::coversDirectoryRecursively(''),
                Metadata::coversNothingOnClass(),
                Metadata::dataProvider('', '', true, false),
                Metadata::dataProviderClosure($closure, true),
                Metadata::dependsOnClass('', false, false),
                Metadata::dependsOnMethod('', '', false, false),
                Metadata::disableReturnValueGenerationForTestDoubles(),
                Metadata::doesNotPerformAssertionsOnClass(),
                Metadata::doNotRunInParallelOnClass(),
                Metadata::excludeGlobalVariableFromBackupOnClass(''),
                Metadata::excludeStaticPropertyFromBackupOnClass('', ''),
                Metadata::groupOnClass(''),
                Metadata::ignoreDeprecationsOnClass(),
                Metadata::ignorePhpunitDeprecationsOnClass(),
                Metadata::ignorePhpunitWarnings(null),
                Metadata::postCondition(0),
                Metadata::preCondition(0),
                Metadata::preserveGlobalStateOnClass(true),
                Metadata::requiresMethodOnClass('', ''),
                Metadata::requiresClassOnClass(''),
                Metadata::requiresFunctionOnClass(''),
                Metadata::requiresOperatingSystemFamilyOnClass(''),
                Metadata::requiresOperatingSystemOnClass(''),
                Metadata::requiresPhpExtensionOnClass('', null),
                Metadata::requiresPhpOnClass(
                    new ComparisonRequirement(
                        '8.0.0',
                        new VersionComparisonOperator('>='),
                    ),
                ),
                Metadata::requiresPhpunitOnClass(
                    new ComparisonRequirement(
                        '10.0.0',
                        new VersionComparisonOperator('>='),
                    ),
                ),
                Metadata::requiresPhpunitExtensionOnClass(stdClass::class),
                Metadata::requiresEnvironmentVariableOnClass('foo', 'bar'),
                Metadata::requiresSettingOnClass('foo', 'bar'),
                Metadata::runInSeparateProcess(),
                Metadata::runTestsInParallel(),
                Metadata::runTestsInSeparateProcesses(),
                Metadata::testDoxOnClass(''),
                Metadata::testDoxFormatter('', ''),
                Metadata::counterexampleFormatter(self::class, 'method'),
                Metadata::test(),
                Metadata::testWith([]),
                Metadata::usesNamespace(''),
                Metadata::usesClass(''),
                Metadata::usesClassesThatExtendClass(''),
                Metadata::usesClassesThatImplementInterface(''),
                Metadata::usesTrait(''),
                Metadata::usesFunction(''),
                Metadata::usesMethod('', ''),
                Metadata::usesFile(''),
                Metadata::usesDirectory(''),
                Metadata::usesDirectoryRecursively(''),
                Metadata::repeat(3, 1),
                Metadata::retry(3),
                Metadata::forAll('value', self::class, 'provider'),
                Metadata::generatorFor(self::class),
                Metadata::requireClassification('label', 10.0),
                Metadata::stateMachineRule(null, null),
                Metadata::initializeStateMachine(null),
                Metadata::stateMachineInvariant(false),
                Metadata::fromPool('value', 'pool', false),
                Metadata::useGeneratorsOnMethod(self::class),
                Metadata::property(null),
                Metadata::withEnvironmentVariableOnClass('foo', 'bar'),
                Metadata::withoutErrorHandler(),
            ],
        );
    }
}
