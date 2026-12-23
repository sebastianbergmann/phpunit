<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Metadata\Parser;

use function assert;
use Closure;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\DependsOnClass;
use PHPUnit\Metadata\DependsOnMethod;
use PHPUnit\Metadata\ForAll;
use PHPUnit\Metadata\FromPool;
use PHPUnit\Metadata\GeneratorFor;
use PHPUnit\Metadata\Group;
use PHPUnit\Metadata\InitializeStateMachine;
use PHPUnit\Metadata\InvalidAttribute;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Metadata\Property;
use PHPUnit\Metadata\Repeat;
use PHPUnit\Metadata\RequireClassification;
use PHPUnit\Metadata\RequiresEnvironmentVariable;
use PHPUnit\Metadata\RequiresPhp;
use PHPUnit\Metadata\RequiresPhpExtension;
use PHPUnit\Metadata\RequiresPhpunit;
use PHPUnit\Metadata\RequiresPhpunitExtension;
use PHPUnit\Metadata\RequiresSetting;
use PHPUnit\Metadata\Retry;
use PHPUnit\Metadata\StateMachineInvariant;
use PHPUnit\Metadata\StateMachineRule;
use PHPUnit\Metadata\UseGenerators;
use PHPUnit\Metadata\Version\ComparisonRequirement;
use PHPUnit\Metadata\Version\ConstraintRequirement;
use PHPUnit\Metadata\WithEnvironmentVariable;
use PHPUnit\TestFixture\Metadata\Attribute\AbstractParentWithInvalidGroupAttributeTestCase;
use PHPUnit\TestFixture\Metadata\Attribute\AbstractParentWithSmallAndMediumTestCase;
use PHPUnit\TestFixture\Metadata\Attribute\AllowMockObjectsWithoutExpectationsOnClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\AllowMockObjectsWithoutExpectationsOnMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\AnotherTest;
use PHPUnit\TestFixture\Metadata\Attribute\BackupGlobalsTest;
use PHPUnit\TestFixture\Metadata\Attribute\BackupStaticPropertiesTest;
use PHPUnit\TestFixture\Metadata\Attribute\ClassLevelAttributeOnMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\CounterexampleFormatterTest;
use PHPUnit\TestFixture\Metadata\Attribute\CoversFilesystemTest;
use PHPUnit\TestFixture\Metadata\Attribute\CoversNothingTest;
use PHPUnit\TestFixture\Metadata\Attribute\CoversTest;
use PHPUnit\TestFixture\Metadata\Attribute\DataProviderClosureTest;
use PHPUnit\TestFixture\Metadata\Attribute\DataProviderTest;
use PHPUnit\TestFixture\Metadata\Attribute\DependencyTest;
use PHPUnit\TestFixture\Metadata\Attribute\DisableReturnValueGenerationForTestDoublesTest;
use PHPUnit\TestFixture\Metadata\Attribute\DoesNotPerformAssertionsTest;
use PHPUnit\TestFixture\Metadata\Attribute\DoNotRunInParallelTest;
use PHPUnit\TestFixture\Metadata\Attribute\DuplicateSmallAttributeTest;
use PHPUnit\TestFixture\Metadata\Attribute\DuplicateTestAttributeTest;
use PHPUnit\TestFixture\Metadata\Attribute\Example;
use PHPUnit\TestFixture\Metadata\Attribute\ExampleTrait;
use PHPUnit\TestFixture\Metadata\Attribute\ExtendsParentWithInvalidGroupAttributeTest;
use PHPUnit\TestFixture\Metadata\Attribute\FirstExtendsParentWithSmallAndMediumTest;
use PHPUnit\TestFixture\Metadata\Attribute\ForAllClosureTest;
use PHPUnit\TestFixture\Metadata\Attribute\ForAllTest;
use PHPUnit\TestFixture\Metadata\Attribute\ForAllWithOtherParameterAttributeTest;
use PHPUnit\TestFixture\Metadata\Attribute\GeneratorForTest;
use PHPUnit\TestFixture\Metadata\Attribute\GroupNameThatCannotBeSelectedTest;
use PHPUnit\TestFixture\Metadata\Attribute\GroupTest;
use PHPUnit\TestFixture\Metadata\Attribute\IgnoreDeprecationsClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\IgnoreDeprecationsMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\IgnorePhpunitDeprecationsClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\IgnorePhpunitDeprecationsMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\IgnorePhpunitWarningsTest;
use PHPUnit\TestFixture\Metadata\Attribute\InheritedInvalidUsesFixtureTest;
use PHPUnit\TestFixture\Metadata\Attribute\InheritedUsesFixtureTest;
use PHPUnit\TestFixture\Metadata\Attribute\InheritsGroupAttributesAndDeclaresSizeTest;
use PHPUnit\TestFixture\Metadata\Attribute\InheritsGroupAttributesTest;
use PHPUnit\TestFixture\Metadata\Attribute\InvalidRepeatTest;
use PHPUnit\TestFixture\Metadata\Attribute\InvalidRetryTest;
use PHPUnit\TestFixture\Metadata\Attribute\LargeTest;
use PHPUnit\TestFixture\Metadata\Attribute\MediumTest;
use PHPUnit\TestFixture\Metadata\Attribute\MethodLevelAttributeOnClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\NonPhpunitAttributeTest;
use PHPUnit\TestFixture\Metadata\Attribute\ParameterLevelAttributeOnClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\ParameterLevelAttributeOnMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\ParentClassWithInvalidUsesFixture;
use PHPUnit\TestFixture\Metadata\Attribute\ParentClassWithUsesFixture;
use PHPUnit\TestFixture\Metadata\Attribute\PhpunitAttributeThatDoesNotExistTest;
use PHPUnit\TestFixture\Metadata\Attribute\PreserveGlobalStateTest;
use PHPUnit\TestFixture\Metadata\Attribute\ProcessIsolationTest;
use PHPUnit\TestFixture\Metadata\Attribute\PropertyTest;
use PHPUnit\TestFixture\Metadata\Attribute\RepeatTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresClassTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresEnvironmentVariableTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresFunctionTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresMethodTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresOperatingSystemFamilyTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresOperatingSystemTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresPhpExtensionTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresPhpTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresPhpunitExtensionTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresPhpunitTest;
use PHPUnit\TestFixture\Metadata\Attribute\RequiresSettingTest;
use PHPUnit\TestFixture\Metadata\Attribute\RetryTest;
use PHPUnit\TestFixture\Metadata\Attribute\RunTestsInParallelTest;
use PHPUnit\TestFixture\Metadata\Attribute\SecondExtendsParentWithSmallAndMediumTest;
use PHPUnit\TestFixture\Metadata\Attribute\SizeAsGroupNameTest;
use PHPUnit\TestFixture\Metadata\Attribute\SmallAndMediumTest;
use PHPUnit\TestFixture\Metadata\Attribute\SmallTest;
use PHPUnit\TestFixture\Metadata\Attribute\StateMachine;
use PHPUnit\TestFixture\Metadata\Attribute\TestDoxTest;
use PHPUnit\TestFixture\Metadata\Attribute\TestWithTest;
use PHPUnit\TestFixture\Metadata\Attribute\UseGeneratorsTest;
use PHPUnit\TestFixture\Metadata\Attribute\UsesFilesystemTest;
use PHPUnit\TestFixture\Metadata\Attribute\UsesFixtureTest;
use PHPUnit\TestFixture\Metadata\Attribute\UsesTest;
use PHPUnit\TestFixture\Metadata\Attribute\VersionRequirementWithoutOperatorTest;
use PHPUnit\TestFixture\Metadata\Attribute\WithEnvironmentVariableTest;
use PHPUnit\TestFixture\Metadata\Attribute\WithoutErrorHandlerTest;
use PHPUnit\TestFixture\PropertyBased\Derivation\EmailAddress;
use PHPUnit\TestFixture\PropertyBased\Properties\EmailAddressGenerators;
use PHPUnit\TestFixture\PropertyBased\Properties\OtherEmailAddressGenerators;
use ReflectionClass;

abstract class AttributeParserTestCase extends TestCase
{
    #[TestDox('Parses #[AllowMockObjectsWithoutExpectations] attribute on class')]
    public function test_parses_AllowMockObjectsWithoutExpectations_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(AllowMockObjectsWithoutExpectationsOnClassTest::class)->isAllowMockObjectsWithoutExpectations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isAllowMockObjectsWithoutExpectations());
    }

    #[TestDox('Parses #[BackupGlobals] attribute on class')]
    public function test_parses_BackupGlobals_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(BackupGlobalsTest::class)->isBackupGlobals();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBackupGlobals());
        $this->assertTrue($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[BackupStaticProperties] attribute on class')]
    public function test_parses_BackupStaticProperties_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(BackupStaticPropertiesTest::class)->isBackupStaticProperties();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBackupStaticProperties());
        $this->assertTrue($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[CoversNamespace] attribute on class')]
    public function test_parses_CoversNamespace_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversNamespace();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversNamespace());
        $this->assertSame('PHPUnit\TestFixture\Metadata\Attribute', $metadata->asArray()[0]->namespace());
    }

    #[TestDox('Parses #[CoversClass] attribute on class')]
    public function test_parses_CoversClass_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversClass());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[CoversClassesThatExtendClass] attribute on class')]
    public function test_parses_CoversClassesThatExtendClass_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversClassesThatExtendClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversClassesThatExtendClass());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[CoversClassesThatImplementInterface] attribute on class')]
    public function test_parses_CoversClassesThatImplementInterface_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversClassesThatImplementInterface();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversClassesThatImplementInterface());
        $this->assertSame(Example::class, $metadata->asArray()[0]->interfaceName());
    }

    #[TestDox('Parses #[CoversTrait] attribute on class')]
    public function test_parses_CoversTrait_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversTrait();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversTrait());
        $this->assertSame(ExampleTrait::class, $metadata->asArray()[0]->traitName());
    }

    #[TestDox('Parses #[CoversFunction] attribute on class')]
    public function test_parses_CoversFunction_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversFunction();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversFunction());
        $this->assertSame('f', $metadata->asArray()[0]->functionName());
    }

    #[TestDox('Parses #[CoversMethod] attribute on class')]
    public function test_parses_CoversMethod_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversTest::class)->isCoversMethod();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversMethod());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
        $this->assertSame('method', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[CoversFile] attribute on class')]
    public function test_parses_CoversFile_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversFilesystemTest::class)->isCoversFile();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversFile());
        $this->assertSame('source.php', $metadata->asArray()[0]->path());
    }

    #[TestDox('Parses #[UsesFixture] attribute on class')]
    public function test_parses_UsesFixture_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesFixtureTest::class)->isUsesFixture();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesFixture());
        $this->assertTrue($metadata->asArray()[0]->isClassLevel());
        $this->assertSame('fixtures', $metadata->asArray()[0]->path());
        $this->assertSame(new ReflectionClass(UsesFixtureTest::class)->getFileName(), $metadata->asArray()[0]->declaringFile());
    }

    #[TestDox('Parses #[UsesFixture] attribute on parent class')]
    public function test_parses_UsesFixture_attribute_on_parent_class(): void
    {
        $metadata = $this->parser()->forClass(InheritedUsesFixtureTest::class)->isUsesFixture();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesFixture());
        $this->assertTrue($metadata->asArray()[0]->isClassLevel());
        $this->assertSame('fixtures', $metadata->asArray()[0]->path());
        $this->assertSame(new ReflectionClass(InheritedUsesFixtureTest::class)->getFileName(), $metadata->asArray()[0]->declaringFile());
        $this->assertTrue($metadata->asArray()[1]->isUsesFixture());
        $this->assertTrue($metadata->asArray()[1]->isClassLevel());
        $this->assertSame('fixtures/of-the-parent-class', $metadata->asArray()[1]->path());
        $this->assertSame(new ReflectionClass(ParentClassWithUsesFixture::class)->getFileName(), $metadata->asArray()[1]->declaringFile());
    }

    #[TestDox('Parses #[UsesFixture] attribute on method')]
    public function test_parses_UsesFixture_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(UsesFixtureTest::class, 'testOne')->isUsesFixture();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesFixture());
        $this->assertTrue($metadata->asArray()[0]->isMethodLevel());
        $this->assertSame('fixtures/one.csv', $metadata->asArray()[0]->path());
        $this->assertSame(new ReflectionClass(UsesFixtureTest::class)->getFileName(), $metadata->asArray()[0]->declaringFile());
    }

    #[TestDox('Parses #[CoversDirectory] attribute on class')]
    public function test_parses_CoversDirectory_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversFilesystemTest::class)->isCoversDirectory();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversDirectory());
        $this->assertSame('source', $metadata->asArray()[0]->directory());
    }

    #[TestDox('Parses #[CoversDirectoryRecursively] attribute on class')]
    public function test_parses_CoversDirectoryRecursively_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversFilesystemTest::class)->isCoversDirectoryRecursively();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversDirectoryRecursively());
        $this->assertSame('source', $metadata->asArray()[0]->directory());
    }

    #[TestDox('Parses #[CoversNothing] attribute on class')]
    public function test_parses_CoversNothing_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(CoversNothingTest::class)->isCoversNothing();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversNothing());
    }

    #[TestDox('Parses #[DisableReturnValueGenerationForTestDoubles] attribute on class')]
    public function test_parses_DisableReturnValueGenerationForTestDoubles_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(DisableReturnValueGenerationForTestDoublesTest::class)->isDisableReturnValueGenerationForTestDoubles();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDisableReturnValueGenerationForTestDoubles());
    }

    #[TestDox('Parses #[DoesNotPerformAssertions] attribute on class')]
    public function test_parses_DoesNotPerformAssertions_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(DoesNotPerformAssertionsTest::class)->isDoesNotPerformAssertions();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDoesNotPerformAssertions());
    }

    #[TestDox('Parses #[DoNotRunInParallel] attribute on class')]
    public function test_parses_DoNotRunInParallel_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(DoNotRunInParallelTest::class)->isDoNotRunInParallel();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDoNotRunInParallel());
    }

    #[TestDox('Parses #[ExcludeGlobalVariableFromBackup] attribute on class')]
    public function test_parses_ExcludeGlobalVariableFromBackup_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(BackupGlobalsTest::class)->isExcludeGlobalVariableFromBackup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isExcludeGlobalVariableFromBackup());
        $this->assertSame('foo', $metadata->asArray()[0]->globalVariableName());
    }

    #[TestDox('Parses #[ExcludeStaticPropertyFromBackup] attribute on class')]
    public function test_parses_ExcludeStaticPropertyFromBackup_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(BackupStaticPropertiesTest::class)->isExcludeStaticPropertyFromBackup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isExcludeStaticPropertyFromBackup());
        $this->assertSame('className', $metadata->asArray()[0]->className());
        $this->assertSame('propertyName', $metadata->asArray()[0]->propertyName());
    }

    #[TestDox('Parses #[Group] attribute on class')]
    public function test_parses_Group_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(GroupTest::class)->isGroup();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isGroup());
        $this->assertSame('group', $metadata->asArray()[0]->groupName());
    }

    #[TestDox('Parses #[Large] attribute on class')]
    public function test_parses_Large_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(LargeTest::class)->isGroup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isGroup());
        $this->assertSame('large', $metadata->asArray()[0]->groupName());
    }

    #[TestDox('Parses #[Medium] attribute on class')]
    public function test_parses_Medium_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(MediumTest::class)->isGroup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isGroup());
        $this->assertSame('medium', $metadata->asArray()[0]->groupName());
    }

    #[TestDox('Parses #[IgnoreDeprecations] attribute on class')]
    public function test_parses_IgnoreDeprecations_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(IgnoreDeprecationsClassTest::class)->isIgnoreDeprecations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnoreDeprecations());
    }

    #[TestDox('Parses #[IgnorePhpunitDeprecations] attribute on class')]
    public function test_parses_IgnorePhpunitDeprecations_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(IgnorePhpunitDeprecationsClassTest::class)->isIgnorePhpunitDeprecations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnorePhpunitDeprecations());
    }

    #[TestDox('Parses #[PreserveGlobalState] attribute on class')]
    public function test_parses_PreserveGlobalState_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(PreserveGlobalStateTest::class)->isPreserveGlobalState();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isPreserveGlobalState());
        $this->assertTrue($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[RequiresMethod] attribute on class')]
    public function test_parses_RequiresMethod_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresMethodTest::class)->isRequiresMethod();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresMethod());
        $this->assertSame('ClassName', $metadata->asArray()[0]->className());
        $this->assertSame('methodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[RequiresClass] attribute on class')]
    public function test_parses_RequiresClass_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresClassTest::class)->isRequiresClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresClass());
        $this->assertSame(TestCase::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[RequiresFunction] attribute on class')]
    public function test_parses_RequiresFunction_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresFunctionTest::class)->isRequiresFunction();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresFunction());
        $this->assertSame('f', $metadata->asArray()[0]->functionName());
    }

    #[TestDox('Parses #[RequiresOperatingSystem] attribute on class')]
    public function test_parses_RequiresOperatingSystem_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresOperatingSystemTest::class)->isRequiresOperatingSystem();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresOperatingSystem());
        $this->assertSame('Linux', $metadata->asArray()[0]->operatingSystem());
    }

    #[TestDox('Parses #[RequiresOperatingSystemFamily] attribute on class')]
    public function test_parses_RequiresOperatingSystemFamily_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresOperatingSystemFamilyTest::class)->isRequiresOperatingSystemFamily();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresOperatingSystemFamily());
        $this->assertSame('Linux', $metadata->asArray()[0]->operatingSystemFamily());
    }

    #[TestDox('Parses #[RequiresPhp] attribute on class')]
    public function test_parses_RequiresPhp_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresPhpTest::class)->isRequiresPhp();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhp());

        assert($requirement instanceof RequiresPhp);

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ConstraintRequirement);

        $this->assertSame('8.0.0', $versionRequirement->asString());
    }

    #[TestDox('Parses #[RequiresPhpExtension] attribute on class')]
    public function test_parses_RequiresPhpExtension_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresPhpExtensionTest::class)->isRequiresPhpExtension();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresPhpExtension());
        $this->assertSame('foo', $metadata->asArray()[0]->extension());
        $this->assertTrue($metadata->asArray()[0]->hasVersionRequirement());
        $this->assertSame('>= 1.0', $metadata->asArray()[0]->versionRequirement()->asString());
    }

    #[TestDox('Parses #[RequiresPhpunit] attribute on class')]
    public function test_parses_RequiresPhpunit_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresPhpunitTest::class)->isRequiresPhpunit();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhpunit());

        assert($requirement instanceof RequiresPhpunit);

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ComparisonRequirement);

        $this->assertSame('>= 10.0.0', $versionRequirement->asString());
    }

    #[TestDox('Parses #[RequiresPhpunitExtension] attribute on class')]
    public function test_parses_RequiresPhpunitExtension_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresPhpunitExtensionTest::class)->isRequiresPhpunitExtension();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhpunitExtension());

        assert($requirement instanceof RequiresPhpunitExtension);

        $this->assertSame('PHPUnit\TestFixture\Metadata\Attribute\SomeExtension', $requirement->extensionClass());
    }

    #[TestDox('Parses #[RequiresEnvironmentVariable] attribute on class')]
    public function test_parses_RequiresEnvironmentVariable_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresEnvironmentVariableTest::class)->isRequiresEnvironmentVariable();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresEnvironmentVariable());

        assert($requirement instanceof RequiresEnvironmentVariable);

        $this->assertSame('foo', $requirement->environmentVariableName());
        $this->assertSame('bar', $requirement->value());
    }

    #[TestDox('Parses #[WithEnvironmentVariable] attribute on class')]
    public function test_parses_WithEnvironmentVariable_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(WithEnvironmentVariableTest::class)->isWithEnvironmentVariable();

        $this->assertCount(1, $metadata);

        $withEnvironmentVariable = $metadata->asArray()[0];
        $this->assertTrue($withEnvironmentVariable->isWithEnvironmentVariable());
        assert($withEnvironmentVariable instanceof WithEnvironmentVariable);
        $this->assertSame('foo', $withEnvironmentVariable->environmentVariableName());
        $this->assertSame('bar', $withEnvironmentVariable->value());
    }

    #[TestDox('Parses #[RequiresSetting] attribute on class')]
    public function test_parses_RequiresSetting_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RequiresSettingTest::class)->isRequiresSetting();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresSetting());

        assert($requirement instanceof RequiresSetting);

        $this->assertSame('setting', $requirement->setting());
        $this->assertSame('value', $requirement->value());
    }

    #[TestDox('Parses #[RunTestsInParallel] attribute on class')]
    public function test_parses_RunTestsInParallel_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(RunTestsInParallelTest::class)->isRunTestsInParallel();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRunTestsInParallel());
    }

    #[TestDox('Parses #[RunTestsInSeparateProcesses] attribute on class')]
    public function test_parses_RunTestsInSeparateProcesses_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(ProcessIsolationTest::class)->isRunTestsInSeparateProcesses();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRunTestsInSeparateProcesses());
    }

    #[TestDox('Parses #[Small] attribute on class')]
    public function test_parses_Small_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(SmallTest::class)->isGroup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isGroup());
        $this->assertSame('small', $metadata->asArray()[0]->groupName());
    }

    #[TestDox('Parses #[TestDox] attribute on class')]
    public function test_parses_TestDox_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(TestDoxTest::class)->isTestDox();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestDox());
        $this->assertSame('text', $metadata->asArray()[0]->text());
    }

    #[TestDox('Parses #[Ticket] attribute on class')]
    public function test_parses_Ticket_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(GroupTest::class)->isGroup();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[1]->isGroup());
        $this->assertSame('ticket', $metadata->asArray()[1]->groupName());
    }

    #[TestDox('Parses #[UsesNamespace] attribute on class')]
    public function test_parses_UsesNamespace_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesNamespace();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesNamespace());
        $this->assertSame('PHPUnit\TestFixture\Metadata\Attribute', $metadata->asArray()[0]->namespace());
    }

    #[TestDox('Parses #[UsesClass] attribute on class')]
    public function test_parses_UsesClass_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesClass());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[UsesClassesThatExtendClass] attribute on class')]
    public function test_parses_UsesClassesThatExtendClass_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesClassesThatExtendClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesClassesThatExtendClass());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[UsesClassesThatImplementInterface] attribute on class')]
    public function test_parses_UsesClassesThatImplementInterface_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesClassesThatImplementInterface();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesClassesThatImplementInterface());
        $this->assertSame(Example::class, $metadata->asArray()[0]->interfaceName());
    }

    #[TestDox('Parses #[UsesTrait] attribute on class')]
    public function test_parses_UsesTrait_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesTrait();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesTrait());
        $this->assertSame(ExampleTrait::class, $metadata->asArray()[0]->traitName());
    }

    #[TestDox('Parses #[UsesFunction] attribute on class')]
    public function test_parses_UsesFunction_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesFunction();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesFunction());
        $this->assertSame('f', $metadata->asArray()[0]->functionName());
    }

    #[TestDox('Parses #[UsesMethod] attribute on class')]
    public function test_parses_UsesMethod_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesTest::class)->isUsesMethod();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesMethod());
        $this->assertSame(Example::class, $metadata->asArray()[0]->className());
        $this->assertSame('method', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[UsesFile] attribute on class')]
    public function test_parses_UsesFile_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesFilesystemTest::class)->isUsesFile();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesFile());
        $this->assertSame('source.php', $metadata->asArray()[0]->path());
    }

    #[TestDox('Parses #[UsesDirectory] attribute on class')]
    public function test_parses_UsesDirectory_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesFilesystemTest::class)->isUsesDirectory();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesDirectory());
        $this->assertSame('source', $metadata->asArray()[0]->directory());
    }

    #[TestDox('Parses #[UsesDirectoryRecursively] attribute on class')]
    public function test_parses_UsesDirectoryRecursively_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UsesFilesystemTest::class)->isUsesDirectoryRecursively();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isUsesDirectoryRecursively());
        $this->assertSame('source', $metadata->asArray()[0]->directory());
    }

    #[TestDox('Parses #[After] attribute on class')]
    public function test_parses_After_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'afterTest')->isAfter();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isAfter());
    }

    #[TestDox('Parses #[AfterClass] attribute on class')]
    public function test_parses_AfterClass_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'afterTests')->isAfterClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isAfterClass());
    }

    #[TestDox('Parses #[AllowMockObjectsWithoutExpectations] attribute on method')]
    public function test_parses_AllowMockObjectsWithoutExpectations_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(AllowMockObjectsWithoutExpectationsOnMethodTest::class, 'testOne')->isAllowMockObjectsWithoutExpectations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isAllowMockObjectsWithoutExpectations());
    }

    #[TestDox('Parses #[BackupGlobals] attribute on method')]
    public function test_parses_BackupGlobals_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(BackupGlobalsTest::class, 'testOne')->isBackupGlobals();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBackupGlobals());
        $this->assertFalse($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[BackupStaticProperties] attribute on method')]
    public function test_parses_BackupStaticProperties_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(BackupStaticPropertiesTest::class, 'testOne')->isBackupStaticProperties();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBackupStaticProperties());
        $this->assertFalse($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[Before] attribute on method')]
    public function test_parses_Before_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'beforeTest')->isBefore();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBefore());
    }

    #[TestDox('Parses #[BeforeClass] attribute on method')]
    public function test_parses_BeforeClass_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'beforeTests')->isBeforeClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isBeforeClass());
    }

    #[TestDox('Parses #[CoversNothing] attribute on method')]
    public function test_parses_CoversNothing_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(CoversNothingTest::class, 'testOne')->isCoversNothing();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCoversNothing());
    }

    #[TestDox('Parses #[DataProvider] attribute on method')]
    public function test_parses_DataProvider_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DataProviderTest::class, 'testWithDataProvider')->isDataProvider();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDataProvider());
        $this->assertSame(DataProviderTest::class, $metadata->asArray()[0]->className());
        $this->assertSame('provider', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[DataProviderExternal] attribute on method')]
    public function test_parses_DataProviderExternal_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DataProviderTest::class, 'testWithDataProviderExternal')->isDataProvider();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDataProvider());
        $this->assertSame(DataProviderTest::class, $metadata->asArray()[0]->className());
        $this->assertSame('provider', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[DataProviderClosure] attribute on method')]
    public function test_parses_DataProviderClosure_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DataProviderClosureTest::class, 'testOne')->isDataProviderClosure();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDataProviderClosure());
        $this->assertFalse($metadata->asArray()[0]->validateArgumentCount());
    }

    #[TestDox('Parses #[Depends] attribute on method')]
    public function test_parses_Depends_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testOne')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(DependencyTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertFalse($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsUsingDeepClone] attribute on method')]
    public function test_parses_DependsUsingDeepClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testTwo')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(DependencyTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertTrue($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsUsingShallowClone] attribute on method')]
    public function test_parses_DependsUsingShallowClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testThree')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(DependencyTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertFalse($depends->deepClone());
        $this->assertTrue($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsExternal] attribute on method')]
    public function test_parses_DependsExternal_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testFour')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertFalse($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsExternalUsingDeepClone] attribute on method')]
    public function test_parses_DependsExternalUsingDeepClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testFive')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertTrue($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsExternalUsingShallowClone] attribute on method')]
    public function test_parses_DependsExternalUsingShallowClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testSix')->isDependsOnMethod();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnMethod);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertSame('testOne', $depends->methodName());
        $this->assertFalse($depends->deepClone());
        $this->assertTrue($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsOnClass] attribute on method')]
    public function test_parses_DependsOnClass_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testSeven')->isDependsOnClass();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnClass);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertFalse($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsOnClassUsingDeepClone] attribute on method')]
    public function test_parses_DependsOnClassUsingDeepClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testEight')->isDependsOnClass();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnClass);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertTrue($depends->deepClone());
        $this->assertFalse($depends->shallowClone());
    }

    #[TestDox('Parses #[DependsOnClassUsingShallowClone] attribute on method')]
    public function test_parses_DependsOnClassUsingShallowClone_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DependencyTest::class, 'testNine')->isDependsOnClass();

        $this->assertCount(1, $metadata);

        $depends = $metadata->asArray()[0];

        assert($depends instanceof DependsOnClass);

        $this->assertSame(AnotherTest::class, $depends->className());
        $this->assertFalse($depends->deepClone());
        $this->assertTrue($depends->shallowClone());
    }

    #[TestDox('Parses #[DoesNotPerformAssertions] attribute on method')]
    public function test_parses_DoesNotPerformAssertions_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DoesNotPerformAssertionsTest::class, 'testOne')->isDoesNotPerformAssertions();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDoesNotPerformAssertions());
    }

    #[TestDox('Parses #[DoNotRunInParallel] attribute on method')]
    public function test_parses_DoNotRunInParallel_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(DoNotRunInParallelTest::class, 'testOne')->isDoNotRunInParallel();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isDoNotRunInParallel());
    }

    #[TestDox('Parses #[ExcludeGlobalVariableFromBackup] attribute on method')]
    public function test_parses_ExcludeGlobalVariableFromBackup_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(BackupGlobalsTest::class, 'testOne')->isExcludeGlobalVariableFromBackup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isExcludeGlobalVariableFromBackup());
        $this->assertSame('bar', $metadata->asArray()[0]->globalVariableName());
    }

    #[TestDox('Parses #[ExcludeStaticPropertyFromBackup] attribute on method')]
    public function test_parses_ExcludeStaticPropertyFromBackup_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(BackupStaticPropertiesTest::class, 'testOne')->isExcludeStaticPropertyFromBackup();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isExcludeStaticPropertyFromBackup());
        $this->assertSame('anotherClassName', $metadata->asArray()[0]->className());
        $this->assertSame('propertyName', $metadata->asArray()[0]->propertyName());
    }

    #[TestDox('Parses #[ForAll] attribute on parameter')]
    public function test_parses_ForAll_attribute_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(ForAllTest::class, 'testOne')->isForAll();

        $this->assertCount(1, $metadata);

        $forAll = $metadata->asArray()[0];

        assert($forAll instanceof ForAll);

        $this->assertTrue($forAll->isForAll());
        $this->assertTrue($forAll->isMethodLevel());
        $this->assertSame('a', $forAll->parameterName());
        $this->assertSame(ForAllTest::class, $forAll->className());
        $this->assertSame('smallIntegers', $forAll->generator());
    }

    #[TestDox('Ignores attributes other than #[ForAll] on parameter')]
    public function test_ignores_attributes_other_than_ForAll_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(ForAllWithOtherParameterAttributeTest::class, 'testOne');

        $this->assertCount(2, $metadata);
        $this->assertCount(1, $metadata->isProperty());
        $this->assertCount(1, $metadata->isForAll());

        $forAll = $metadata->isForAll()->asArray()[0];

        assert($forAll instanceof ForAll);

        $this->assertSame('a', $forAll->parameterName());
        $this->assertSame('smallIntegers', $forAll->generator());
    }

    #[TestDox('Parses #[ForAllExternal] attribute on parameter')]
    public function test_parses_ForAllExternal_attribute_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(ForAllTest::class, 'testWithGeneratorOfAnotherClass')->isForAll();

        $this->assertCount(1, $metadata);

        $forAll = $metadata->asArray()[0];

        assert($forAll instanceof ForAll);

        $this->assertTrue($forAll->isMethodLevel());
        $this->assertSame('a', $forAll->parameterName());
        $this->assertSame(GeneratorForTest::class, $forAll->className());
        $this->assertSame('emailAddresses', $forAll->generator());
    }

    #[TestDox('Parses #[ForAll] attribute with closure on parameter')]
    #[\PHPUnit\Framework\Attributes\RequiresPhp('^8.5')]
    public function test_parses_ForAll_attribute_with_closure_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(ForAllClosureTest::class, 'testOne')->isForAll();

        $this->assertCount(1, $metadata);

        $forAll = $metadata->asArray()[0];

        assert($forAll instanceof ForAll);

        $this->assertSame('a', $forAll->parameterName());
        $this->assertInstanceOf(Closure::class, $forAll->generator());
    }

    #[TestDox('Parses invalid #[ForAll] attribute on parameter')]
    public function test_parses_invalid_ForAll_attribute_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(ForAllTest::class, 'testWithInvalidForAll');

        $this->assertCount(0, $metadata->isForAll());
        $this->assertCount(1, $metadata->isInvalidAttribute());

        $invalidAttribute = $metadata->isInvalidAttribute()->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringStartsWith(
            'Invalid attribute PHPUnit\Framework\Attributes\ForAll for parameter $a of method ' . ForAllTest::class . '::testWithInvalidForAll() in ',
            $invalidAttribute->message(),
        );
    }

    #[TestDox('Parses #[GeneratorFor] attribute on method')]
    public function test_parses_GeneratorFor_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(GeneratorForTest::class, 'emailAddresses')->isGeneratorFor();

        $this->assertCount(1, $metadata);

        $generatorFor = $metadata->asArray()[0];

        assert($generatorFor instanceof GeneratorFor);

        $this->assertTrue($generatorFor->isGeneratorFor());
        $this->assertSame(EmailAddress::class, $generatorFor->className());
    }

    #[TestDox('Parses #[Group] attribute on method')]
    public function test_parses_Group_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(GroupTest::class, 'testOne')->isGroup();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isGroup());
        $this->assertSame('another-group', $metadata->asArray()[0]->groupName());
    }

    #[TestDox('Parses #[IgnoreDeprecations] attribute on method')]
    public function test_parses_IgnoreDeprecations_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(IgnoreDeprecationsMethodTest::class, 'testOne')->isIgnoreDeprecations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnoreDeprecations());
    }

    #[TestDox('Parses repeated #[IgnoreDeprecations] attribute on method')]
    public function test_parses_repeated_IgnoreDeprecations_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(IgnoreDeprecationsMethodTest::class, 'testTwo')->isIgnoreDeprecations();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnoreDeprecations());
        $this->assertSame('foo', $metadata->asArray()[0]->messagePattern());
        $this->assertTrue($metadata->asArray()[1]->isIgnoreDeprecations());
        $this->assertSame('bar', $metadata->asArray()[1]->messagePattern());
    }

    #[TestDox('Parses #[IgnorePhpunitDeprecations] attribute on method')]
    public function test_parses_IgnorePhpunitDeprecations_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(IgnorePhpunitDeprecationsMethodTest::class, 'testOne')->isIgnorePhpunitDeprecations();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnorePhpunitDeprecations());
    }

    #[TestDox('Parses #[IgnorePhpunitWarnings] attribute on method')]
    public function test_parses_IgnorePhpunitWarnings_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(IgnorePhpunitWarningsTest::class, 'testOne')->isIgnorePhpunitWarnings();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isIgnorePhpunitWarnings());
    }

    #[TestDox('Parses #[PostCondition] attribute on method')]
    public function test_parses_PostCondition_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'postCondition')->isPostCondition();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isPostCondition());
    }

    #[TestDox('Parses #[PreCondition] attribute on method')]
    public function test_parses_PreCondition_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'preCondition')->isPreCondition();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isPreCondition());
    }

    #[TestDox('Parses #[PreserveGlobalState] attribute on method')]
    public function test_parses_PreserveGlobalState_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(PreserveGlobalStateTest::class, 'testOne')->isPreserveGlobalState();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isPreserveGlobalState());
        $this->assertFalse($metadata->asArray()[0]->enabled());
    }

    #[TestDox('Parses #[RequiresMethod] attribute on method')]
    public function test_parses_RequiresMethod_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresMethodTest::class, 'testOne')->isRequiresMethod();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresMethod());
        $this->assertSame('AnotherClassName', $metadata->asArray()[0]->className());
        $this->assertSame('anotherMethodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[RequiresClass] attribute on method')]
    public function test_parses_RequiresClass_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresClassTest::class, 'testOne')->isRequiresClass();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresClass());
        $this->assertSame(RequiresClassTest::class, $metadata->asArray()[0]->className());
    }

    #[TestDox('Parses #[RequiresFunction] attribute on method')]
    public function test_parses_RequiresFunction_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresFunctionTest::class, 'testOne')->isRequiresFunction();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresFunction());
        $this->assertSame('g', $metadata->asArray()[0]->functionName());
    }

    #[TestDox('Parses #[RequiresOperatingSystem] attribute on method')]
    public function test_parses_RequiresOperatingSystem_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresOperatingSystemTest::class, 'testOne')->isRequiresOperatingSystem();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresOperatingSystem());
        $this->assertSame('Linux', $metadata->asArray()[0]->operatingSystem());
    }

    #[TestDox('Parses #[RequiresOperatingSystemFamily] attribute on method')]
    public function test_parses_RequiresOperatingSystemFamily_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresOperatingSystemFamilyTest::class, 'testOne')->isRequiresOperatingSystemFamily();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRequiresOperatingSystemFamily());
        $this->assertSame('Linux', $metadata->asArray()[0]->operatingSystemFamily());
    }

    #[TestDox('Parses #[RequiresPhp] attribute on method')]
    public function test_parses_RequiresPhp_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresPhpTest::class, 'testOne')->isRequiresPhp();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhp());

        assert($requirement instanceof RequiresPhp);

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ConstraintRequirement);

        $this->assertSame('^8.0', $versionRequirement->asString());
    }

    #[TestDox('Parses #[RequiresPhpExtension] attribute on method')]
    public function test_parses_RequiresPhpExtension_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresPhpExtensionTest::class, 'testOne')->isRequiresPhpExtension();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhpExtension());

        assert($requirement instanceof RequiresPhpExtension);

        $this->assertSame('bar', $requirement->extension());
        $this->assertTrue($requirement->hasVersionRequirement());

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ComparisonRequirement);

        $this->assertSame('>= 2.0', $versionRequirement->asString());

        $metadata = $this->parser()->forMethod(RequiresPhpExtensionTest::class, 'testTwo');

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhpExtension());

        assert($requirement instanceof RequiresPhpExtension);

        $this->assertSame('baz', $requirement->extension());
        $this->assertTrue($requirement->hasVersionRequirement());

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ConstraintRequirement);

        $this->assertSame('^1.0', $versionRequirement->asString());
    }

    #[TestDox('Parses #[RequiresPhpunit] attribute on method')]
    public function test_parses_RequiresPhpunit_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresPhpunitTest::class, 'testOne')->isRequiresPhpunit();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresPhpunit());

        assert($requirement instanceof RequiresPhpunit);

        $versionRequirement = $requirement->versionRequirement();

        assert($versionRequirement instanceof ConstraintRequirement);

        $this->assertSame('^10.0', $versionRequirement->asString());
    }

    #[TestDox('Parses #[RequiresPhpunitExtension] attribute on method')]
    public function test_parses_RequiresPhpunitExtension_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresPhpunitExtensionTest::class, 'testOne')->isRequiresPhpunitExtension();

        $this->assertCount(2, $metadata);

        $requirement = $metadata->asArray()[0];
        $this->assertTrue($requirement->isRequiresPhpunitExtension());
        assert($requirement instanceof RequiresPhpunitExtension);
        $this->assertSame('PHPUnit\TestFixture\Metadata\Attribute\SomeExtension', $requirement->extensionClass());

        $requirement = $metadata->asArray()[1];
        $this->assertTrue($requirement->isRequiresPhpunitExtension());
        assert($requirement instanceof RequiresPhpunitExtension);
        $this->assertSame('PHPUnit\TestFixture\Metadata\Attribute\SomeOtherExtension', $requirement->extensionClass());
    }

    #[TestDox('Parses #[RequiresEnvironmentVariable] attribute on method')]
    public function test_parses_RequiresEnvironmentVariable_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresEnvironmentVariableTest::class, 'testOne')->isRequiresEnvironmentVariable();

        $this->assertCount(2, $metadata);

        $requirement = $metadata->asArray()[0];
        $this->assertTrue($requirement->isRequiresEnvironmentVariable());
        assert($requirement instanceof RequiresEnvironmentVariable);
        $this->assertSame('foo', $requirement->environmentVariableName());
        $this->assertNull($requirement->value());

        $requirement = $metadata->asArray()[1];
        $this->assertTrue($requirement->isRequiresEnvironmentVariable());
        assert($requirement instanceof RequiresEnvironmentVariable);
        $this->assertSame('bar', $requirement->environmentVariableName());
        $this->assertSame('baz', $requirement->value());
    }

    #[TestDox('Parses #[WithEnvironmentVariable] attribute on method')]
    public function test_parses_WithEnvironmentVariable_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(WithEnvironmentVariableTest::class, 'testOne')->isWithEnvironmentVariable();

        $this->assertCount(2, $metadata);

        $withEnvironmentVariable = $metadata->asArray()[0];
        $this->assertTrue($withEnvironmentVariable->isWithEnvironmentVariable());
        assert($withEnvironmentVariable instanceof WithEnvironmentVariable);
        $this->assertSame('foo', $withEnvironmentVariable->environmentVariableName());
        $this->assertNull($withEnvironmentVariable->value());

        $withEnvironmentVariable = $metadata->asArray()[1];
        $this->assertTrue($withEnvironmentVariable->isWithEnvironmentVariable());
        assert($withEnvironmentVariable instanceof WithEnvironmentVariable);
        $this->assertSame('bar', $withEnvironmentVariable->environmentVariableName());
        $this->assertSame('baz', $withEnvironmentVariable->value());
    }

    #[TestDox('Parses #[RequiresSetting] attribute on method')]
    public function test_parses_RequiresSetting_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RequiresSettingTest::class, 'testOne')->isRequiresSetting();

        $this->assertCount(1, $metadata);

        $requirement = $metadata->asArray()[0];

        $this->assertTrue($requirement->isRequiresSetting());

        assert($requirement instanceof RequiresSetting);

        $this->assertSame('another-setting', $requirement->setting());
        $this->assertSame('another-value', $requirement->value());
    }

    #[TestDox('Parses #[RunInSeparateProcess] attribute on method')]
    public function test_parses_RunInSeparateProcess_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(ProcessIsolationTest::class, 'testOne')->isRunInSeparateProcess();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRunInSeparateProcess());
    }

    #[TestDox('Parses #[Test] attribute on method')]
    public function test_parses_Test_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(SmallTest::class, 'one')->isTest();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTest());
    }

    #[TestDox('Parses #[TestDox] attribute on method')]
    public function test_parses_TestDox_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestDoxTest::class, 'testOne')->isTestDox();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestDox());
        $this->assertSame('text', $metadata->asArray()[0]->text());
    }

    #[TestDox('Parses #[CounterexampleFormatter] attribute on method')]
    public function test_parses_CounterexampleFormatter_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(CounterexampleFormatterTest::class, 'testOne')->isCounterexampleFormatter();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCounterexampleFormatter());
        $this->assertSame(CounterexampleFormatterTest::class, $metadata->asArray()[0]->className());
        $this->assertSame('methodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[CounterexampleFormatterExternal] attribute on method')]
    public function test_parses_CounterexampleFormatterExternal_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(CounterexampleFormatterTest::class, 'testTwo')->isCounterexampleFormatter();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isCounterexampleFormatter());
        $this->assertSame('ClassName', $metadata->asArray()[0]->className());
        $this->assertSame('methodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[TestDoxFormatter] attribute on method')]
    public function test_parses_TestDoxFormatter_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestDoxTest::class, 'testTwo')->isTestDoxFormatter();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestDoxFormatter());
        $this->assertSame('methodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[TestDoxFormatterExternal] attribute on method')]
    public function test_parses_TestDoxFormatterExternal_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestDoxTest::class, 'testThree')->isTestDoxFormatter();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestDoxFormatter());
        $this->assertSame('ClassName', $metadata->asArray()[0]->className());
        $this->assertSame('methodName', $metadata->asArray()[0]->methodName());
    }

    #[TestDox('Parses #[TestWith] attribute on method')]
    public function test_parses_TestWith_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestWithTest::class, 'testOne')->isTestWith();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestWith());
        $this->assertSame([1, 2, 3], $metadata->asArray()[0]->data());
        $this->assertFalse($metadata->asArray()[0]->hasName());
        $this->assertNull($metadata->asArray()[0]->name());
    }

    #[TestDox('Parses #[TestWith] attribute with name on method')]
    public function test_parses_TestWith_attribute_with_name_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestWithTest::class, 'testOneWithName')->isTestWith();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestWith());
        $this->assertSame([1, 2, 3], $metadata->asArray()[0]->data());
        $this->assertTrue($metadata->asArray()[0]->hasName());
        $this->assertSame('Name1', $metadata->asArray()[0]->name());
    }

    #[TestDox('Parses #[TestWithJson] attribute on method')]
    public function test_parses_TestWithJson_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestWithTest::class, 'testTwo')->isTestWith();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestWith());
        $this->assertSame([1, 2, 3], $metadata->asArray()[0]->data());
        $this->assertFalse($metadata->asArray()[0]->hasName());
        $this->assertNull($metadata->asArray()[0]->name());
    }

    #[TestDox('Parses #[TestWithJson] attribute with name on method')]
    public function test_parses_TestWithJson_attribute_with_name_on_method(): void
    {
        $metadata = $this->parser()->forMethod(TestWithTest::class, 'testTwoWithName')->isTestWith();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isTestWith());
        $this->assertSame([1, 2, 3], $metadata->asArray()[0]->data());
        $this->assertTrue($metadata->asArray()[0]->hasName());
        $this->assertSame('Name2', $metadata->asArray()[0]->name());
    }

    #[TestDox('Parses #[Ticket] attribute on method')]
    public function test_parses_Ticket_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(GroupTest::class, 'testOne')->isGroup();

        $this->assertCount(2, $metadata);
        $this->assertTrue($metadata->asArray()[1]->isGroup());
        $this->assertSame('another-ticket', $metadata->asArray()[1]->groupName());
    }

    #[TestDox('Parses #[Property] attribute on method')]
    public function test_parses_Property_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(PropertyTest::class, 'testWithNumberOfExamples')->isProperty();

        $this->assertCount(1, $metadata);

        $property = $metadata->asArray()[0];

        assert($property instanceof Property);

        $this->assertTrue($property->isProperty());
        $this->assertSame(500, $property->examples());
    }

    #[TestDox('Parses #[Property] attribute without number of examples on method')]
    public function test_parses_Property_attribute_without_number_of_examples_on_method(): void
    {
        $metadata = $this->parser()->forMethod(PropertyTest::class, 'testWithoutNumberOfExamples')->isProperty();

        $this->assertCount(1, $metadata);
        $this->assertNull($metadata->asArray()[0]->examples());
    }

    #[TestDox('Parses #[RequireClassification] attributes on method')]
    public function test_parses_RequireClassification_attributes_on_method(): void
    {
        $metadata = $this->parser()->forMethod(PropertyTest::class, 'testWithRequiredClassifications')->isRequireClassification();

        $this->assertCount(2, $metadata);

        $first  = $metadata->asArray()[0];
        $second = $metadata->asArray()[1];

        assert($first instanceof RequireClassification);
        assert($second instanceof RequireClassification);

        $this->assertTrue($first->isRequireClassification());
        $this->assertSame('negative', $first->label());
        $this->assertSame(10.0, $first->minimumPercentage());
        $this->assertSame('zero', $second->label());
        $this->assertSame(0.5, $second->minimumPercentage());
    }

    #[TestDox('Parses #[StateMachineRule] attribute on method')]
    public function test_parses_Rule_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(StateMachine::class, 'withdraw')->isStateMachineRule();

        $this->assertCount(1, $metadata);

        $rule = $metadata->asArray()[0];

        assert($rule instanceof StateMachineRule);

        $this->assertTrue($rule->isStateMachineRule());
        $this->assertSame('canWithdraw', $rule->preconditionMethod());
        $this->assertSame('receipts', $rule->produces());
    }

    #[TestDox('Parses #[StateMachineRule] attribute without precondition and pool on method')]
    public function test_parses_Rule_attribute_without_precondition_and_pool_on_method(): void
    {
        $metadata = $this->parser()->forMethod(StateMachine::class, 'rule')->isStateMachineRule();

        $this->assertCount(1, $metadata);

        $rule = $metadata->asArray()[0];

        assert($rule instanceof StateMachineRule);

        $this->assertNull($rule->preconditionMethod());
        $this->assertNull($rule->produces());
    }

    #[TestDox('Parses #[InitializeStateMachine] attribute on method')]
    public function test_parses_Initialize_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(StateMachine::class, 'initialize')->isInitializeStateMachine();

        $this->assertCount(1, $metadata);

        $initialize = $metadata->asArray()[0];

        assert($initialize instanceof InitializeStateMachine);

        $this->assertTrue($initialize->isInitializeStateMachine());
        $this->assertSame('accounts', $initialize->produces());
    }

    #[TestDox('Parses #[StateMachineInvariant] attribute on method')]
    public function test_parses_Invariant_attribute_on_method(): void
    {
        $everyStep = $this->parser()->forMethod(StateMachine::class, 'invariant')->isStateMachineInvariant();
        $atEnd     = $this->parser()->forMethod(StateMachine::class, 'invariantAtEnd')->isStateMachineInvariant();

        $this->assertCount(1, $everyStep);
        $this->assertCount(1, $atEnd);

        $invariant = $everyStep->asArray()[0];

        assert($invariant instanceof StateMachineInvariant);

        $this->assertTrue($invariant->isStateMachineInvariant());
        $this->assertFalse($invariant->atEnd());

        $invariant = $atEnd->asArray()[0];

        assert($invariant instanceof StateMachineInvariant);

        $this->assertTrue($invariant->atEnd());
    }

    #[TestDox('Parses #[FromPool] attribute on parameter')]
    public function test_parses_FromPool_attribute_on_parameter(): void
    {
        $metadata = $this->parser()->forMethod(StateMachine::class, 'withdraw')->isFromPool();

        $this->assertCount(2, $metadata);

        $account = $metadata->asArray()[0];
        $receipt = $metadata->asArray()[1];

        assert($account instanceof FromPool);
        assert($receipt instanceof FromPool);

        $this->assertTrue($account->isFromPool());
        $this->assertSame('account', $account->parameterName());
        $this->assertSame('accounts', $account->pool());
        $this->assertFalse($account->consume());
        $this->assertSame('receipt', $receipt->parameterName());
        $this->assertSame('receipts', $receipt->pool());
        $this->assertTrue($receipt->consume());
    }

    #[TestDox('Parses #[UseGenerators] attribute on class')]
    public function test_parses_UseGenerators_attribute_on_class(): void
    {
        $metadata = $this->parser()->forClass(UseGeneratorsTest::class)->isUseGenerators();

        $this->assertCount(1, $metadata);

        $useGenerators = $metadata->asArray()[0];

        assert($useGenerators instanceof UseGenerators);

        $this->assertTrue($useGenerators->isClassLevel());
        $this->assertSame(EmailAddressGenerators::class, $useGenerators->className());
    }

    #[TestDox('Parses #[UseGenerators] attribute on method')]
    public function test_parses_UseGenerators_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(UseGeneratorsTest::class, 'testOne')->isUseGenerators();

        $this->assertCount(1, $metadata);

        $useGenerators = $metadata->asArray()[0];

        assert($useGenerators instanceof UseGenerators);

        $this->assertTrue($useGenerators->isMethodLevel());
        $this->assertSame(OtherEmailAddressGenerators::class, $useGenerators->className());
    }

    public function testWarnsWhenNumberOfExamplesForPropertyIsNotPositive(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Method ' . PropertyTest::class . '::testWithInvalidNumberOfExamples is annotated with #[Property] but 0 is not a positive integer for the number of examples, the configured number of examples is used')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forMethod(PropertyTest::class, 'testWithInvalidNumberOfExamples')->isProperty();

        $this->assertCount(1, $metadata);
        $this->assertNull($metadata->asArray()[0]->examples());
    }

    #[TestDox('Parses #[Repeat] attribute on method')]
    public function test_parses_Repeat_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RepeatTest::class, 'testOne')->isRepeat();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRepeat());

        $repeat = $metadata->asArray()[0];

        assert($repeat instanceof Repeat);

        $this->assertSame(5, $repeat->times());
        $this->assertSame(2, $repeat->failureThreshold());
    }

    #[TestDox('Parses #[Retry] attribute on method')]
    public function test_parses_Retry_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(RetryTest::class, 'testOne')->isRetry();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isRetry());

        $retry = $metadata->asArray()[0];

        assert($retry instanceof Retry);

        $this->assertSame(5, $retry->maxAttempts());
    }

    #[TestDox('Parses #[WithoutErrorHandler] attribute on method')]
    public function test_parses_WithoutErrorHandler_attribute_on_method(): void
    {
        $metadata = $this->parser()->forMethod(WithoutErrorHandlerTest::class, 'testOne')->isWithoutErrorHandler();

        $this->assertCount(1, $metadata);
        $this->assertTrue($metadata->asArray()[0]->isWithoutErrorHandler());
    }

    public function test_parses_attributes_for_class_and_method(): void
    {
        $metadata = $this->parser()->forClassAndMethod(CoversTest::class, 'testOne');

        $this->assertCount(1, $metadata->isCoversClass());
        $this->assertCount(1, $metadata->isCoversFunction());
    }

    public function test_ignores_attributes_not_owned_by_PHPUnit(): void
    {
        $metadata = $this->parser()->forClassAndMethod(NonPhpunitAttributeTest::class, 'testOne');

        $this->assertTrue($metadata->isEmpty());
    }

    public function test_ignores_attributes_in_PHPUnit_namespace_that_do_not_exist(): void
    {
        $metadata = $this->parser()->forClassAndMethod(PhpunitAttributeThatDoesNotExistTest::class, 'testOne');

        $this->assertTrue($metadata->isEmpty());
    }

    public function testRecordsInvalidAttributeMetadataWhenAttributeCannotBeInstantiatedOnClass(): void
    {
        $metadata = $this->parser()->forClass(DuplicateSmallAttributeTest::class)->isInvalidAttribute();

        $this->assertTrue($metadata->isNotEmpty());

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertTrue($invalidAttribute->isInvalidAttribute());
        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\Small for class ' . DuplicateSmallAttributeTest::class,
            $invalidAttribute->message(),
        );
    }

    public function testRecordsInvalidAttributeMetadataWhenAttributeCannotBeInstantiatedOnParentClass(): void
    {
        $metadata = $this->parser()->forClass(InheritedInvalidUsesFixtureTest::class)->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertTrue($invalidAttribute->isInvalidAttribute());
        $this->assertStringStartsWith(
            'Invalid attribute PHPUnit\Framework\Attributes\UsesFixture for class ' . ParentClassWithInvalidUsesFixture::class,
            $invalidAttribute->message(),
        );
    }

    public function testRecordsInvalidAttributeMetadataWhenAttributeCannotBeInstantiatedOnMethod(): void
    {
        $metadata = $this->parser()->forMethod(DuplicateTestAttributeTest::class, 'testOne')->isInvalidAttribute();

        $this->assertTrue($metadata->isNotEmpty());

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertTrue($invalidAttribute->isInvalidAttribute());
        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\Test for method ' . DuplicateTestAttributeTest::class . '::testOne()',
            $invalidAttribute->message(),
        );
    }

    public function testWarnsWhenSizeAttributesAreCombined(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('#[Medium] cannot be combined with #[Small] or #[Large] for class ' . SmallAndMediumTest::class)
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forClass(SmallAndMediumTest::class)->isGroup();

        $this->assertCount(1, $metadata);
        $this->assertSame('small', $metadata->asArray()[0]->groupName());
    }

    public function testWarnsWhenSizeIsUsedAsGroupName(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Group name "small" is not allowed for class ' . SizeAsGroupNameTest::class)
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forClass(SizeAsGroupNameTest::class)->isGroup();

        $this->assertCount(0, $metadata);
    }

    public function testWarnsWhenGroupNameCannotBeUsedToSelectTests(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Group name "one+two" for class ' . GroupNameThatCannotBeSelectedTest::class . ' cannot be used to select tests: "+" combines several group names into a selection of the tests that are in all of them')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forClass(GroupNameThatCannotBeSelectedTest::class)->isGroup();

        $this->assertCount(1, $metadata);
        $this->assertSame('one+two', $metadata->asArray()[0]->groupName());
    }

    public function testInheritsGroupsFromParentClassesOfTestClass(): void
    {
        $this->assertSame(
            ['test', 'parent', '1234', 'small', 'grandparent'],
            $this->groupNamesOf($this->parser()->forClass(InheritsGroupAttributesTest::class)),
        );
    }

    public function testSizeDeclaredOnParentClassOverridesSizeDeclaredOnGrandparentClass(): void
    {
        $groups = $this->groupNamesOf($this->parser()->forClass(InheritsGroupAttributesTest::class));

        $this->assertContains('small', $groups);
        $this->assertNotContains('medium', $groups);
    }

    public function testSizeDeclaredOnTestClassOverridesSizeDeclaredOnParentClasses(): void
    {
        $groups = $this->groupNamesOf($this->parser()->forClass(InheritsGroupAttributesAndDeclaresSizeTest::class));

        $this->assertContains('large', $groups);
        $this->assertNotContains('small', $groups);
        $this->assertNotContains('medium', $groups);
    }

    public function testGroupDeclaredOnTestClassAndOnParentClassIsListedOnce(): void
    {
        $this->assertSame(
            ['parent', 'large', '1234', 'grandparent'],
            $this->groupNamesOf($this->parser()->forClass(InheritsGroupAttributesAndDeclaresSizeTest::class)),
        );
    }

    public function testWarnsOnlyOnceAboutGroupAttributesOnParentClassOfSeveralTestClasses(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('#[Medium] cannot be combined with #[Small] or #[Large] for class ' . AbstractParentWithSmallAndMediumTestCase::class)
            ->seal();

        $parser = $this->parserWithEmitter($emitter);

        $this->assertSame(['small'], $this->groupNamesOf($parser->forClass(FirstExtendsParentWithSmallAndMediumTest::class)));
        $this->assertSame(['small'], $this->groupNamesOf($parser->forClass(SecondExtendsParentWithSmallAndMediumTest::class)));
    }

    public function testRecordsInvalidAttributeMetadataWhenGroupAttributeOnParentClassCannotBeInstantiated(): void
    {
        $metadata = $this->parser()->forClass(ExtendsParentWithInvalidGroupAttributeTest::class)->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\Group for class ' . AbstractParentWithInvalidGroupAttributeTestCase::class,
            $invalidAttribute->message(),
        );
    }

    public function testWarnsWhenNumberOfRepetitionsIsNotPositive(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Method ' . InvalidRepeatTest::class . '::testWithInvalidNumberOfRepetitions is annotated with #[Repeat] but 0 is not a positive integer for the number of repetitions and will not be repeated')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forMethod(InvalidRepeatTest::class, 'testWithInvalidNumberOfRepetitions')->isRepeat();

        $this->assertCount(1, $metadata);
        $this->assertSame(1, $metadata->asArray()[0]->times());
        $this->assertSame(1, $metadata->asArray()[0]->failureThreshold());
    }

    public function testWarnsWhenFailureThresholdIsNotPositive(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Method ' . InvalidRepeatTest::class . '::testWithInvalidFailureThreshold is annotated with #[Repeat] but 0 is not a positive integer for the failure threshold and will not be repeated')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forMethod(InvalidRepeatTest::class, 'testWithInvalidFailureThreshold')->isRepeat();

        $this->assertCount(1, $metadata);
        $this->assertSame(1, $metadata->asArray()[0]->times());
        $this->assertSame(1, $metadata->asArray()[0]->failureThreshold());
    }

    public function testWarnsWhenMaximumNumberOfAttemptsIsNotPositive(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Method ' . InvalidRetryTest::class . '::testOne is annotated with #[Retry] but 0 is not a positive integer for the maximum number of attempts and will not be retried')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forMethod(InvalidRetryTest::class, 'testOne')->isRetry();

        $this->assertCount(1, $metadata);
        $this->assertSame(1, $metadata->asArray()[0]->maxAttempts());
    }

    public function testWarnsWhenVersionRequirementHasNoComparisonOperator(): void
    {
        $emitter = $this->createMock(Emitter::class);

        $emitter
            ->expects($this->once())
            ->method('testRunnerTriggeredPhpunitWarning')
            ->with('Attribute RequiresPhp for test class ' . VersionRequirementWithoutOperatorTest::class . ' has version requirement "8" without a version comparison operator, the version requirement is ignored (use a version comparison such as ">= 8.1.0" or a version constraint such as "^8.1")')
            ->seal();

        $metadata = $this->parserWithEmitter($emitter)->forClass(VersionRequirementWithoutOperatorTest::class)->isRequiresPhp();

        $this->assertCount(0, $metadata);
    }

    public function testExplainsThatAttributeUsedOnMethodCanOnlyBeUsedOnClass(): void
    {
        $metadata = $this->parser()->forMethod(ClassLevelAttributeOnMethodTest::class, 'testOne')->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\CoversFunction for method ' . ClassLevelAttributeOnMethodTest::class . '::testOne()',
            $invalidAttribute->message(),
        );
        $this->assertStringEndsWith(
            "\nThis attribute can only be used on a class, not on a method",
            $invalidAttribute->message(),
        );
    }

    public function testExplainsThatAttributeUsedOnClassCanOnlyBeUsedOnMethod(): void
    {
        $metadata = $this->parser()->forClass(MethodLevelAttributeOnClassTest::class)->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\Test for class ' . MethodLevelAttributeOnClassTest::class,
            $invalidAttribute->message(),
        );
        $this->assertStringEndsWith(
            "\nThis attribute can only be used on a method, not on a class",
            $invalidAttribute->message(),
        );
    }

    public function testExplainsThatAttributeUsedOnMethodCanOnlyBeUsedOnParameter(): void
    {
        $metadata = $this->parser()->forMethod(ParameterLevelAttributeOnMethodTest::class, 'testOne')->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\FromPool for method ' . ParameterLevelAttributeOnMethodTest::class . '::testOne()',
            $invalidAttribute->message(),
        );
        $this->assertStringEndsWith(
            "\nThis attribute can only be used on a parameter, not on a method",
            $invalidAttribute->message(),
        );
    }

    public function testExplainsThatAttributeUsedOnClassCanOnlyBeUsedOnParameter(): void
    {
        $metadata = $this->parser()->forClass(ParameterLevelAttributeOnClassTest::class)->isInvalidAttribute();

        $this->assertCount(1, $metadata);

        $invalidAttribute = $metadata->asArray()[0];

        assert($invalidAttribute instanceof InvalidAttribute);

        $this->assertStringContainsString(
            'Invalid attribute PHPUnit\Framework\Attributes\FromPool for class ' . ParameterLevelAttributeOnClassTest::class,
            $invalidAttribute->message(),
        );
        $this->assertStringEndsWith(
            "\nThis attribute can only be used on a parameter, not on a class",
            $invalidAttribute->message(),
        );
    }

    abstract protected function parserWithEmitter(Emitter $emitter): Parser;

    final protected function parser(): Parser
    {
        return $this->parserWithEmitter($this->createStub(Emitter::class));
    }

    /**
     * @return list<non-empty-string>
     */
    private function groupNamesOf(MetadataCollection $metadata): array
    {
        $groupNames = [];

        foreach ($metadata->isGroup() as $group) {
            assert($group instanceof Group);

            $groupNames[] = $group->groupName();
        }

        return $groupNames;
    }
}
