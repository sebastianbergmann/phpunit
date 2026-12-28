<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Metadata\Api;

use const PHP_OS;
use const PHP_OS_FAMILY;
use const PHP_VERSION;
use function addcslashes;
use function array_column;
use function array_key_exists;
use function assert;
use function class_exists;
use function extension_loaded;
use function function_exists;
use function in_array;
use function ini_get;
use function method_exists;
use function phpversion;
use function preg_match;
use function sprintf;
use PHPUnit\Event\Emitter;
use PHPUnit\Metadata\Parser\Registry;
use PHPUnit\Metadata\RequiresClass;
use PHPUnit\Metadata\RequiresEnvironmentVariable;
use PHPUnit\Metadata\RequiresFunction;
use PHPUnit\Metadata\RequiresMethod;
use PHPUnit\Metadata\RequiresOperatingSystem;
use PHPUnit\Metadata\RequiresOperatingSystemFamily;
use PHPUnit\Metadata\RequiresPhp;
use PHPUnit\Metadata\RequiresPhpExtension;
use PHPUnit\Metadata\RequiresPhpunit;
use PHPUnit\Metadata\RequiresPhpunitExtension;
use PHPUnit\Metadata\RequiresSetting;
use PHPUnit\Metadata\Version\ComparisonRequirement;
use PHPUnit\Metadata\Version\ConstraintRequirement;
use PHPUnit\Metadata\Version\InvalidVersionRequirement;
use PHPUnit\Metadata\Version\Requirement;
use PHPUnit\Runner\Version;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use SebastianBergmann\VersionRequirement\ComparisonRequirement as ComparisonRequirementImplementation;
use SebastianBergmann\VersionRequirement\ConstraintRequirement as ConstraintRequirementImplementation;
use SebastianBergmann\VersionRequirement\Requirement as RequirementImplementation;
use SebastianBergmann\VersionRequirement\VersionComparisonOperator as VersionComparisonOperatorImplementation;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Requirements
{
    private Emitter $emitter;

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @return list<string>
     */
    public function requirementsNotSatisfiedFor(string $className, string $methodName): array
    {
        $notSatisfied = [];

        foreach (Registry::parser()->forClassAndMethod($className, $methodName) as $metadata) {
            if ($metadata->isRequiresPhp()) {
                assert($metadata instanceof RequiresPhp);

                $versionRequirement = $metadata->versionRequirement();

                $this->warnAboutIncompleteVersion($metadata->versionRequirement(), $className, $methodName);

                if (!$this->isSatisfiedBy($versionRequirement, PHP_VERSION)) {
                    $notSatisfied[] = sprintf(
                        'PHP %s is required, but PHP %s is being used.',
                        $versionRequirement->asString(),
                        PHP_VERSION,
                    );
                }
            }

            if ($metadata->isRequiresPhpExtension()) {
                assert($metadata instanceof RequiresPhpExtension);

                $extensionVersion = phpversion($metadata->extension());

                if ($extensionVersion === false) {
                    $extensionVersion = '';
                }

                if ($metadata->hasVersionRequirement()) {
                    $this->warnAboutIncompleteVersion($metadata->versionRequirement(), $className, $methodName);
                }

                if (!extension_loaded($metadata->extension())) {
                    $requiredVersion = '';

                    if ($metadata->hasVersionRequirement()) {
                        $requiredVersion = ' ' . $metadata->versionRequirement()->asString();
                    }

                    $notSatisfied[] = sprintf(
                        'PHP extension %s%s is required, but it is not loaded.',
                        $metadata->extension(),
                        $requiredVersion,
                    );
                } elseif ($metadata->hasVersionRequirement() &&
                    !$this->isSatisfiedBy($metadata->versionRequirement(), $extensionVersion)) {
                    $notSatisfied[] = sprintf(
                        'PHP extension %s %s is required, but version %s is loaded.',
                        $metadata->extension(),
                        $metadata->versionRequirement()->asString(),
                        $extensionVersion,
                    );
                }
            }

            if ($metadata->isRequiresPhpunit()) {
                assert($metadata instanceof RequiresPhpunit);

                $versionRequirement = $metadata->versionRequirement();

                $this->warnAboutIncompleteVersion($metadata->versionRequirement(), $className, $methodName);

                if (!$this->isSatisfiedBy($versionRequirement, Version::id())) {
                    $notSatisfied[] = sprintf(
                        'PHPUnit %s is required, but PHPUnit %s is being used.',
                        $versionRequirement->asString(),
                        Version::id(),
                    );
                }
            }

            if ($metadata->isRequiresPhpunitExtension()) {
                assert($metadata instanceof RequiresPhpunitExtension);

                $configuration = ConfigurationRegistry::get();

                $extensionBootstrappers = array_column($configuration->extensionBootstrappers(), 'className');

                if ($configuration->noExtensions() || !in_array($metadata->extensionClass(), $extensionBootstrappers, true)) {
                    $notSatisfied[] = sprintf(
                        'PHPUnit extension "%s" is required.',
                        $metadata->extensionClass(),
                    );
                }
            }

            if ($metadata->isRequiresEnvironmentVariable()) {
                assert($metadata instanceof RequiresEnvironmentVariable);

                $environmentVariableName = $metadata->environmentVariableName();
                $environmentVariables    = $_ENV;

                if (!array_key_exists($environmentVariableName, $environmentVariables) ||
                    $metadata->value() === null && $environmentVariables[$environmentVariableName] === '') {
                    $notSatisfied[] = sprintf('Environment variable "%s" is required.', $environmentVariableName);

                    continue;
                }

                if ($metadata->value() !== null && $environmentVariables[$environmentVariableName] !== $metadata->value()) {
                    $notSatisfied[] = sprintf(
                        'Environment variable "%s" is required to be "%s".',
                        $environmentVariableName,
                        $metadata->value(),
                    );
                }
            }

            if ($metadata->isRequiresOperatingSystemFamily()) {
                assert($metadata instanceof RequiresOperatingSystemFamily);

                if ($metadata->operatingSystemFamily() !== PHP_OS_FAMILY) {
                    $notSatisfied[] = sprintf(
                        'Operating system %s is required.',
                        $metadata->operatingSystemFamily(),
                    );
                }
            }

            if ($metadata->isRequiresOperatingSystem()) {
                assert($metadata instanceof RequiresOperatingSystem);

                $pattern = sprintf(
                    '/%s/i',
                    addcslashes($metadata->operatingSystem(), '/'),
                );

                if (preg_match($pattern, PHP_OS) === 0) {
                    $notSatisfied[] = sprintf(
                        'Operating system %s is required.',
                        $metadata->operatingSystem(),
                    );
                }
            }

            if ($metadata->isRequiresFunction()) {
                assert($metadata instanceof RequiresFunction);

                if (!function_exists($metadata->functionName())) {
                    $notSatisfied[] = sprintf(
                        'Function %s() is required.',
                        $metadata->functionName(),
                    );
                }
            }

            if ($metadata->isRequiresMethod()) {
                assert($metadata instanceof RequiresMethod);

                try {
                    if (!method_exists($metadata->className(), $metadata->methodName())) {
                        $notSatisfied[] = sprintf(
                            'Method %s::%s() is required.',
                            $metadata->className(),
                            $metadata->methodName(),
                        );
                    }
                } catch (Throwable $t) {
                    $notSatisfied[] = sprintf(
                        'Method %s::%s() is required, but class %s cannot be loaded: %s',
                        $metadata->className(),
                        $metadata->methodName(),
                        $metadata->className(),
                        $t->getMessage(),
                    );
                }
            }

            if ($metadata->isRequiresClass()) {
                assert($metadata instanceof RequiresClass);

                try {
                    if (!class_exists($metadata->className())) {
                        $notSatisfied[] = sprintf(
                            'Class %s is required.',
                            $metadata->className(),
                        );
                    }
                } catch (Throwable $t) {
                    $notSatisfied[] = sprintf(
                        'Class %s is required, but it cannot be loaded: %s',
                        $metadata->className(),
                        $t->getMessage(),
                    );
                }
            }

            if ($metadata->isRequiresSetting()) {
                assert($metadata instanceof RequiresSetting);

                if (ini_get($metadata->setting()) !== $metadata->value()) {
                    $notSatisfied[] = sprintf(
                        'Setting "%s" is required to be "%s".',
                        $metadata->setting(),
                        $metadata->value(),
                    );
                }
            }
        }

        return $notSatisfied;
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @return list<non-empty-string>
     */
    public function invalidVersionRequirementsFor(string $className, string $methodName): array
    {
        $invalid = [];

        foreach (Registry::parser()->forClassAndMethod($className, $methodName) as $metadata) {
            $versionRequirement = null;

            if ($metadata->isRequiresPhp()) {
                assert($metadata instanceof RequiresPhp);

                $versionRequirement = $metadata->versionRequirement();
            } elseif ($metadata->isRequiresPhpunit()) {
                assert($metadata instanceof RequiresPhpunit);

                $versionRequirement = $metadata->versionRequirement();
            } elseif ($metadata->isRequiresPhpExtension()) {
                assert($metadata instanceof RequiresPhpExtension);

                if ($metadata->hasVersionRequirement()) {
                    $versionRequirement = $metadata->versionRequirement();
                }
            }

            if ($versionRequirement instanceof InvalidVersionRequirement) {
                $invalid[] = $versionRequirement->asString();
            }
        }

        return $invalid;
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    public function requiresXdebug(string $className, string $methodName): bool
    {
        foreach (Registry::parser()->forClassAndMethod($className, $methodName) as $metadata) {
            if ($metadata->isRequiresPhpExtension()) {
                if ($metadata->extension() === 'xdebug') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    private function warnAboutIncompleteVersion(Requirement $versionRequirement, string $className, string $methodName): void
    {
        $implementation = $this->implementation($versionRequirement);

        if ($implementation === null || $implementation->isComplete()) {
            return;
        }

        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'Version requirement "%s" used by %s::%s() is incomplete, expected a version that consists of major, minor, and patch level ("8.5.0" instead of "8.5", for example)',
                $versionRequirement->asString(),
                $className,
                $methodName,
            ),
        );
    }

    private function isSatisfiedBy(Requirement $versionRequirement, string $version): bool
    {
        $implementation = $this->implementation($versionRequirement);

        if ($implementation === null) {
            return false;
        }

        return $implementation->isSatisfiedBy($version);
    }

    /**
     * Returns null for an invalid version requirement, which is never satisfied.
     */
    private function implementation(Requirement $versionRequirement): ?RequirementImplementation
    {
        if ($versionRequirement instanceof ComparisonRequirement) {
            return new ComparisonRequirementImplementation(
                $versionRequirement->version(),
                new VersionComparisonOperatorImplementation($versionRequirement->operator()->asString()),
            );
        }

        if ($versionRequirement instanceof ConstraintRequirement) {
            return new ConstraintRequirementImplementation($versionRequirement->asString());
        }

        assert($versionRequirement instanceof InvalidVersionRequirement);

        return null;
    }
}
