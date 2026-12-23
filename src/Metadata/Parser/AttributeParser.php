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

use const JSON_THROW_ON_ERROR;
use function array_merge;
use function assert;
use function class_exists;
use function is_numeric;
use function json_decode;
use function method_exists;
use function sprintf;
use function str_starts_with;
use function strtolower;
use function trim;
use Attribute;
use Error;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\BackupStaticProperties;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\CounterexampleFormatter;
use PHPUnit\Framework\Attributes\CounterexampleFormatterExternal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\CoversClassesThatImplementInterface;
use PHPUnit\Framework\Attributes\CoversDirectory;
use PHPUnit\Framework\Attributes\CoversDirectoryRecursively;
use PHPUnit\Framework\Attributes\CoversFile;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderClosure;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\DependsExternal;
use PHPUnit\Framework\Attributes\DependsExternalUsingDeepClone;
use PHPUnit\Framework\Attributes\DependsExternalUsingShallowClone;
use PHPUnit\Framework\Attributes\DependsOnClass;
use PHPUnit\Framework\Attributes\DependsOnClassUsingDeepClone;
use PHPUnit\Framework\Attributes\DependsOnClassUsingShallowClone;
use PHPUnit\Framework\Attributes\DependsUsingDeepClone;
use PHPUnit\Framework\Attributes\DependsUsingShallowClone;
use PHPUnit\Framework\Attributes\DisableReturnValueGenerationForTestDoubles;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\DoNotRunInParallel;
use PHPUnit\Framework\Attributes\ExcludeGlobalVariableFromBackup;
use PHPUnit\Framework\Attributes\ExcludeStaticPropertyFromBackup;
use PHPUnit\Framework\Attributes\ForAll;
use PHPUnit\Framework\Attributes\ForAllExternal;
use PHPUnit\Framework\Attributes\FromPool;
use PHPUnit\Framework\Attributes\GeneratorFor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\IgnorePhpunitDeprecations;
use PHPUnit\Framework\Attributes\IgnorePhpunitWarnings;
use PHPUnit\Framework\Attributes\InitializeStateMachine;
use PHPUnit\Framework\Attributes\Large;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\PostCondition;
use PHPUnit\Framework\Attributes\PreCondition;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\Property;
use PHPUnit\Framework\Attributes\Repeat;
use PHPUnit\Framework\Attributes\RequireClassification;
use PHPUnit\Framework\Attributes\RequiresClass;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\RequiresOperatingSystem;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RequiresPhpunit;
use PHPUnit\Framework\Attributes\RequiresPhpunitExtension;
use PHPUnit\Framework\Attributes\RequiresSetting;
use PHPUnit\Framework\Attributes\Retry;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\StateMachineInvariant;
use PHPUnit\Framework\Attributes\StateMachineRule;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestDoxFormatter;
use PHPUnit\Framework\Attributes\TestDoxFormatterExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\TestWithJson;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\Attributes\UseGenerators;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesClassesThatExtendClass;
use PHPUnit\Framework\Attributes\UsesClassesThatImplementInterface;
use PHPUnit\Framework\Attributes\UsesDirectory;
use PHPUnit\Framework\Attributes\UsesDirectoryRecursively;
use PHPUnit\Framework\Attributes\UsesFile;
use PHPUnit\Framework\Attributes\UsesFixture;
use PHPUnit\Framework\Attributes\UsesFunction;
use PHPUnit\Framework\Attributes\UsesMethod;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Group as GroupMetadata;
use PHPUnit\Metadata\InvalidAttribute;
use PHPUnit\Metadata\InvalidVersionRequirementException;
use PHPUnit\Metadata\Metadata;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Metadata\Version\InvalidVersionRequirement;
use PHPUnit\Metadata\Version\Requirement;
use PHPUnit\Runner\Filter\CompiledGroupFilter;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class AttributeParser implements Parser
{
    /**
     * The attributes that add a test to a group. On the class level, they are
     * not only read from the test class, but also from its parent classes,
     * see groupsOf().
     *
     * @var array<class-string, true>
     */
    private const array GROUP_ATTRIBUTES = [
        Group::class  => true,
        Large::class  => true,
        Medium::class => true,
        Small::class  => true,
        Ticket::class => true,
    ];
    private readonly Emitter $emitter;

    /**
     * @var array<class-string, list<Metadata>>
     */
    private array $groupsDeclaredOnClass = [];

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    /**
     * @param class-string $className
     */
    public function forClass(string $className): MetadataCollection
    {
        assert(class_exists($className));

        $reflector = new ReflectionClass($className);
        $result    = [];

        foreach ($reflector->getAttributes() as $attribute) {
            if (!str_starts_with($attribute->getName(), 'PHPUnit\\Framework\\Attributes\\')) {
                continue;
            }

            if (!class_exists($attribute->getName())) {
                continue;
            }

            if (isset(self::GROUP_ATTRIBUTES[$attribute->getName()])) {
                continue;
            }

            try {
                $attributeInstance = $attribute->newInstance();
            } catch (Error $e) {
                $result[] = $this->invalidAttributeOnClass($reflector, $attribute, $e);

                continue;
            }

            switch ($attribute->getName()) {
                case AllowMockObjectsWithoutExpectations::class:
                    assert($attributeInstance instanceof AllowMockObjectsWithoutExpectations);

                    $result[] = Metadata::allowMockObjectsWithoutExpectationsOnClass();

                    break;

                case BackupGlobals::class:
                    assert($attributeInstance instanceof BackupGlobals);

                    $result[] = Metadata::backupGlobalsOnClass($attributeInstance->enabled());

                    break;

                case BackupStaticProperties::class:
                    assert($attributeInstance instanceof BackupStaticProperties);

                    $result[] = Metadata::backupStaticPropertiesOnClass($attributeInstance->enabled());

                    break;

                case CoversNamespace::class:
                    assert($attributeInstance instanceof CoversNamespace);

                    $result[] = Metadata::coversNamespace($attributeInstance->namespace());

                    break;

                case CoversClass::class:
                    assert($attributeInstance instanceof CoversClass);

                    $result[] = Metadata::coversClass($attributeInstance->className());

                    break;

                case CoversClassesThatExtendClass::class:
                    assert($attributeInstance instanceof CoversClassesThatExtendClass);

                    $result[] = Metadata::coversClassesThatExtendClass($attributeInstance->className());

                    break;

                case CoversClassesThatImplementInterface::class:
                    assert($attributeInstance instanceof CoversClassesThatImplementInterface);

                    $result[] = Metadata::coversClassesThatImplementInterface($attributeInstance->interfaceName());

                    break;

                case CoversTrait::class:
                    assert($attributeInstance instanceof CoversTrait);

                    $result[] = Metadata::coversTrait($attributeInstance->traitName());

                    break;

                case CoversFunction::class:
                    assert($attributeInstance instanceof CoversFunction);

                    $result[] = Metadata::coversFunction($attributeInstance->functionName());

                    break;

                case CoversMethod::class:
                    assert($attributeInstance instanceof CoversMethod);

                    $result[] = Metadata::coversMethod(
                        $attributeInstance->className(),
                        $attributeInstance->methodName(),
                    );

                    break;

                case CoversFile::class:
                    assert($attributeInstance instanceof CoversFile);

                    $result[] = Metadata::coversFile($attributeInstance->path());

                    break;

                case UsesFixture::class:
                    assert($attributeInstance instanceof UsesFixture);

                    $declaringFile = $reflector->getFileName();

                    assert($declaringFile !== false && $declaringFile !== '');

                    $result[] = Metadata::usesFixtureOnClass($attributeInstance->path(), $declaringFile);

                    break;

                case CoversDirectory::class:
                    assert($attributeInstance instanceof CoversDirectory);

                    $result[] = Metadata::coversDirectory($attributeInstance->directory());

                    break;

                case CoversDirectoryRecursively::class:
                    assert($attributeInstance instanceof CoversDirectoryRecursively);

                    $result[] = Metadata::coversDirectoryRecursively($attributeInstance->directory());

                    break;

                case CoversNothing::class:
                    $result[] = Metadata::coversNothingOnClass();

                    break;

                case DisableReturnValueGenerationForTestDoubles::class:
                    $result[] = Metadata::disableReturnValueGenerationForTestDoubles();

                    break;

                case DoesNotPerformAssertions::class:
                    $result[] = Metadata::doesNotPerformAssertionsOnClass();

                    break;

                case DoNotRunInParallel::class:
                    $result[] = Metadata::doNotRunInParallelOnClass();

                    break;

                case ExcludeGlobalVariableFromBackup::class:
                    assert($attributeInstance instanceof ExcludeGlobalVariableFromBackup);

                    $result[] = Metadata::excludeGlobalVariableFromBackupOnClass($attributeInstance->globalVariableName());

                    break;

                case ExcludeStaticPropertyFromBackup::class:
                    assert($attributeInstance instanceof ExcludeStaticPropertyFromBackup);

                    $result[] = Metadata::excludeStaticPropertyFromBackupOnClass(
                        $attributeInstance->className(),
                        $attributeInstance->propertyName(),
                    );

                    break;

                case IgnoreDeprecations::class:
                    assert($attributeInstance instanceof IgnoreDeprecations);

                    $result[] = Metadata::ignoreDeprecationsOnClass($attributeInstance->messagePattern());

                    break;

                case IgnorePhpunitDeprecations::class:
                    assert($attributeInstance instanceof IgnorePhpunitDeprecations);

                    $result[] = Metadata::ignorePhpunitDeprecationsOnClass();

                    break;

                case PreserveGlobalState::class:
                    assert($attributeInstance instanceof PreserveGlobalState);

                    $result[] = Metadata::preserveGlobalStateOnClass($attributeInstance->enabled());

                    break;

                case RequiresMethod::class:
                    assert($attributeInstance instanceof RequiresMethod);

                    $result[] = Metadata::requiresMethodOnClass(
                        $attributeInstance->className(),
                        $attributeInstance->methodName(),
                    );

                    break;

                case RequiresClass::class:
                    assert($attributeInstance instanceof RequiresClass);

                    $result[] = Metadata::requiresClassOnClass($attributeInstance->className());

                    break;

                case RequiresFunction::class:
                    assert($attributeInstance instanceof RequiresFunction);

                    $result[] = Metadata::requiresFunctionOnClass($attributeInstance->functionName());

                    break;

                case RequiresOperatingSystem::class:
                    assert($attributeInstance instanceof RequiresOperatingSystem);

                    $result[] = Metadata::requiresOperatingSystemOnClass($attributeInstance->regularExpression());

                    break;

                case RequiresOperatingSystemFamily::class:
                    assert($attributeInstance instanceof RequiresOperatingSystemFamily);

                    $result[] = Metadata::requiresOperatingSystemFamilyOnClass($attributeInstance->operatingSystemFamily());

                    break;

                case RequiresPhp::class:
                    assert($attributeInstance instanceof RequiresPhp);

                    $requirement = $this->requirement(
                        'RequiresPhp',
                        $attributeInstance->versionRequirement(),
                        $className,
                    );

                    if ($requirement !== null) {
                        $result[] = Metadata::requiresPhpOnClass($requirement);
                    }

                    break;

                case RequiresPhpExtension::class:
                    assert($attributeInstance instanceof RequiresPhpExtension);

                    $versionConstraint  = null;
                    $versionRequirement = $attributeInstance->versionRequirement();

                    if ($versionRequirement !== null) {
                        $versionConstraint = $this->requirement(
                            'RequiresPhpExtension',
                            $versionRequirement,
                            $className,
                        );
                    }

                    $result[] = Metadata::requiresPhpExtensionOnClass(
                        $attributeInstance->extension(),
                        $versionConstraint,
                    );

                    break;

                case RequiresPhpunit::class:
                    assert($attributeInstance instanceof RequiresPhpunit);

                    $requirement = $this->requirement(
                        'RequiresPhpunit',
                        $attributeInstance->versionRequirement(),
                        $className,
                    );

                    if ($requirement !== null) {
                        $result[] = Metadata::requiresPhpunitOnClass($requirement);
                    }

                    break;

                case RequiresPhpunitExtension::class:
                    assert($attributeInstance instanceof RequiresPhpunitExtension);

                    $result[] = Metadata::requiresPhpunitExtensionOnClass(
                        $attributeInstance->extensionClass(),
                    );

                    break;

                case RequiresEnvironmentVariable::class:
                    assert($attributeInstance instanceof RequiresEnvironmentVariable);

                    $result[] = Metadata::requiresEnvironmentVariableOnClass(
                        $attributeInstance->environmentVariableName(),
                        $attributeInstance->value(),
                    );

                    break;

                case UseGenerators::class:
                    assert($attributeInstance instanceof UseGenerators);

                    $result[] = Metadata::useGeneratorsOnClass($attributeInstance->className());

                    break;

                case WithEnvironmentVariable::class:
                    assert($attributeInstance instanceof WithEnvironmentVariable);

                    $result[] = Metadata::withEnvironmentVariableOnClass(
                        $attributeInstance->environmentVariableName(),
                        $attributeInstance->value(),
                    );

                    break;

                case RequiresSetting::class:
                    assert($attributeInstance instanceof RequiresSetting);

                    $result[] = Metadata::requiresSettingOnClass(
                        $attributeInstance->setting(),
                        $attributeInstance->value(),
                    );

                    break;

                case RunTestsInParallel::class:
                    $result[] = Metadata::runTestsInParallel();

                    break;

                case RunTestsInSeparateProcesses::class:
                    $result[] = Metadata::runTestsInSeparateProcesses();

                    break;

                case TestDox::class:
                    assert($attributeInstance instanceof TestDox);

                    $result[] = Metadata::testDoxOnClass($attributeInstance->text());

                    break;

                case UsesNamespace::class:
                    assert($attributeInstance instanceof UsesNamespace);

                    $result[] = Metadata::usesNamespace($attributeInstance->namespace());

                    break;

                case UsesClass::class:
                    assert($attributeInstance instanceof UsesClass);

                    $result[] = Metadata::usesClass($attributeInstance->className());

                    break;

                case UsesClassesThatExtendClass::class:
                    assert($attributeInstance instanceof UsesClassesThatExtendClass);

                    $result[] = Metadata::usesClassesThatExtendClass($attributeInstance->className());

                    break;

                case UsesClassesThatImplementInterface::class:
                    assert($attributeInstance instanceof UsesClassesThatImplementInterface);

                    $result[] = Metadata::usesClassesThatImplementInterface($attributeInstance->interfaceName());

                    break;

                case UsesTrait::class:
                    assert($attributeInstance instanceof UsesTrait);

                    $result[] = Metadata::usesTrait($attributeInstance->traitName());

                    break;

                case UsesFunction::class:
                    assert($attributeInstance instanceof UsesFunction);

                    $result[] = Metadata::usesFunction($attributeInstance->functionName());

                    break;

                case UsesMethod::class:
                    assert($attributeInstance instanceof UsesMethod);

                    $result[] = Metadata::usesMethod(
                        $attributeInstance->className(),
                        $attributeInstance->methodName(),
                    );

                    break;

                case UsesFile::class:
                    assert($attributeInstance instanceof UsesFile);

                    $result[] = Metadata::usesFile($attributeInstance->path());

                    break;

                case UsesDirectory::class:
                    assert($attributeInstance instanceof UsesDirectory);

                    $result[] = Metadata::usesDirectory($attributeInstance->directory());

                    break;

                case UsesDirectoryRecursively::class:
                    assert($attributeInstance instanceof UsesDirectoryRecursively);

                    $result[] = Metadata::usesDirectoryRecursively($attributeInstance->directory());

                    break;
            }
        }

        foreach ($this->usesFixtureOnParentClassesOf($reflector) as $usesFixture) {
            $result[] = $usesFixture;
        }

        return MetadataCollection::fromArray(
            array_merge($result, $this->groupsOf($reflector)),
        );
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    public function forMethod(string $className, string $methodName): MetadataCollection
    {
        assert(class_exists($className));
        assert(method_exists($className, $methodName));

        $reflector = new ReflectionMethod($className, $methodName);
        $result    = [];

        foreach ($reflector->getAttributes() as $attribute) {
            if (!str_starts_with($attribute->getName(), 'PHPUnit\\Framework\\Attributes\\')) {
                continue;
            }

            if (!class_exists($attribute->getName())) {
                continue;
            }

            try {
                $attributeInstance = $attribute->newInstance();
            } catch (Error $e) {
                $file    = $reflector->getFileName();
                $line    = $reflector->getStartLine();
                $message = $this->reasonAttributeIsInvalid($attribute, $e);

                assert($file !== false && $file !== '');
                assert($line !== false);
                assert($message !== '');

                $result[] = Metadata::invalidAttributeOnMethod(
                    $this->invalidAttributeMessage(
                        $attribute->getName(),
                        'method ' . $className . '::' . $methodName . '()',
                        $file,
                        $line,
                        $message,
                    ),
                );

                continue;
            }

            switch ($attribute->getName()) {
                case After::class:
                    assert($attributeInstance instanceof After);

                    $result[] = Metadata::after($attributeInstance->priority());

                    break;

                case AfterClass::class:
                    assert($attributeInstance instanceof AfterClass);

                    $result[] = Metadata::afterClass($attributeInstance->priority());

                    break;

                case AllowMockObjectsWithoutExpectations::class:
                    assert($attributeInstance instanceof AllowMockObjectsWithoutExpectations);

                    $result[] = Metadata::allowMockObjectsWithoutExpectationsOnMethod();

                    break;

                case BackupGlobals::class:
                    assert($attributeInstance instanceof BackupGlobals);

                    $result[] = Metadata::backupGlobalsOnMethod($attributeInstance->enabled());

                    break;

                case BackupStaticProperties::class:
                    assert($attributeInstance instanceof BackupStaticProperties);

                    $result[] = Metadata::backupStaticPropertiesOnMethod($attributeInstance->enabled());

                    break;

                case Before::class:
                    assert($attributeInstance instanceof Before);

                    $result[] = Metadata::before($attributeInstance->priority());

                    break;

                case BeforeClass::class:
                    assert($attributeInstance instanceof BeforeClass);

                    $result[] = Metadata::beforeClass($attributeInstance->priority());

                    break;

                case CoversNothing::class:
                    $result[] = Metadata::coversNothingOnMethod();

                    break;

                case DataProvider::class:
                    assert($attributeInstance instanceof DataProvider);

                    $result[] = Metadata::dataProvider($className, $attributeInstance->methodName(), $attributeInstance->validateArgumentCount(), $attributeInstance->skipWhenEmpty());

                    break;

                case DataProviderExternal::class:
                    assert($attributeInstance instanceof DataProviderExternal);

                    $result[] = Metadata::dataProvider($attributeInstance->className(), $attributeInstance->methodName(), $attributeInstance->validateArgumentCount(), $attributeInstance->skipWhenEmpty());

                    break;

                case DataProviderClosure::class:
                    assert($attributeInstance instanceof DataProviderClosure);

                    $result[] = Metadata::dataProviderClosure($attributeInstance->closure(), $attributeInstance->validateArgumentCount());

                    break;

                case Depends::class:
                    assert($attributeInstance instanceof Depends);

                    $result[] = Metadata::dependsOnMethod($className, $attributeInstance->methodName(), false, false);

                    break;

                case DependsUsingDeepClone::class:
                    assert($attributeInstance instanceof DependsUsingDeepClone);

                    $result[] = Metadata::dependsOnMethod($className, $attributeInstance->methodName(), true, false);

                    break;

                case DependsUsingShallowClone::class:
                    assert($attributeInstance instanceof DependsUsingShallowClone);

                    $result[] = Metadata::dependsOnMethod($className, $attributeInstance->methodName(), false, true);

                    break;

                case DependsExternal::class:
                    assert($attributeInstance instanceof DependsExternal);

                    $result[] = Metadata::dependsOnMethod($attributeInstance->className(), $attributeInstance->methodName(), false, false);

                    break;

                case DependsExternalUsingDeepClone::class:
                    assert($attributeInstance instanceof DependsExternalUsingDeepClone);

                    $result[] = Metadata::dependsOnMethod($attributeInstance->className(), $attributeInstance->methodName(), true, false);

                    break;

                case DependsExternalUsingShallowClone::class:
                    assert($attributeInstance instanceof DependsExternalUsingShallowClone);

                    $result[] = Metadata::dependsOnMethod($attributeInstance->className(), $attributeInstance->methodName(), false, true);

                    break;

                case DependsOnClass::class:
                    assert($attributeInstance instanceof DependsOnClass);

                    $result[] = Metadata::dependsOnClass($attributeInstance->className(), false, false);

                    break;

                case DependsOnClassUsingDeepClone::class:
                    assert($attributeInstance instanceof DependsOnClassUsingDeepClone);

                    $result[] = Metadata::dependsOnClass($attributeInstance->className(), true, false);

                    break;

                case DependsOnClassUsingShallowClone::class:
                    assert($attributeInstance instanceof DependsOnClassUsingShallowClone);

                    $result[] = Metadata::dependsOnClass($attributeInstance->className(), false, true);

                    break;

                case DoesNotPerformAssertions::class:
                    assert($attributeInstance instanceof DoesNotPerformAssertions);

                    $result[] = Metadata::doesNotPerformAssertionsOnMethod();

                    break;

                case DoNotRunInParallel::class:
                    $result[] = Metadata::doNotRunInParallelOnMethod();

                    break;

                case ExcludeGlobalVariableFromBackup::class:
                    assert($attributeInstance instanceof ExcludeGlobalVariableFromBackup);

                    $result[] = Metadata::excludeGlobalVariableFromBackupOnMethod($attributeInstance->globalVariableName());

                    break;

                case ExcludeStaticPropertyFromBackup::class:
                    assert($attributeInstance instanceof ExcludeStaticPropertyFromBackup);

                    $result[] = Metadata::excludeStaticPropertyFromBackupOnMethod(
                        $attributeInstance->className(),
                        $attributeInstance->propertyName(),
                    );

                    break;

                case Group::class:
                    assert($attributeInstance instanceof Group);

                    if (!$this->isSizeGroup($attributeInstance->name(), $className, $methodName)) {
                        $this->warnAboutGroupNameThatCannotBeSelected($attributeInstance->name(), $className, $methodName);

                        $result[] = Metadata::groupOnMethod($attributeInstance->name());
                    }

                    break;

                case UsesFixture::class:
                    assert($attributeInstance instanceof UsesFixture);

                    $declaringFile = $reflector->getFileName();

                    assert($declaringFile !== false && $declaringFile !== '');

                    $result[] = Metadata::usesFixtureOnMethod($attributeInstance->path(), $declaringFile);

                    break;

                case IgnoreDeprecations::class:
                    assert($attributeInstance instanceof IgnoreDeprecations);

                    $result[] = Metadata::ignoreDeprecationsOnMethod($attributeInstance->messagePattern());

                    break;

                case IgnorePhpunitDeprecations::class:
                    assert($attributeInstance instanceof IgnorePhpunitDeprecations);

                    $result[] = Metadata::ignorePhpunitDeprecationsOnMethod();

                    break;

                case PostCondition::class:
                    assert($attributeInstance instanceof PostCondition);

                    $result[] = Metadata::postCondition($attributeInstance->priority());

                    break;

                case PreCondition::class:
                    assert($attributeInstance instanceof PreCondition);

                    $result[] = Metadata::preCondition($attributeInstance->priority());

                    break;

                case PreserveGlobalState::class:
                    assert($attributeInstance instanceof PreserveGlobalState);

                    $result[] = Metadata::preserveGlobalStateOnMethod($attributeInstance->enabled());

                    break;

                case RequiresMethod::class:
                    assert($attributeInstance instanceof RequiresMethod);

                    $result[] = Metadata::requiresMethodOnMethod(
                        $attributeInstance->className(),
                        $attributeInstance->methodName(),
                    );

                    break;

                case RequiresClass::class:
                    assert($attributeInstance instanceof RequiresClass);

                    $result[] = Metadata::requiresClassOnMethod($attributeInstance->className());

                    break;

                case RequiresFunction::class:
                    assert($attributeInstance instanceof RequiresFunction);

                    $result[] = Metadata::requiresFunctionOnMethod($attributeInstance->functionName());

                    break;

                case RequiresOperatingSystem::class:
                    assert($attributeInstance instanceof RequiresOperatingSystem);

                    $result[] = Metadata::requiresOperatingSystemOnMethod($attributeInstance->regularExpression());

                    break;

                case RequiresOperatingSystemFamily::class:
                    assert($attributeInstance instanceof RequiresOperatingSystemFamily);

                    $result[] = Metadata::requiresOperatingSystemFamilyOnMethod($attributeInstance->operatingSystemFamily());

                    break;

                case RequiresPhp::class:
                    assert($attributeInstance instanceof RequiresPhp);

                    $requirement = $this->requirement(
                        'RequiresPhp',
                        $attributeInstance->versionRequirement(),
                        $className,
                        $methodName,
                    );

                    if ($requirement !== null) {
                        $result[] = Metadata::requiresPhpOnMethod($requirement);
                    }

                    break;

                case RequiresPhpExtension::class:
                    assert($attributeInstance instanceof RequiresPhpExtension);

                    $versionConstraint  = null;
                    $versionRequirement = $attributeInstance->versionRequirement();

                    if ($versionRequirement !== null) {
                        $versionConstraint = $this->requirement(
                            'RequiresPhpExtension',
                            $versionRequirement,
                            $className,
                            $methodName,
                        );
                    }

                    $result[] = Metadata::requiresPhpExtensionOnMethod(
                        $attributeInstance->extension(),
                        $versionConstraint,
                    );

                    break;

                case RequiresPhpunit::class:
                    assert($attributeInstance instanceof RequiresPhpunit);

                    $requirement = $this->requirement(
                        'RequiresPhpunit',
                        $attributeInstance->versionRequirement(),
                        $className,
                        $methodName,
                    );

                    if ($requirement !== null) {
                        $result[] = Metadata::requiresPhpunitOnMethod($requirement);
                    }

                    break;

                case RequiresPhpunitExtension::class:
                    assert($attributeInstance instanceof RequiresPhpunitExtension);

                    $result[] = Metadata::requiresPhpunitExtensionOnMethod(
                        $attributeInstance->extensionClass(),
                    );

                    break;

                case RequiresEnvironmentVariable::class:
                    assert($attributeInstance instanceof RequiresEnvironmentVariable);

                    $result[] = Metadata::requiresEnvironmentVariableOnMethod(
                        $attributeInstance->environmentVariableName(),
                        $attributeInstance->value(),
                    );

                    break;

                case WithEnvironmentVariable::class:
                    assert($attributeInstance instanceof WithEnvironmentVariable);

                    $result[] = Metadata::withEnvironmentVariableOnMethod(
                        $attributeInstance->environmentVariableName(),
                        $attributeInstance->value(),
                    );

                    break;

                case RequiresSetting::class:
                    assert($attributeInstance instanceof RequiresSetting);

                    $result[] = Metadata::requiresSettingOnMethod(
                        $attributeInstance->setting(),
                        $attributeInstance->value(),
                    );

                    break;

                case Repeat::class:
                    assert($attributeInstance instanceof Repeat);

                    if ($attributeInstance->times() < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Method %s::%s is annotated with #[Repeat] but %d is not a positive integer for the number of repetitions and will not be repeated',
                                $className,
                                $methodName,
                                $attributeInstance->times(),
                            ),
                        );

                        $result[] = Metadata::repeat(1, 1);

                        break;
                    }

                    if ($attributeInstance->failureThreshold() < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Method %s::%s is annotated with #[Repeat] but %d is not a positive integer for the failure threshold and will not be repeated',
                                $className,
                                $methodName,
                                $attributeInstance->failureThreshold(),
                            ),
                        );

                        $result[] = Metadata::repeat(1, 1);

                        break;
                    }

                    $result[] = Metadata::repeat(
                        $attributeInstance->times(),
                        $attributeInstance->failureThreshold(),
                    );

                    break;

                case Property::class:
                    assert($attributeInstance instanceof Property);

                    $examples = $attributeInstance->examples();

                    if ($examples !== null && $examples < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Method %s::%s is annotated with #[Property] but %d is not a positive integer for the number of examples, the configured number of examples is used',
                                $className,
                                $methodName,
                                $examples,
                            ),
                        );

                        $examples = null;
                    }

                    $result[] = Metadata::property($examples);

                    break;

                case GeneratorFor::class:
                    assert($attributeInstance instanceof GeneratorFor);

                    $result[] = Metadata::generatorFor($attributeInstance->className());

                    break;

                case UseGenerators::class:
                    assert($attributeInstance instanceof UseGenerators);

                    $result[] = Metadata::useGeneratorsOnMethod($attributeInstance->className());

                    break;

                case RequireClassification::class:
                    assert($attributeInstance instanceof RequireClassification);

                    $result[] = Metadata::requireClassification($attributeInstance->label(), $attributeInstance->minimumPercentage());

                    break;

                case StateMachineRule::class:
                    assert($attributeInstance instanceof StateMachineRule);

                    $result[] = Metadata::stateMachineRule($attributeInstance->precondition(), $attributeInstance->produces());

                    break;

                case InitializeStateMachine::class:
                    assert($attributeInstance instanceof InitializeStateMachine);

                    $result[] = Metadata::initializeStateMachine($attributeInstance->produces());

                    break;

                case StateMachineInvariant::class:
                    assert($attributeInstance instanceof StateMachineInvariant);

                    $result[] = Metadata::stateMachineInvariant($attributeInstance->atEnd());

                    break;

                case Retry::class:
                    assert($attributeInstance instanceof Retry);

                    if ($attributeInstance->maxAttempts() < 1) {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                'Method %s::%s is annotated with #[Retry] but %d is not a positive integer for the maximum number of attempts and will not be retried',
                                $className,
                                $methodName,
                                $attributeInstance->maxAttempts(),
                            ),
                        );

                        $result[] = Metadata::retry(1);

                        break;
                    }

                    $result[] = Metadata::retry(
                        $attributeInstance->maxAttempts(),
                    );

                    break;

                case RunInSeparateProcess::class:
                    $result[] = Metadata::runInSeparateProcess();

                    break;

                case Test::class:
                    $result[] = Metadata::test();

                    break;

                case TestDox::class:
                    assert($attributeInstance instanceof TestDox);

                    $result[] = Metadata::testDoxOnMethod($attributeInstance->text());

                    break;

                case CounterexampleFormatter::class:
                    assert($attributeInstance instanceof CounterexampleFormatter);

                    $result[] = Metadata::counterexampleFormatter($className, $attributeInstance->methodName());

                    break;

                case CounterexampleFormatterExternal::class:
                    assert($attributeInstance instanceof CounterexampleFormatterExternal);

                    $result[] = Metadata::counterexampleFormatter($attributeInstance->className(), $attributeInstance->methodName());

                    break;

                case TestDoxFormatter::class:
                    assert($attributeInstance instanceof TestDoxFormatter);

                    $result[] = Metadata::testDoxFormatter($className, $attributeInstance->methodName());

                    break;

                case TestDoxFormatterExternal::class:
                    assert($attributeInstance instanceof TestDoxFormatterExternal);

                    $result[] = Metadata::testDoxFormatter($attributeInstance->className(), $attributeInstance->methodName());

                    break;

                case TestWith::class:
                    assert($attributeInstance instanceof TestWith);

                    $result[] = Metadata::testWith($attributeInstance->data(), $attributeInstance->name());

                    break;

                case TestWithJson::class:
                    assert($attributeInstance instanceof TestWithJson);

                    $result[] = Metadata::testWith(
                        json_decode($attributeInstance->json(), true, 512, JSON_THROW_ON_ERROR),
                        $attributeInstance->name(),
                    );

                    break;

                case Ticket::class:
                    assert($attributeInstance instanceof Ticket);

                    $result[] = Metadata::groupOnMethod($attributeInstance->text());

                    break;

                case WithoutErrorHandler::class:
                    assert($attributeInstance instanceof WithoutErrorHandler);

                    $result[] = Metadata::withoutErrorHandler();

                    break;

                case IgnorePhpunitWarnings::class:
                    assert($attributeInstance instanceof IgnorePhpunitWarnings);

                    $result[] = Metadata::ignorePhpunitWarnings($attributeInstance->messagePattern());

                    break;
            }
        }

        foreach ($reflector->getParameters() as $parameter) {
            foreach ($parameter->getAttributes() as $attribute) {
                if ($attribute->getName() !== ForAll::class &&
                    $attribute->getName() !== ForAllExternal::class &&
                    $attribute->getName() !== FromPool::class) {
                    continue;
                }

                try {
                    $attributeInstance = $attribute->newInstance();
                } catch (Error $e) {
                    $file    = $reflector->getFileName();
                    $line    = $reflector->getStartLine();
                    $message = $e->getMessage();

                    assert($file !== false && $file !== '');
                    assert($line !== false);
                    assert($message !== '');

                    $result[] = Metadata::invalidAttributeOnMethod(
                        $this->invalidAttributeMessage(
                            $attribute->getName(),
                            'parameter $' . $parameter->getName() . ' of method ' . $className . '::' . $methodName . '()',
                            $file,
                            $line,
                            $message,
                        ),
                    );

                    continue;
                }

                $parameterName = $parameter->getName();

                assert($parameterName !== '');

                if ($attributeInstance instanceof ForAllExternal) {
                    $result[] = Metadata::forAll($parameterName, $attributeInstance->className(), $attributeInstance->methodName());

                    continue;
                }

                if ($attributeInstance instanceof FromPool) {
                    $result[] = Metadata::fromPool($parameterName, $attributeInstance->pool(), $attributeInstance->consume());

                    continue;
                }

                assert($attributeInstance instanceof ForAll);

                $result[] = Metadata::forAll($parameterName, $className, $attributeInstance->generator());
            }
        }

        return MetadataCollection::fromArray($result);
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    public function forClassAndMethod(string $className, string $methodName): MetadataCollection
    {
        return $this->forClass($className)->mergeWith(
            $this->forMethod($className, $methodName),
        );
    }

    /**
     * A class-level #[UsesFixture] attribute on a parent class counts for the
     * classes that extend it: a parent class that the test classes of a test
     * suite share is where what they have in common is declared, and that
     * includes the fixtures they use. The path remains relative to the file
     * of the parent class the attribute is written in.
     *
     * @param ReflectionClass<object> $class
     *
     * @return list<Metadata>
     */
    private function usesFixtureOnParentClassesOf(ReflectionClass $class): array
    {
        $result = [];
        $parent = $class->getParentClass();

        while ($parent !== false && $parent->getName() !== TestCase::class) {
            foreach ($parent->getAttributes(UsesFixture::class) as $attribute) {
                $declaringFile = $parent->getFileName();

                assert($declaringFile !== false && $declaringFile !== '');

                try {
                    $attributeInstance = $attribute->newInstance();
                } catch (Error $e) {
                    $line    = $parent->getStartLine();
                    $message = $e->getMessage();

                    assert($line !== false);
                    assert($message !== '');

                    $result[] = Metadata::invalidAttributeOnClass(
                        $this->invalidAttributeMessage(
                            $attribute->getName(),
                            'class ' . $parent->getName(),
                            $declaringFile,
                            $line,
                            $message,
                        ),
                    );

                    continue;
                }

                $result[] = Metadata::usesFixtureOnClass($attributeInstance->path(), $declaringFile);
            }

            $parent = $parent->getParentClass();
        }

        return $result;
    }

    /**
     * The groups of the tests of a test class are the union of the groups
     * declared on the test class and on all of its parent classes up to
     * TestCase. A test has only one size, which is declared by the nearest of
     * these classes that declares one.
     *
     * A group that is declared on more than one of these classes is only
     * listed once, as not everything that lists the groups of a test removes
     * duplicates.
     *
     * An attribute that cannot be instantiated is reported for the class that
     * declares it, as the groups that the tests would be in are not known.
     *
     * @param ReflectionClass<object> $class
     *
     * @return list<Metadata>
     */
    private function groupsOf(ReflectionClass $class): array
    {
        $result         = [];
        $groups         = [];
        $sizeIsDeclared = false;
        $current        = $class;

        while ($current !== false && $current->getName() !== TestCase::class) {
            $currentDeclaresSize = false;

            foreach ($this->groupsDeclaredOn($current) as $metadata) {
                if (!$metadata->isGroup()) {
                    $result[] = $metadata;

                    continue;
                }

                assert($metadata instanceof GroupMetadata);

                $groupName = $metadata->groupName();

                if ($groupName === 'small' || $groupName === 'medium' || $groupName === 'large') {
                    $currentDeclaresSize = true;

                    if ($sizeIsDeclared) {
                        continue;
                    }
                }

                if (isset($groups[$groupName])) {
                    continue;
                }

                $groups[$groupName] = true;
                $result[]           = $metadata;
            }

            if ($currentDeclaresSize) {
                $sizeIsDeclared = true;
            }

            $current = $current->getParentClass();
        }

        return $result;
    }

    /**
     * A class is only parsed once, no matter how many test classes extend it,
     * so that a problem with one of its attributes is only reported once.
     *
     * @param ReflectionClass<object> $class
     *
     * @return list<Metadata>
     */
    private function groupsDeclaredOn(ReflectionClass $class): array
    {
        $className = $class->getName();

        if (isset($this->groupsDeclaredOnClass[$className])) {
            return $this->groupsDeclaredOnClass[$className];
        }

        $result = [];

        $small  = false;
        $medium = false;
        $large  = false;

        foreach ($class->getAttributes() as $attribute) {
            if (!isset(self::GROUP_ATTRIBUTES[$attribute->getName()])) {
                continue;
            }

            try {
                $attributeInstance = $attribute->newInstance();
            } catch (Error $e) {
                $result[] = $this->invalidAttributeOnClass($class, $attribute, $e);

                continue;
            }

            switch ($attribute->getName()) {
                case Group::class:
                    assert($attributeInstance instanceof Group);

                    if (!$this->isSizeGroup($attributeInstance->name(), $className)) {
                        $this->warnAboutGroupNameThatCannotBeSelected($attributeInstance->name(), $className);

                        $result[] = Metadata::groupOnClass($attributeInstance->name());
                    }

                    break;

                case Small::class:
                    if (!$medium && !$large) {
                        $result[] = Metadata::groupOnClass('small');

                        $small = true;
                    } else {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                '#[Small] cannot be combined with #[Medium] or #[Large] for %s',
                                $this->testAsString($className),
                            ),
                        );
                    }

                    break;

                case Medium::class:
                    if (!$small && !$large) {
                        $result[] = Metadata::groupOnClass('medium');

                        $medium = true;
                    } else {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                '#[Medium] cannot be combined with #[Small] or #[Large] for %s',
                                $this->testAsString($className),
                            ),
                        );
                    }

                    break;

                case Large::class:
                    if (!$small && !$medium) {
                        $result[] = Metadata::groupOnClass('large');

                        $large = true;
                    } else {
                        $this->emitter->testRunnerTriggeredPhpunitWarning(
                            sprintf(
                                '#[Large] cannot be combined with #[Small] or #[Medium] for %s',
                                $this->testAsString($className),
                            ),
                        );
                    }

                    break;

                case Ticket::class:
                    assert($attributeInstance instanceof Ticket);

                    $result[] = Metadata::groupOnClass($attributeInstance->text());

                    break;
            }
        }

        $this->groupsDeclaredOnClass[$className] = $result;

        return $result;
    }

    /**
     * @param non-empty-string  $groupName
     * @param class-string      $testClassName
     * @param ?non-empty-string $testMethodName
     */
    private function isSizeGroup(string $groupName, string $testClassName, ?string $testMethodName = null): bool
    {
        $_groupName = strtolower(trim($groupName));

        if ($_groupName !== 'small' && $_groupName !== 'medium' && $_groupName !== 'large') {
            return false;
        }

        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'Group name "%s" is not allowed for %s',
                $_groupName,
                $this->testAsString($testClassName, $testMethodName),
            ),
        );

        return true;
    }

    /**
     * The name of a group that the --group and --exclude-group CLI options
     * parse as a conjunction of the names of other groups cannot be used to
     * select the tests in it, see CompiledGroupFilter. The group is still
     * declared: dropping it would take the tests out of a group the test suite
     * is expected to have.
     *
     * The warning also keeps a test file that declares such a group from being
     * skipped by the test index, which never skips a file that PHPUnit had
     * something to say about while it was loaded.
     *
     * @param non-empty-string  $groupName
     * @param class-string      $testClassName
     * @param ?non-empty-string $testMethodName
     */
    private function warnAboutGroupNameThatCannotBeSelected(string $groupName, string $testClassName, ?string $testMethodName = null): void
    {
        if (!CompiledGroupFilter::isConjunction($groupName)) {
            return;
        }

        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'Group name "%s" for %s cannot be used to select tests: "+" combines several group names into a selection of the tests that are in all of them',
                $groupName,
                $this->testAsString($testClassName, $testMethodName),
            ),
        );
    }

    /**
     * @param non-empty-string  $attributeName
     * @param non-empty-string  $versionRequirement
     * @param class-string      $testClassName
     * @param ?non-empty-string $testMethodName
     */
    private function requirement(string $attributeName, string $versionRequirement, string $testClassName, ?string $testMethodName = null): ?Requirement
    {
        if (is_numeric(trim($versionRequirement))) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Attribute %s for test %s has version requirement "%s" without a version comparison operator, the version requirement is ignored (use a version comparison such as ">= 8.1.0" or a version constraint such as "^8.1")',
                    $attributeName,
                    $this->testAsString($testClassName, $testMethodName),
                    $versionRequirement,
                ),
            );

            return null;
        }

        try {
            return Requirement::from($versionRequirement);
        } catch (InvalidVersionRequirementException) {
            return new InvalidVersionRequirement(
                sprintf(
                    'Attribute %s for test %s has invalid version requirement "%s": expected a version constraint (such as "^8.1", "~8.1.0", or "8.1.*") or a version comparison (such as ">= 8.1.0")',
                    $attributeName,
                    $this->testAsString($testClassName, $testMethodName),
                    $versionRequirement,
                ),
            );
        }
    }

    /**
     * @param ReflectionClass<object>     $class
     * @param ReflectionAttribute<object> $attribute
     */
    private function invalidAttributeOnClass(ReflectionClass $class, ReflectionAttribute $attribute, Error $e): InvalidAttribute
    {
        $file    = $class->getFileName();
        $line    = $class->getStartLine();
        $message = $this->reasonAttributeIsInvalid($attribute, $e);

        assert($file !== false && $file !== '');
        assert($line !== false);
        assert($message !== '');

        return Metadata::invalidAttributeOnClass(
            $this->invalidAttributeMessage(
                $attribute->getName(),
                'class ' . $class->getName(),
                $file,
                $line,
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $attributeName
     * @param non-empty-string $target
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $message
     *
     * @return non-empty-string
     */
    private function invalidAttributeMessage(string $attributeName, string $target, string $file, int $line, string $message): string
    {
        return sprintf(
            "Invalid attribute %s for %s in %s:%d\n%s",
            $attributeName,
            $target,
            $file,
            $line,
            $message,
        );
    }

    /**
     * @param ReflectionAttribute<object> $attribute
     */
    private function reasonAttributeIsInvalid(ReflectionAttribute $attribute, Error $error): string
    {
        $flags = Attribute::TARGET_ALL;

        foreach (new ReflectionClass($attribute->getName())->getAttributes(Attribute::class) as $declaration) {
            $flags = $declaration->newInstance()->flags;
        }

        if (($flags & $attribute->getTarget()) !== 0) {
            return $error->getMessage();
        }

        $usedOn = 'class';

        if ($attribute->getTarget() === Attribute::TARGET_METHOD) {
            $usedOn = 'method';
        }

        $canBeUsedOn = 'method';

        if (($flags & Attribute::TARGET_CLASS) !== 0) {
            $canBeUsedOn = 'class';
        }

        if (($flags & Attribute::TARGET_PARAMETER) !== 0) {
            $canBeUsedOn = 'parameter';
        }

        return sprintf(
            'This attribute can only be used on a %s, not on a %s',
            $canBeUsedOn,
            $usedOn,
        );
    }

    /**
     * @param class-string      $testClassName
     * @param ?non-empty-string $testMethodName
     *
     * @return non-empty-string
     */
    private function testAsString(string $testClassName, ?string $testMethodName = null): string
    {
        return sprintf(
            '%s %s%s%s',
            $testMethodName !== null ? 'method' : 'class',
            $testClassName,
            $testMethodName !== null ? '::' : '',
            $testMethodName !== null ? $testMethodName : '',
        );
    }
}
