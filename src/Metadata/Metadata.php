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

use Closure;
use PHPUnit\Framework\PropertyBased\ValueGenerator;
use PHPUnit\Metadata\Version\Requirement;
use PHPUnit\Runner\Extension\Extension;

/**
 * @immutable
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 */
abstract readonly class Metadata
{
    private Level $level;

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function after(int $priority): After
    {
        return new After(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function afterClass(int $priority): AfterClass
    {
        return new AfterClass(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function allowMockObjectsWithoutExpectationsOnClass(): AllowMockObjectsWithoutExpectations
    {
        return new AllowMockObjectsWithoutExpectations(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function allowMockObjectsWithoutExpectationsOnMethod(): AllowMockObjectsWithoutExpectations
    {
        return new AllowMockObjectsWithoutExpectations(Level::METHOD_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function backupGlobalsOnClass(bool $enabled): BackupGlobals
    {
        return new BackupGlobals(Level::CLASS_LEVEL, $enabled);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function backupGlobalsOnMethod(bool $enabled): BackupGlobals
    {
        return new BackupGlobals(Level::METHOD_LEVEL, $enabled);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function backupStaticPropertiesOnClass(bool $enabled): BackupStaticProperties
    {
        return new BackupStaticProperties(Level::CLASS_LEVEL, $enabled);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function backupStaticPropertiesOnMethod(bool $enabled): BackupStaticProperties
    {
        return new BackupStaticProperties(Level::METHOD_LEVEL, $enabled);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function before(int $priority): Before
    {
        return new Before(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function beforeClass(int $priority): BeforeClass
    {
        return new BeforeClass(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @param non-empty-string $namespace
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversNamespace(string $namespace): CoversNamespace
    {
        return new CoversNamespace(Level::CLASS_LEVEL, $namespace);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversClass(string $className): CoversClass
    {
        return new CoversClass(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversClassesThatExtendClass(string $className): CoversClassesThatExtendClass
    {
        return new CoversClassesThatExtendClass(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param class-string $interfaceName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversClassesThatImplementInterface(string $interfaceName): CoversClassesThatImplementInterface
    {
        return new CoversClassesThatImplementInterface(Level::CLASS_LEVEL, $interfaceName);
    }

    /**
     * @param trait-string $traitName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversTrait(string $traitName): CoversTrait
    {
        return new CoversTrait(Level::CLASS_LEVEL, $traitName);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversMethod(string $className, string $methodName): CoversMethod
    {
        return new CoversMethod(Level::CLASS_LEVEL, $className, $methodName);
    }

    /**
     * @param non-empty-string $functionName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversFunction(string $functionName): CoversFunction
    {
        return new CoversFunction(Level::CLASS_LEVEL, $functionName);
    }

    /**
     * @param non-empty-string $path
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversFile(string $path): CoversFile
    {
        return new CoversFile(Level::CLASS_LEVEL, $path);
    }

    /**
     * @param non-empty-string $path
     * @param non-empty-string $declaringFile
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesFixtureOnClass(string $path, string $declaringFile): UsesFixture
    {
        return new UsesFixture(Level::CLASS_LEVEL, $path, $declaringFile);
    }

    /**
     * @param non-empty-string $path
     * @param non-empty-string $declaringFile
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesFixtureOnMethod(string $path, string $declaringFile): UsesFixture
    {
        return new UsesFixture(Level::METHOD_LEVEL, $path, $declaringFile);
    }

    /**
     * @param non-empty-string $directory
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversDirectory(string $directory): CoversDirectory
    {
        return new CoversDirectory(Level::CLASS_LEVEL, $directory);
    }

    /**
     * @param non-empty-string $directory
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversDirectoryRecursively(string $directory): CoversDirectoryRecursively
    {
        return new CoversDirectoryRecursively(Level::CLASS_LEVEL, $directory);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversNothingOnClass(): CoversNothing
    {
        return new CoversNothing(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function coversNothingOnMethod(): CoversNothing
    {
        return new CoversNothing(Level::METHOD_LEVEL);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function dataProvider(string $className, string $methodName, bool $validateArgumentCount, bool $skipWhenEmpty): DataProvider
    {
        return new DataProvider(Level::METHOD_LEVEL, $className, $methodName, $validateArgumentCount, $skipWhenEmpty);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function dataProviderClosure(Closure $callable, bool $validateArgumentCount): DataProviderClosure
    {
        return new DataProviderClosure(Level::METHOD_LEVEL, $callable, $validateArgumentCount);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function dependsOnClass(string $className, bool $deepClone, bool $shallowClone): DependsOnClass
    {
        return new DependsOnClass(Level::METHOD_LEVEL, $className, $deepClone, $shallowClone);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function dependsOnMethod(string $className, string $methodName, bool $deepClone, bool $shallowClone): DependsOnMethod
    {
        return new DependsOnMethod(Level::METHOD_LEVEL, $className, $methodName, $deepClone, $shallowClone);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function disableReturnValueGenerationForTestDoubles(): DisableReturnValueGenerationForTestDoubles
    {
        return new DisableReturnValueGenerationForTestDoubles(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function doNotRunInParallelOnClass(): DoNotRunInParallel
    {
        return new DoNotRunInParallel(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function doNotRunInParallelOnMethod(): DoNotRunInParallel
    {
        return new DoNotRunInParallel(Level::METHOD_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function doesNotPerformAssertionsOnClass(): DoesNotPerformAssertions
    {
        return new DoesNotPerformAssertions(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function doesNotPerformAssertionsOnMethod(): DoesNotPerformAssertions
    {
        return new DoesNotPerformAssertions(Level::METHOD_LEVEL);
    }

    /**
     * @param non-empty-string $globalVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function excludeGlobalVariableFromBackupOnClass(string $globalVariableName): ExcludeGlobalVariableFromBackup
    {
        return new ExcludeGlobalVariableFromBackup(Level::CLASS_LEVEL, $globalVariableName);
    }

    /**
     * @param non-empty-string $globalVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function excludeGlobalVariableFromBackupOnMethod(string $globalVariableName): ExcludeGlobalVariableFromBackup
    {
        return new ExcludeGlobalVariableFromBackup(Level::METHOD_LEVEL, $globalVariableName);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $propertyName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function excludeStaticPropertyFromBackupOnClass(string $className, string $propertyName): ExcludeStaticPropertyFromBackup
    {
        return new ExcludeStaticPropertyFromBackup(Level::CLASS_LEVEL, $className, $propertyName);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $propertyName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function excludeStaticPropertyFromBackupOnMethod(string $className, string $propertyName): ExcludeStaticPropertyFromBackup
    {
        return new ExcludeStaticPropertyFromBackup(Level::METHOD_LEVEL, $className, $propertyName);
    }

    /**
     * @param non-empty-string                                  $parameterName
     * @param class-string                                      $className
     * @param Closure(): ValueGenerator<mixed>|non-empty-string $generator
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function forAll(string $parameterName, string $className, Closure|string $generator): ForAll
    {
        return new ForAll(Level::METHOD_LEVEL, $parameterName, $className, $generator);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function generatorFor(string $className): GeneratorFor
    {
        return new GeneratorFor(Level::METHOD_LEVEL, $className);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function useGeneratorsOnClass(string $className): UseGenerators
    {
        return new UseGenerators(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function useGeneratorsOnMethod(string $className): UseGenerators
    {
        return new UseGenerators(Level::METHOD_LEVEL, $className);
    }

    /**
     * @param non-empty-string $label
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requireClassification(string $label, float $minimumPercentage): RequireClassification
    {
        return new RequireClassification(Level::METHOD_LEVEL, $label, $minimumPercentage);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function stateMachineRule(?string $precondition, ?string $produces): StateMachineRule
    {
        return new StateMachineRule(Level::METHOD_LEVEL, $precondition, $produces);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function initializeStateMachine(?string $produces): InitializeStateMachine
    {
        return new InitializeStateMachine(Level::METHOD_LEVEL, $produces);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function stateMachineInvariant(bool $atEnd): StateMachineInvariant
    {
        return new StateMachineInvariant(Level::METHOD_LEVEL, $atEnd);
    }

    /**
     * @param non-empty-string $parameterName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function fromPool(string $parameterName, string $pool, bool $consume): FromPool
    {
        return new FromPool(Level::METHOD_LEVEL, $parameterName, $pool, $consume);
    }

    /**
     * @param non-empty-string $groupName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function groupOnClass(string $groupName): Group
    {
        return new Group(Level::CLASS_LEVEL, $groupName);
    }

    /**
     * @param non-empty-string $groupName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function groupOnMethod(string $groupName): Group
    {
        return new Group(Level::METHOD_LEVEL, $groupName);
    }

    /**
     * @param null|non-empty-string $messagePattern
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function ignoreDeprecationsOnClass(?string $messagePattern = null): IgnoreDeprecations
    {
        return new IgnoreDeprecations(Level::CLASS_LEVEL, $messagePattern);
    }

    /**
     * @param null|non-empty-string $messagePattern
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function ignoreDeprecationsOnMethod(?string $messagePattern = null): IgnoreDeprecations
    {
        return new IgnoreDeprecations(Level::METHOD_LEVEL, $messagePattern);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function ignorePhpunitDeprecationsOnClass(): IgnorePhpunitDeprecations
    {
        return new IgnorePhpunitDeprecations(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function ignorePhpunitDeprecationsOnMethod(): IgnorePhpunitDeprecations
    {
        return new IgnorePhpunitDeprecations(Level::METHOD_LEVEL);
    }

    /**
     * @param non-empty-string $message
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function invalidAttributeOnClass(string $message): InvalidAttribute
    {
        return new InvalidAttribute(Level::CLASS_LEVEL, $message);
    }

    /**
     * @param non-empty-string $message
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function invalidAttributeOnMethod(string $message): InvalidAttribute
    {
        return new InvalidAttribute(Level::METHOD_LEVEL, $message);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function postCondition(int $priority): PostCondition
    {
        return new PostCondition(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function preCondition(int $priority): PreCondition
    {
        return new PreCondition(Level::METHOD_LEVEL, $priority);
    }

    /**
     * @param ?positive-int $examples
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function property(?int $examples): Property
    {
        return new Property(Level::METHOD_LEVEL, $examples);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function preserveGlobalStateOnClass(bool $enabled): PreserveGlobalState
    {
        return new PreserveGlobalState(Level::CLASS_LEVEL, $enabled);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function preserveGlobalStateOnMethod(bool $enabled): PreserveGlobalState
    {
        return new PreserveGlobalState(Level::METHOD_LEVEL, $enabled);
    }

    /**
     * @param non-empty-string $functionName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresFunctionOnClass(string $functionName): RequiresFunction
    {
        return new RequiresFunction(Level::CLASS_LEVEL, $functionName);
    }

    /**
     * @param non-empty-string $functionName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresFunctionOnMethod(string $functionName): RequiresFunction
    {
        return new RequiresFunction(Level::METHOD_LEVEL, $functionName);
    }

    /**
     * @param non-empty-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresClassOnClass(string $className): RequiresClass
    {
        return new RequiresClass(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param non-empty-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresClassOnMethod(string $className): RequiresClass
    {
        return new RequiresClass(Level::METHOD_LEVEL, $className);
    }

    /**
     * @param non-empty-string $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresMethodOnClass(string $className, string $methodName): RequiresMethod
    {
        return new RequiresMethod(Level::CLASS_LEVEL, $className, $methodName);
    }

    /**
     * @param non-empty-string $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresMethodOnMethod(string $className, string $methodName): RequiresMethod
    {
        return new RequiresMethod(Level::METHOD_LEVEL, $className, $methodName);
    }

    /**
     * @param non-empty-string $operatingSystem
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresOperatingSystemOnClass(string $operatingSystem): RequiresOperatingSystem
    {
        return new RequiresOperatingSystem(Level::CLASS_LEVEL, $operatingSystem);
    }

    /**
     * @param non-empty-string $operatingSystem
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresOperatingSystemOnMethod(string $operatingSystem): RequiresOperatingSystem
    {
        return new RequiresOperatingSystem(Level::METHOD_LEVEL, $operatingSystem);
    }

    /**
     * @param non-empty-string $operatingSystemFamily
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresOperatingSystemFamilyOnClass(string $operatingSystemFamily): RequiresOperatingSystemFamily
    {
        return new RequiresOperatingSystemFamily(Level::CLASS_LEVEL, $operatingSystemFamily);
    }

    /**
     * @param non-empty-string $operatingSystemFamily
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresOperatingSystemFamilyOnMethod(string $operatingSystemFamily): RequiresOperatingSystemFamily
    {
        return new RequiresOperatingSystemFamily(Level::METHOD_LEVEL, $operatingSystemFamily);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpOnClass(Requirement $versionRequirement): RequiresPhp
    {
        return new RequiresPhp(Level::CLASS_LEVEL, $versionRequirement);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpOnMethod(Requirement $versionRequirement): RequiresPhp
    {
        return new RequiresPhp(Level::METHOD_LEVEL, $versionRequirement);
    }

    /**
     * @param non-empty-string $extension
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpExtensionOnClass(string $extension, ?Requirement $versionRequirement): RequiresPhpExtension
    {
        return new RequiresPhpExtension(Level::CLASS_LEVEL, $extension, $versionRequirement);
    }

    /**
     * @param non-empty-string $extension
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpExtensionOnMethod(string $extension, ?Requirement $versionRequirement): RequiresPhpExtension
    {
        return new RequiresPhpExtension(Level::METHOD_LEVEL, $extension, $versionRequirement);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpunitOnClass(Requirement $versionRequirement): RequiresPhpunit
    {
        return new RequiresPhpunit(Level::CLASS_LEVEL, $versionRequirement);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpunitOnMethod(Requirement $versionRequirement): RequiresPhpunit
    {
        return new RequiresPhpunit(Level::METHOD_LEVEL, $versionRequirement);
    }

    /**
     * @param class-string<Extension> $extensionClass
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpunitExtensionOnClass(string $extensionClass): RequiresPhpunitExtension
    {
        return new RequiresPhpunitExtension(Level::CLASS_LEVEL, $extensionClass);
    }

    /**
     * @param class-string<Extension> $extensionClass
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresPhpunitExtensionOnMethod(string $extensionClass): RequiresPhpunitExtension
    {
        return new RequiresPhpunitExtension(Level::METHOD_LEVEL, $extensionClass);
    }

    /**
     * @param non-empty-string $environmentVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresEnvironmentVariableOnClass(string $environmentVariableName, null|string $value): RequiresEnvironmentVariable
    {
        return new RequiresEnvironmentVariable(Level::CLASS_LEVEL, $environmentVariableName, $value);
    }

    /**
     * @param non-empty-string $environmentVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresEnvironmentVariableOnMethod(string $environmentVariableName, null|string $value): RequiresEnvironmentVariable
    {
        return new RequiresEnvironmentVariable(Level::METHOD_LEVEL, $environmentVariableName, $value);
    }

    /**
     * @param non-empty-string $environmentVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function withEnvironmentVariableOnClass(string $environmentVariableName, null|string $value): WithEnvironmentVariable
    {
        return new WithEnvironmentVariable(Level::CLASS_LEVEL, $environmentVariableName, $value);
    }

    /**
     * @param non-empty-string $environmentVariableName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function withEnvironmentVariableOnMethod(string $environmentVariableName, null|string $value): WithEnvironmentVariable
    {
        return new WithEnvironmentVariable(Level::METHOD_LEVEL, $environmentVariableName, $value);
    }

    /**
     * @param non-empty-string $setting
     * @param non-empty-string $value
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresSettingOnClass(string $setting, string $value): RequiresSetting
    {
        return new RequiresSetting(Level::CLASS_LEVEL, $setting, $value);
    }

    /**
     * @param non-empty-string $setting
     * @param non-empty-string $value
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function requiresSettingOnMethod(string $setting, string $value): RequiresSetting
    {
        return new RequiresSetting(Level::METHOD_LEVEL, $setting, $value);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function runTestsInParallel(): RunTestsInParallel
    {
        return new RunTestsInParallel(Level::CLASS_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function runTestsInSeparateProcesses(): RunTestsInSeparateProcesses
    {
        return new RunTestsInSeparateProcesses(Level::CLASS_LEVEL);
    }

    /**
     * @param positive-int $times
     * @param positive-int $failureThreshold
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function repeat(int $times, int $failureThreshold): Repeat
    {
        return new Repeat(Level::METHOD_LEVEL, $times, $failureThreshold);
    }

    /**
     * @param positive-int $maxAttempts
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function retry(int $maxAttempts): Retry
    {
        return new Retry(Level::METHOD_LEVEL, $maxAttempts);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function runInSeparateProcess(): RunInSeparateProcess
    {
        return new RunInSeparateProcess(Level::METHOD_LEVEL);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function test(): Test
    {
        return new Test(Level::METHOD_LEVEL);
    }

    /**
     * @param non-empty-string $text
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function testDoxOnClass(string $text): TestDox
    {
        return new TestDox(Level::CLASS_LEVEL, $text);
    }

    /**
     * @param non-empty-string $text
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function testDoxOnMethod(string $text): TestDox
    {
        return new TestDox(Level::METHOD_LEVEL, $text);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function counterexampleFormatter(string $className, string $methodName): CounterexampleFormatter
    {
        return new CounterexampleFormatter(Level::METHOD_LEVEL, $className, $methodName);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function testDoxFormatter(string $className, string $methodName): TestDoxFormatter
    {
        return new TestDoxFormatter(Level::METHOD_LEVEL, $className, $methodName);
    }

    /**
     * @param ?non-empty-string $name
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function testWith(mixed $data, ?string $name = null): TestWith
    {
        return new TestWith(Level::METHOD_LEVEL, $data, $name);
    }

    /**
     * @param non-empty-string $namespace
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesNamespace(string $namespace): UsesNamespace
    {
        return new UsesNamespace(Level::CLASS_LEVEL, $namespace);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesClass(string $className): UsesClass
    {
        return new UsesClass(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param class-string $className
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesClassesThatExtendClass(string $className): UsesClassesThatExtendClass
    {
        return new UsesClassesThatExtendClass(Level::CLASS_LEVEL, $className);
    }

    /**
     * @param class-string $interfaceName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesClassesThatImplementInterface(string $interfaceName): UsesClassesThatImplementInterface
    {
        return new UsesClassesThatImplementInterface(Level::CLASS_LEVEL, $interfaceName);
    }

    /**
     * @param trait-string $traitName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesTrait(string $traitName): UsesTrait
    {
        return new UsesTrait(Level::CLASS_LEVEL, $traitName);
    }

    /**
     * @param non-empty-string $functionName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesFunction(string $functionName): UsesFunction
    {
        return new UsesFunction(Level::CLASS_LEVEL, $functionName);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesMethod(string $className, string $methodName): UsesMethod
    {
        return new UsesMethod(Level::CLASS_LEVEL, $className, $methodName);
    }

    /**
     * @param non-empty-string $path
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesFile(string $path): UsesFile
    {
        return new UsesFile(Level::CLASS_LEVEL, $path);
    }

    /**
     * @param non-empty-string $directory
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesDirectory(string $directory): UsesDirectory
    {
        return new UsesDirectory(Level::CLASS_LEVEL, $directory);
    }

    /**
     * @param non-empty-string $directory
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function usesDirectoryRecursively(string $directory): UsesDirectoryRecursively
    {
        return new UsesDirectoryRecursively(Level::CLASS_LEVEL, $directory);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function withoutErrorHandler(): WithoutErrorHandler
    {
        return new WithoutErrorHandler(Level::METHOD_LEVEL);
    }

    /**
     * @param null|non-empty-string $messagePattern
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public static function ignorePhpunitWarnings(?string $messagePattern): IgnorePhpunitWarnings
    {
        return new IgnorePhpunitWarnings(Level::METHOD_LEVEL, $messagePattern);
    }

    protected function __construct(Level $level)
    {
        $this->level = $level;
    }

    public function isClassLevel(): bool
    {
        return $this->level === Level::CLASS_LEVEL;
    }

    public function isMethodLevel(): bool
    {
        return $this->level === Level::METHOD_LEVEL;
    }

    /**
     * @phpstan-assert-if-true After $this
     */
    public function isAfter(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true AfterClass $this
     */
    public function isAfterClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true AllowMockObjectsWithoutExpectations $this
     */
    public function isAllowMockObjectsWithoutExpectations(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true BackupGlobals $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7296
     */
    public function isBackupGlobals(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true BackupStaticProperties $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7296
     */
    public function isBackupStaticProperties(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true BeforeClass $this
     */
    public function isBeforeClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Before $this
     */
    public function isBefore(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversNamespace $this
     */
    public function isCoversNamespace(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversClass $this
     */
    public function isCoversClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversClassesThatExtendClass $this
     */
    public function isCoversClassesThatExtendClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversClassesThatImplementInterface $this
     */
    public function isCoversClassesThatImplementInterface(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversTrait $this
     */
    public function isCoversTrait(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversFunction $this
     */
    public function isCoversFunction(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversMethod $this
     */
    public function isCoversMethod(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversFile $this
     */
    public function isCoversFile(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesFixture $this
     */
    public function isUsesFixture(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversDirectory $this
     */
    public function isCoversDirectory(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversDirectoryRecursively $this
     */
    public function isCoversDirectoryRecursively(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CoversNothing $this
     */
    public function isCoversNothing(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DataProvider $this
     */
    public function isDataProvider(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DataProviderClosure $this
     */
    public function isDataProviderClosure(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DependsOnClass $this
     */
    public function isDependsOnClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DependsOnMethod $this
     */
    public function isDependsOnMethod(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DisableReturnValueGenerationForTestDoubles $this
     */
    public function isDisableReturnValueGenerationForTestDoubles(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DoesNotPerformAssertions $this
     */
    public function isDoesNotPerformAssertions(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true DoNotRunInParallel $this
     */
    public function isDoNotRunInParallel(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true ExcludeGlobalVariableFromBackup $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7296
     */
    public function isExcludeGlobalVariableFromBackup(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true ExcludeStaticPropertyFromBackup $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7296
     */
    public function isExcludeStaticPropertyFromBackup(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true ForAll $this
     */
    public function isForAll(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true GeneratorFor $this
     */
    public function isGeneratorFor(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Group $this
     */
    public function isGroup(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true IgnoreDeprecations $this
     */
    public function isIgnoreDeprecations(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true IgnorePhpunitDeprecations $this
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function isIgnorePhpunitDeprecations(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true InvalidAttribute $this
     */
    public function isInvalidAttribute(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Repeat $this
     */
    public function isRepeat(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Retry $this
     */
    public function isRetry(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RunInSeparateProcess $this
     */
    public function isRunInSeparateProcess(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RunTestsInParallel $this
     */
    public function isRunTestsInParallel(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RunTestsInSeparateProcesses $this
     */
    public function isRunTestsInSeparateProcesses(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Test $this
     */
    public function isTest(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true PreCondition $this
     */
    public function isPreCondition(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true PostCondition $this
     */
    public function isPostCondition(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true PreserveGlobalState $this
     *
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7296
     */
    public function isPreserveGlobalState(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true Property $this
     */
    public function isProperty(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequireClassification $this
     */
    public function isRequireClassification(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true StateMachineRule $this
     */
    public function isStateMachineRule(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true InitializeStateMachine $this
     */
    public function isInitializeStateMachine(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true StateMachineInvariant $this
     */
    public function isStateMachineInvariant(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true FromPool $this
     */
    public function isFromPool(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UseGenerators $this
     */
    public function isUseGenerators(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresMethod $this
     */
    public function isRequiresMethod(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresClass $this
     */
    public function isRequiresClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresFunction $this
     */
    public function isRequiresFunction(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresOperatingSystem $this
     */
    public function isRequiresOperatingSystem(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresOperatingSystemFamily $this
     */
    public function isRequiresOperatingSystemFamily(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresPhp $this
     */
    public function isRequiresPhp(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresPhpExtension $this
     */
    public function isRequiresPhpExtension(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresPhpunit $this
     */
    public function isRequiresPhpunit(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresPhpunitExtension $this
     */
    public function isRequiresPhpunitExtension(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresEnvironmentVariable $this
     */
    public function isRequiresEnvironmentVariable(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true WithEnvironmentVariable $this
     */
    public function isWithEnvironmentVariable(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true RequiresSetting $this
     */
    public function isRequiresSetting(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true TestDox $this
     */
    public function isTestDox(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true CounterexampleFormatter $this
     */
    public function isCounterexampleFormatter(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true TestDoxFormatter $this
     */
    public function isTestDoxFormatter(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true TestWith $this
     */
    public function isTestWith(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesNamespace $this
     */
    public function isUsesNamespace(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesClass $this
     */
    public function isUsesClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesClassesThatExtendClass $this
     */
    public function isUsesClassesThatExtendClass(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesClassesThatImplementInterface $this
     */
    public function isUsesClassesThatImplementInterface(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesTrait $this
     */
    public function isUsesTrait(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesFunction $this
     */
    public function isUsesFunction(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesMethod $this
     */
    public function isUsesMethod(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesFile $this
     */
    public function isUsesFile(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesDirectory $this
     */
    public function isUsesDirectory(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true UsesDirectoryRecursively $this
     */
    public function isUsesDirectoryRecursively(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true WithoutErrorHandler $this
     */
    public function isWithoutErrorHandler(): bool
    {
        return false;
    }

    /**
     * @phpstan-assert-if-true IgnorePhpunitWarnings $this
     */
    public function isIgnorePhpunitWarnings(): bool
    {
        return false;
    }
}
