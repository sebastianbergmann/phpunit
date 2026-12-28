<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework;

use const PHP_INT_MAX;
use function array_merge;
use function assert;
use function get_parent_class;
use function intdiv;
use function preg_match;
use function range;
use function sprintf;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\PropertyBased\InvalidPropertyException;
use PHPUnit\Framework\PropertyBased\PropertyDefinitionBuilder;
use PHPUnit\Metadata\Api\DataProvider;
use PHPUnit\Metadata\Api\Groups;
use PHPUnit\Metadata\Api\ProvidedData;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Metadata\BackupGlobals;
use PHPUnit\Metadata\BackupStaticProperties;
use PHPUnit\Metadata\ExcludeGlobalVariableFromBackup;
use PHPUnit\Metadata\ExcludeStaticPropertyFromBackup;
use PHPUnit\Metadata\Metadata;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;
use PHPUnit\Metadata\PreserveGlobalState;
use PHPUnit\Metadata\Property as PropertyMetadata;
use PHPUnit\Metadata\Repeat as RepeatMetadata;
use PHPUnit\Metadata\Retry as RetryMetadata;
use PHPUnit\Runner\ErrorHandler;
use PHPUnit\Runner\Filter\CompiledNameFilter;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-type BackupSettings array{backupGlobals: ?true, backupGlobalsExcludeList: list<string>, backupStaticProperties: ?true, backupStaticPropertiesExcludeList: array<class-string, list<non-empty-string>>}
 */
final readonly class TestBuilder
{
    private Emitter $emitter;

    public function __construct(Emitter $emitter)
    {
        $this->emitter = $emitter;
    }

    /**
     * @param ReflectionClass<TestCase> $theClass
     * @param non-empty-string          $methodName
     * @param list<non-empty-string>    $groups
     * @param positive-int              $numberOfRuns
     * @param positive-int              $failureThreshold
     * @param positive-int              $maxAttempts
     *
     * @throws InvalidDataProviderException
     * @throws InvalidPropertyException
     */
    public function build(ReflectionClass $theClass, string $methodName, array $groups = [], int $numberOfRuns = 1, int $failureThreshold = 1, int $maxAttempts = 1): Test
    {
        $className                = $theClass->getName();
        $runTestInSeparateProcess = $this->shouldTestMethodBeRunInSeparateProcess($className, $methodName);
        $preserveGlobalState      = $this->shouldGlobalStateBePreserved($className, $methodName);
        $backupSettings           = $this->backupSettings($className, $methodName);

        $propertyMetadata = MetadataRegistry::parser()->forMethod($className, $methodName)->isProperty();

        // repetition, retrying, and process isolation do not apply to a property
        if ($propertyMetadata->isNotEmpty()) {
            $metadata = $propertyMetadata->asArray()[0];

            assert($metadata instanceof PropertyMetadata);

            return $this->buildPropertyTestSuite(
                $className,
                $methodName,
                $metadata,
                $preserveGlobalState,
                $backupSettings,
                $groups,
            );
        }

        $repeatMetadata = MetadataRegistry::parser()->forMethod($className, $methodName)->isRepeat();

        if ($repeatMetadata->isNotEmpty()) {
            $metadata = $repeatMetadata->asArray()[0];

            assert($metadata instanceof RepeatMetadata);

            $numberOfRuns     = $metadata->times();
            $failureThreshold = $metadata->failureThreshold();

            // an attribute that does not ask for more than one run does not select
            // repetition, so it neither conflicts with --retry nor makes the
            // eligibility of the method relevant
            if ($numberOfRuns > 1) {
                // a method-level #[Repeat] attribute takes precedence over the --retry CLI option
                $maxAttempts = 1;

                $this->warnWhenMethodIsIneligible('Repeat', 'repeated', $theClass, $className, $methodName);
            }
        }

        $retryMetadata = MetadataRegistry::parser()->forMethod($className, $methodName)->isRetry();

        if ($retryMetadata->isNotEmpty()) {
            if ($repeatMetadata->isNotEmpty()) {
                $this->emitter->testRunnerTriggeredPhpunitWarning(
                    sprintf(
                        'Method %s::%s is annotated with both #[Repeat] and #[Retry], the #[Retry] attribute is ignored',
                        $className,
                        $methodName,
                    ),
                );
            } else {
                $metadata = $retryMetadata->asArray()[0];

                assert($metadata instanceof RetryMetadata);

                $maxAttempts = $metadata->maxAttempts();

                if ($maxAttempts > 1) {
                    $this->warnWhenMethodIsIneligible('Retry', 'retried', $theClass, $className, $methodName);
                }
            }
        }

        $retry = $maxAttempts > 1 &&
                 $this->isEligibleForRepeatOrRetry($theClass, $className, $methodName);

        if ($retry) {
            // #[Retry] takes precedence over --repeat
            $numberOfRuns = 1;
        }

        $repeat = $numberOfRuns > 1 &&
                  $this->isEligibleForRepeatOrRetry($theClass, $className, $methodName);

        $data = null;

        try {
            ErrorHandler::instance()->enterTestCaseContext($className, $methodName);

            if ($this->requirementsSatisfied($className, $methodName) &&
                !$this->filterExcludesMethod($className, $methodName)) {
                $data = new DataProvider($this->emitter)->providedData($className, $methodName);
            }
        } finally {
            ErrorHandler::instance()->leaveTestCaseContext();
        }

        if ($data !== null && $data !== []) {
            $numberOfRunsPerDataSet = 1;
            $maxAttemptsPerDataSet  = 1;

            if ($repeat) {
                $numberOfRunsPerDataSet = $numberOfRuns;
            }

            if ($retry) {
                $maxAttemptsPerDataSet = $maxAttempts;
            }

            return $this->buildDataProviderTestSuite(
                $methodName,
                $className,
                $data,
                $runTestInSeparateProcess,
                $preserveGlobalState,
                $backupSettings,
                $groups,
                $numberOfRunsPerDataSet,
                $failureThreshold,
                $maxAttemptsPerDataSet,
            );
        }

        if ($retry) {
            return $this->buildRetryTestSuite(
                $className,
                $methodName,
                $maxAttempts,
                $runTestInSeparateProcess,
                $preserveGlobalState,
                $backupSettings,
                $groups,
            );
        }

        if ($repeat) {
            return $this->buildRepeatTestSuite(
                $className,
                $methodName,
                $numberOfRuns,
                $failureThreshold,
                $runTestInSeparateProcess,
                $preserveGlobalState,
                $backupSettings,
                $groups,
            );
        }

        $test = new $className($methodName);

        if ($data === []) {
            $test->setEmptyDataProviderSkipMessage(
                'The data provider for this test provided no data, which is explicitly permitted',
            );
        }

        $this->configureTestCase(
            $test,
            $runTestInSeparateProcess,
            $preserveGlobalState,
            $backupSettings,
        );

        return $test;
    }

    /**
     * Applies to a test case the configuration that build() derives from the
     * metadata of the test method and from the configuration of the test
     * runner: process isolation, the preservation of global state, and the
     * backup of global variables and static properties.
     *
     * This is for test cases that are not built here but recreated from their
     * description, in a worker process of a parallel test run, so that such a
     * test case is configured exactly as it would be in a sequential run.
     *
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     */
    public function configure(TestCase $test, string $className, string $methodName): void
    {
        $this->configureTestCase(
            $test,
            $this->shouldTestMethodBeRunInSeparateProcess($className, $methodName),
            $this->shouldGlobalStateBePreserved($className, $methodName),
            $this->backupSettings($className, $methodName),
        );
    }

    /**
     * @param non-empty-string       $methodName
     * @param class-string<TestCase> $className
     * @param array<ProvidedData>    $data
     * @param BackupSettings         $backupSettings
     * @param list<non-empty-string> $groups
     * @param positive-int           $numberOfRuns
     * @param positive-int           $failureThreshold
     * @param positive-int           $maxAttempts
     */
    private function buildDataProviderTestSuite(string $methodName, string $className, array $data, bool $runTestInSeparateProcess, ?bool $preserveGlobalState, array $backupSettings, array $groups, int $numberOfRuns = 1, int $failureThreshold = 1, int $maxAttempts = 1): DataProviderTestSuite
    {
        $dataProviderTestSuite = DataProviderTestSuite::empty(
            $className . '::' . $methodName,
            $this->emitter,
        );

        $groups = array_merge(
            $groups,
            (new Groups)->groups($className, $methodName),
        );

        foreach ($data as $_dataName => $_data) {
            if ($maxAttempts > 1) {
                $factory = function () use ($className, $methodName, $_dataName, $_data, $runTestInSeparateProcess, $preserveGlobalState, $backupSettings): TestCase
                {
                    $test = new $className($methodName);

                    $test->setData($_dataName, $_data->value());

                    $this->configureTestCase(
                        $test,
                        $runTestInSeparateProcess,
                        $preserveGlobalState,
                        $backupSettings,
                    );

                    return $test;
                };

                $dataProviderTestSuite->addTest(
                    RetryTestSuite::fromTestCase(
                        $className . '::' . $methodName . '#' . $_dataName,
                        $this->emitter,
                        $factory(),
                        $maxAttempts,
                        $factory,
                        $groups,
                    ),
                    $groups,
                );
            } elseif ($numberOfRuns > 1) {
                $tests = [];

                foreach (range(1, $numberOfRuns) as $i) {
                    $_test = new $className($methodName);

                    $_test->setData($_dataName, $_data->value());
                    $_test->setRepetition($i, $numberOfRuns);

                    $this->configureTestCase(
                        $_test,
                        $runTestInSeparateProcess,
                        $preserveGlobalState,
                        $backupSettings,
                    );

                    $tests[] = $_test;
                }

                $dataProviderTestSuite->addTest(
                    RepeatTestSuite::fromTests(
                        $className . '::' . $methodName . '#' . $_dataName,
                        $this->emitter,
                        $tests,
                        $failureThreshold,
                        $groups,
                    ),
                    $groups,
                );
            } else {
                $_test = new $className($methodName);

                $_test->setData($_dataName, $_data->value());

                $this->configureTestCase(
                    $_test,
                    $runTestInSeparateProcess,
                    $preserveGlobalState,
                    $backupSettings,
                );

                $dataProviderTestSuite->addTest($_test, $groups);
            }
        }

        return $dataProviderTestSuite;
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     * @param positive-int           $numberOfRuns
     * @param positive-int           $failureThreshold
     * @param BackupSettings         $backupSettings
     * @param list<non-empty-string> $groups
     */
    private function buildRepeatTestSuite(string $className, string $methodName, int $numberOfRuns, int $failureThreshold, bool $runTestInSeparateProcess, ?bool $preserveGlobalState, array $backupSettings, array $groups): RepeatTestSuite
    {
        $tests = [];

        foreach (range(1, $numberOfRuns) as $i) {
            $test = new $className($methodName);

            $test->setRepetition($i, $numberOfRuns);

            $this->configureTestCase(
                $test,
                $runTestInSeparateProcess,
                $preserveGlobalState,
                $backupSettings,
            );

            $tests[] = $test;
        }

        $groups = array_merge(
            $groups,
            (new Groups)->groups($className, $methodName),
        );

        return RepeatTestSuite::fromTests(
            $className . '::' . $methodName,
            $this->emitter,
            $tests,
            $failureThreshold,
            $groups,
        );
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     * @param positive-int           $maxAttempts
     * @param BackupSettings         $backupSettings
     * @param list<non-empty-string> $groups
     */
    private function buildRetryTestSuite(string $className, string $methodName, int $maxAttempts, bool $runTestInSeparateProcess, ?bool $preserveGlobalState, array $backupSettings, array $groups): RetryTestSuite
    {
        $factory = function () use ($className, $methodName, $runTestInSeparateProcess, $preserveGlobalState, $backupSettings): TestCase
        {
            $test = new $className($methodName);

            $this->configureTestCase(
                $test,
                $runTestInSeparateProcess,
                $preserveGlobalState,
                $backupSettings,
            );

            return $test;
        };

        $groups = array_merge(
            $groups,
            (new Groups)->groups($className, $methodName),
        );

        return RetryTestSuite::fromTestCase(
            $className . '::' . $methodName,
            $this->emitter,
            $factory(),
            $maxAttempts,
            $factory,
            $groups,
        );
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     * @param BackupSettings         $backupSettings
     * @param list<non-empty-string> $groups
     *
     * @throws InvalidPropertyException
     */
    private function buildPropertyTestSuite(string $className, string $methodName, PropertyMetadata $metadata, ?bool $preserveGlobalState, array $backupSettings, array $groups): PropertyTestSuite
    {
        $this->warnWhenPropertyIsAnnotatedWithIneligibleAttributes($className, $methodName);

        $definition = null;

        try {
            ErrorHandler::instance()->enterTestCaseContext($className, $methodName);

            // a property whose requirements are not met is skipped before
            // arguments are generated for it, and one that the filter excludes
            // is not run at all
            if ($this->requirementsSatisfied($className, $methodName) &&
                !$this->filterExcludesMethod($className, $methodName)) {
                $definition = new PropertyDefinitionBuilder()->build($className, $methodName);
            }
        } finally {
            ErrorHandler::instance()->leaveTestCaseContext();
        }

        $factory = function () use ($className, $methodName, $preserveGlobalState, $backupSettings): TestCase
        {
            $test = new $className($methodName);

            $this->configureTestCase(
                $test,
                false,
                $preserveGlobalState,
                $backupSettings,
            );

            return $test;
        };

        $groups = array_merge(
            $groups,
            (new Groups)->groups($className, $methodName),
        );

        return PropertyTestSuite::fromTestCase(
            $className . '::' . $methodName,
            $this->emitter,
            $factory(),
            $definition,
            $this->numberOfExamples($metadata),
            $factory,
            $groups,
        );
    }

    /**
     * The number of examples of a property is the one that is specified for
     * it, or else the configured default, multiplied by the configured
     * multiplier.
     *
     * @return positive-int
     */
    private function numberOfExamples(PropertyMetadata $metadata): int
    {
        $numberOfExamples = $metadata->examples();
        $multiplier       = ConfigurationRegistry::get()->propertyExamplesMultiplier();

        if ($numberOfExamples === null) {
            $numberOfExamples = ConfigurationRegistry::get()->propertyExamples();
        }

        // the number of examples is not limited, so the product could exceed
        // the largest integer
        if ($numberOfExamples > intdiv(PHP_INT_MAX, $multiplier)) {
            return PHP_INT_MAX;
        }

        return $numberOfExamples * $multiplier;
    }

    /**
     * @param BackupSettings $backupSettings
     */
    private function configureTestCase(TestCase $test, bool $runTestInSeparateProcess, ?bool $preserveGlobalState, array $backupSettings): void
    {
        if ($runTestInSeparateProcess) {
            $test->setRunTestInSeparateProcess(true);
        }

        if ($preserveGlobalState !== null) {
            $test->setPreserveGlobalState($preserveGlobalState);
        }

        if ($backupSettings['backupGlobals'] !== null) {
            $test->setBackupGlobals($backupSettings['backupGlobals']);
        } else {
            $test->setBackupGlobals(ConfigurationRegistry::get()->backupGlobals());
        }

        $test->setBackupGlobalsExcludeList($backupSettings['backupGlobalsExcludeList']);

        if ($backupSettings['backupStaticProperties'] !== null) {
            $test->setBackupStaticProperties($backupSettings['backupStaticProperties']);
        } else {
            $test->setBackupStaticProperties(ConfigurationRegistry::get()->backupStaticProperties());
        }

        /** @var array<class-string, list<non-empty-string>> $backupStaticPropertiesExcludeList */
        $backupStaticPropertiesExcludeList = $backupSettings['backupStaticPropertiesExcludeList'];

        $test->setBackupStaticPropertiesExcludeList($backupStaticPropertiesExcludeList);
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     *
     * @return BackupSettings
     */
    private function backupSettings(string $className, string $methodName): array
    {
        $metadataForClass          = MetadataRegistry::parser()->forClass($className);
        $metadataForMethod         = MetadataRegistry::parser()->forMethod($className, $methodName);
        $metadataForClassAndMethod = MetadataRegistry::parser()->forClassAndMethod($className, $methodName);

        $backupGlobals            = null;
        $backupGlobalsExcludeList = [];

        $backupGlobalsMetadata = $this->methodOrClassLevelMetadata(
            $metadataForMethod->isBackupGlobals(),
            $metadataForClass->isBackupGlobals(),
        );

        if ($backupGlobalsMetadata !== null) {
            assert($backupGlobalsMetadata instanceof BackupGlobals);

            if ($backupGlobalsMetadata->enabled()) {
                $backupGlobals = true;
            }
        }

        foreach ($metadataForClassAndMethod->isExcludeGlobalVariableFromBackup() as $metadata) {
            assert($metadata instanceof ExcludeGlobalVariableFromBackup);

            $backupGlobalsExcludeList[] = $metadata->globalVariableName();
        }

        $backupStaticProperties            = null;
        $backupStaticPropertiesExcludeList = [];

        $backupStaticPropertiesMetadata = $this->methodOrClassLevelMetadata(
            $metadataForMethod->isBackupStaticProperties(),
            $metadataForClass->isBackupStaticProperties(),
        );

        if ($backupStaticPropertiesMetadata !== null) {
            assert($backupStaticPropertiesMetadata instanceof BackupStaticProperties);

            if ($backupStaticPropertiesMetadata->enabled()) {
                $backupStaticProperties = true;
            }
        }

        foreach ($metadataForClassAndMethod->isExcludeStaticPropertyFromBackup() as $metadata) {
            assert($metadata instanceof ExcludeStaticPropertyFromBackup);

            if (!isset($backupStaticPropertiesExcludeList[$metadata->className()])) {
                $backupStaticPropertiesExcludeList[$metadata->className()] = [];
            }

            $backupStaticPropertiesExcludeList[$metadata->className()][] = $metadata->propertyName();
        }

        return [
            'backupGlobals'                     => $backupGlobals,
            'backupGlobalsExcludeList'          => $backupGlobalsExcludeList,
            'backupStaticProperties'            => $backupStaticProperties,
            'backupStaticPropertiesExcludeList' => $backupStaticPropertiesExcludeList,
        ];
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     */
    private function shouldGlobalStateBePreserved(string $className, string $methodName): ?bool
    {
        $metadata = $this->methodOrClassLevelMetadata(
            MetadataRegistry::parser()->forMethod($className, $methodName)->isPreserveGlobalState(),
            MetadataRegistry::parser()->forClass($className)->isPreserveGlobalState(),
        );

        if ($metadata === null) {
            return null;
        }

        assert($metadata instanceof PreserveGlobalState);

        return $metadata->enabled();
    }

    /**
     * Metadata on a test method takes precedence over metadata on the class
     * that declares it.
     */
    private function methodOrClassLevelMetadata(MetadataCollection $forMethod, MetadataCollection $forClass): ?Metadata
    {
        if ($forMethod->isNotEmpty()) {
            return $forMethod->asArray()[0];
        }

        if ($forClass->isNotEmpty()) {
            return $forClass->asArray()[0];
        }

        return null;
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     */
    private function shouldTestMethodBeRunInSeparateProcess(string $className, string $methodName): bool
    {
        if ($this->classThatRunsTestsInSeparateProcesses($className) !== null) {
            return true;
        }

        if (MetadataRegistry::parser()->forMethod($className, $methodName)->isRunInSeparateProcess()->isNotEmpty()) {
            return true;
        }

        return false;
    }

    /**
     * Returns the class, the given one or one of its parent classes, that is
     * annotated with #[RunTestsInSeparateProcesses], or null when none is.
     *
     * @param class-string $className
     *
     * @return ?class-string
     */
    private function classThatRunsTestsInSeparateProcesses(string $className): ?string
    {
        $class = $className;

        do {
            if (MetadataRegistry::parser()->forClass($class)->isRunTestsInSeparateProcesses()->isNotEmpty()) {
                return $class;
            }
        } while (($class = get_parent_class($class)) !== false);

        return null;
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    private function requirementsSatisfied(string $className, string $methodName): bool
    {
        return new Requirements($this->emitter)->requirementsNotSatisfiedFor($className, $methodName) === [];
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     */
    private function filterExcludesMethod(string $className, string $methodName): bool
    {
        $configuration = ConfigurationRegistry::get();

        if (!$configuration->hasFilter()) {
            return false;
        }

        $filter = CompiledNameFilter::from($configuration->filter());

        if (!$filter->constrainsMethodName()) {
            return false;
        }

        $result = @preg_match($filter->methodNameRegularExpression(), $className . '::' . $methodName);

        if ($result === false) {
            return false;
        }

        return $result === 0;
    }

    /**
     * A test method is eligible for repetition and retrying when it declares
     * an explicit void return type and does not depend on another test.
     *
     * @param ReflectionClass<TestCase> $theClass
     * @param class-string<TestCase>    $className
     * @param non-empty-string          $methodName
     */
    private function isEligibleForRepeatOrRetry(ReflectionClass $theClass, string $className, string $methodName): bool
    {
        return $this->hasVoidReturnType($theClass->getMethod($methodName)) &&
               $this->doesNotDependOnAnotherTest($className, $methodName);
    }

    /**
     * @param 'Repeat'|'Retry'          $attribute
     * @param 'repeated'|'retried'      $verb
     * @param ReflectionClass<TestCase> $theClass
     * @param class-string<TestCase>    $className
     * @param non-empty-string          $methodName
     */
    private function warnWhenMethodIsIneligible(string $attribute, string $verb, ReflectionClass $theClass, string $className, string $methodName): void
    {
        if (!$this->hasVoidReturnType($theClass->getMethod($methodName))) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Method %s::%s is annotated with #[%s] but does not have a void return type declaration and will not be %s',
                    $className,
                    $methodName,
                    $attribute,
                    $verb,
                ),
            );
        }

        if (!$this->doesNotDependOnAnotherTest($className, $methodName)) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Method %s::%s is annotated with #[%s] but depends on another test and will not be %s',
                    $className,
                    $methodName,
                    $attribute,
                    $verb,
                ),
            );
        }
    }

    /**
     * @param class-string<TestCase> $className
     * @param non-empty-string       $methodName
     */
    private function warnWhenPropertyIsAnnotatedWithIneligibleAttributes(string $className, string $methodName): void
    {
        $metadata = MetadataRegistry::parser()->forMethod($className, $methodName);

        foreach ($metadata->isRepeat() as $repeat) {
            assert($repeat instanceof RepeatMetadata);

            if ($repeat->times() > 1) {
                $this->warnAboutIneligibleProperty($className, $methodName, 'Repeat', 'repeated');
            }
        }

        foreach ($metadata->isRetry() as $retry) {
            assert($retry instanceof RetryMetadata);

            if ($retry->maxAttempts() > 1) {
                $this->warnAboutIneligibleProperty($className, $methodName, 'Retry', 'retried');
            }
        }

        if ($metadata->isRunInSeparateProcess()->isNotEmpty()) {
            $this->warnAboutIneligibleProperty($className, $methodName, 'RunInSeparateProcess', 'run in a separate process');
        }

        if ($metadata->isTestDoxFormatter()->isNotEmpty()) {
            $this->warnAboutIneligibleProperty($className, $methodName, 'TestDoxFormatter', 'described by its TestDox formatter');
        }

        $class = $this->classThatRunsTestsInSeparateProcesses($className);

        if ($class !== null) {
            $this->emitter->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    'Class %s is annotated with #[RunTestsInSeparateProcesses] but %s::%s is a property and will not be run in a separate process',
                    $class,
                    $className,
                    $methodName,
                ),
            );
        }
    }

    /**
     * @param class-string<TestCase>                                                                $className
     * @param non-empty-string                                                                      $methodName
     * @param 'Repeat'|'Retry'|'RunInSeparateProcess'|'TestDoxFormatter'                            $attribute
     * @param 'described by its TestDox formatter'|'repeated'|'retried'|'run in a separate process' $consequence
     */
    private function warnAboutIneligibleProperty(string $className, string $methodName, string $attribute, string $consequence): void
    {
        $this->emitter->testRunnerTriggeredPhpunitWarning(
            sprintf(
                'Method %s::%s is annotated with #[%s] but is a property and will not be %s',
                $className,
                $methodName,
                $attribute,
                $consequence,
            ),
        );
    }

    private function hasVoidReturnType(ReflectionMethod $method): bool
    {
        if (!$method->hasReturnType()) {
            return false;
        }

        $returnType = $method->getReturnType();

        if (!$returnType instanceof ReflectionNamedType) {
            return false;
        }

        return $returnType->getName() === 'void';
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     */
    private function doesNotDependOnAnotherTest(string $className, string $methodName): bool
    {
        $metadata = MetadataRegistry::parser()->forClassAndMethod($className, $methodName);

        return $metadata->isDepends()->isEmpty();
    }
}
