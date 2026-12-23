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

use function array_any;
use function array_keys;
use function array_merge;
use function array_values;
use function assert;
use function chdir;
use function clearstatcache;
use function error_clear_last;
use function getcwd;
use function implode;
use function is_callable;
use function libxml_clear_errors;
use function method_exists;
use function realpath;
use function sprintf;
use function str_contains;
use AssertionError;
use PHPUnit\Event;
use PHPUnit\Event\NoPreviousThrowableException;
use PHPUnit\Framework\MockObject\Exception as MockObjectException;
use PHPUnit\Framework\MockObject\InvocationJournal;
use PHPUnit\Framework\MockObject\InvocationJournalImplementation;
use PHPUnit\Framework\MockObject\MockBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\NonPositiveRequiredInvocationsException;
use PHPUnit\Framework\MockObject\Rule\InvokedAtLeastCount as InvokedAtLeastCountMatcher;
use PHPUnit\Framework\MockObject\Rule\InvokedAtLeastOnce as InvokedAtLeastOnceMatcher;
use PHPUnit\Framework\MockObject\Rule\InvokedAtMostCount as InvokedAtMostCountMatcher;
use PHPUnit\Framework\MockObject\Rule\InvokedCount as InvokedCountMatcher;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\MockObject\Stub\Exception as ExceptionStub;
use PHPUnit\Framework\MockObject\TestStubBuilder;
use PHPUnit\Framework\PropertyBased\ExampleRejectedByAssumptionException;
use PHPUnit\Framework\PropertyBased\Falsification;
use PHPUnit\Framework\PropertyBased\InvalidStateMachineException;
use PHPUnit\Framework\PropertyBased\PropertyExample;
use PHPUnit\Framework\PropertyBased\ValueGenerator;
use PHPUnit\Framework\TestCase\CustomRegistrations;
use PHPUnit\Framework\TestCase\DataSet;
use PHPUnit\Framework\TestCase\DependencyResolver;
use PHPUnit\Framework\TestCase\DeprecationExpectation;
use PHPUnit\Framework\TestCase\EnvironmentVariables;
use PHPUnit\Framework\TestCase\ErrorLogCapture;
use PHPUnit\Framework\TestCase\ExceptionExpectation;
use PHPUnit\Framework\TestCase\GlobalStateCapture;
use PHPUnit\Framework\TestCase\HookMethodInvoker;
use PHPUnit\Framework\TestCase\MockObjectRegistry;
use PHPUnit\Framework\TestCase\OutputBuffer;
use PHPUnit\Framework\TestCase\OutputBufferStopResult;
use PHPUnit\Framework\TestCase\TestDoubleFactory;
use PHPUnit\Framework\TestRunner\NestedTestRunGuard;
use PHPUnit\Framework\TestRunner\TestRunner;
use PHPUnit\Framework\TestSize\TestSize;
use PHPUnit\Framework\TestStatus\TestStatus;
use PHPUnit\Metadata\Api\Groups;
use PHPUnit\Metadata\Api\HookMethods;
use PHPUnit\Metadata\Api\Requirements;
use PHPUnit\Metadata\Parser\Registry as MetadataRegistry;
use PHPUnit\Runner\RandomNumberGeneratorSeeder;
use PHPUnit\Runner\TimeLimit\TimeLimitExceededException;
use PHPUnit\TestRunner\TestResult\PassedTests;
use PHPUnit\TextUI\Configuration\Registry as ConfigurationRegistry;
use ReflectionMethod;
use SebastianBergmann\CodeCoverage\UnintentionallyCoveredCodeException;
use SebastianBergmann\Comparator\Comparator;
use SebastianBergmann\Exporter\ObjectExporter;
use SebastianBergmann\Invoker\TimeoutException;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @phpstan-import-type HookMethodsByType from HookMethods
 */
abstract class TestCase extends Assert implements Reorderable, SelfDescribing, Test
{
    /**
     * @var non-empty-string
     */
    private readonly string $methodName;
    private DataSet $dataSet;

    /**
     * @var list<string>
     */
    private array $groups = [];

    /**
     * @var list<ExecutionOrderDependency>
     */
    private array $providedTests = [];

    /**
     * @var list<ExecutionOrderDependency>
     */
    private array $dependencies = [];

    /**
     * @var array<string, mixed>
     */
    private array $dependencyInput                 = [];
    private ?bool $runTestInSeparateProcess        = null;
    private bool $preserveGlobalState              = false;
    private bool $inIsolation                      = false;
    private ?string $emptyDataProviderSkipMessage  = null;
    private ?Throwable $throwableFromDeferredIssue = null;
    private ?PropertyExample $propertyExample      = null;

    /**
     * @var positive-int
     */
    private int $repetition = 1;

    /**
     * @var positive-int
     */
    private int $totalRepetitions = 1;

    /**
     * @var positive-int
     */
    private int $attempt = 1;

    /**
     * @var positive-int
     */
    private int $maxAttempts = 1;
    private readonly ExceptionExpectation $exceptionExpectation;
    private readonly DeprecationExpectation $deprecationExpectation;
    private OutputBuffer $outputBuffer;
    private readonly ErrorLogCapture $errorLogCapture;
    private GlobalStateCapture $globalStateCapture;
    private readonly EnvironmentVariables $environmentVariables;
    private MockObjectRegistry $mockObjectRegistry;
    private readonly CustomRegistrations $customRegistrations;

    /**
     * @var array<class-string, true>
     */
    private array $failureTypes = [];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private array $registeredFixtures = [];

    /**
     * @var array<string, string>
     */
    private array $registeredFixturesThatCannotBeResolved = [];
    private TestStatus $status;

    /**
     * @var non-negative-int
     */
    private int $numberOfAssertionsPerformed                 = 0;
    private mixed $testResult                                = null;
    private bool $doesNotPerformAssertions                   = false;
    private bool $wasPrepared                                = false;
    private ?Event\Code\TestMethod $testValueObjectForEvents = null;
    private Event\Emitter $emitter;

    /**
     * @param non-empty-string $name
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function __construct(string $name)
    {
        $this->methodName             = $name;
        $this->dataSet                = DataSet::empty();
        $this->status                 = TestStatus::unknown();
        $this->exceptionExpectation   = new ExceptionExpectation;
        $this->outputBuffer           = new OutputBuffer;
        $this->errorLogCapture        = new ErrorLogCapture;
        $this->globalStateCapture     = new GlobalStateCapture;
        $this->mockObjectRegistry     = new MockObjectRegistry;
        $this->deprecationExpectation = new DeprecationExpectation;
        $this->environmentVariables   = new EnvironmentVariables;
        $this->customRegistrations    = new CustomRegistrations;
        $this->emitter                = Event\Facade::emitter();

        if (is_callable($this->sortId(), true)) {
            $this->providedTests = [new ExecutionOrderDependency($this->sortId())];
        }
    }

    /**
     * This method is called before the first test of this test class is run.
     *
     * @codeCoverageIgnore
     */
    public static function setUpBeforeClass(): void
    {
    }

    /**
     * This method is called after the last test of this test class is run.
     *
     * @codeCoverageIgnore
     */
    public static function tearDownAfterClass(): void
    {
    }

    /**
     * This method is called before each test.
     *
     * @codeCoverageIgnore
     */
    protected function setUp(): void
    {
    }

    /**
     * Performs assertions shared by all tests of a test case.
     *
     * This method is called between setUp() and test.
     *
     * @codeCoverageIgnore
     */
    protected function assertPreConditions(): void
    {
    }

    /**
     * Performs assertions shared by all tests of a test case.
     *
     * This method is called between test and tearDown().
     *
     * @codeCoverageIgnore
     */
    protected function assertPostConditions(): void
    {
    }

    /**
     * This method is called after each test.
     *
     * @codeCoverageIgnore
     */
    protected function tearDown(): void
    {
    }

    /**
     * Returns a string representation of the test case.
     *
     * @throws Exception
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function toString(): string
    {
        $buffer = sprintf(
            '%s::%s',
            static::class,
            $this->methodName,
        );

        return $buffer . $this->dataSetAsStringWithData();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function count(): int
    {
        return 1;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function status(): TestStatus
    {
        return $this->status;
    }

    /**
     * @throws \PHPUnit\Runner\Exception
     * @throws \PHPUnit\Util\Exception
     * @throws \SebastianBergmann\CodeCoverage\InvalidArgumentException
     * @throws \SebastianBergmann\Template\InvalidArgumentException
     * @throws Exception
     * @throws NestedTestRunException
     * @throws NoPreviousThrowableException
     * @throws ProcessIsolationException
     * @throws UnintentionallyCoveredCodeException
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function run(): void
    {
        NestedTestRunGuard::testStarts();

        try {
            $this->emitter->testPreparationStarted(
                $this->valueObjectForEvents(),
            );

            if (!$this->inIsolation &&
                !(new DependencyResolver)->resolve($this, $this->dependencies, $this->emitter)) {
                $this->emitter->testFinished(
                    $this->valueObjectForEvents(),
                    0,
                );

                return;
            }

            new TestRunner($this->emitter)->run($this);
        } finally {
            NestedTestRunGuard::testEnded();
        }
    }

    /**
     * @return list<string>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @param list<string> $groups
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setGroups(array $groups): void
    {
        $this->groups = $groups;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function nameWithDataSet(): string
    {
        return $this->methodName . $this->dataSetAsString();
    }

    /**
     * @return non-empty-string
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function name(): string
    {
        return $this->methodName;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function size(): TestSize
    {
        return (new Groups)->size(
            static::class,
            $this->methodName,
        );
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     *
     * @phpstan-assert-if-true non-empty-string $this->output()
     */
    final public function hasUnexpectedOutput(): bool
    {
        return $this->outputBuffer->hasUnexpectedOutput();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function output(): string
    {
        return $this->outputBuffer->output();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function doesNotPerformAssertions(): bool
    {
        return $this->doesNotPerformAssertions;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function expectsOutput(): bool
    {
        return $this->outputBuffer->expectsOutput();
    }

    /**
     * @throws Throwable
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function runLifecycle(): void
    {
        $this->prepareEnvironment();

        $hookMethods             = new HookMethods($this->emitter)->hookMethods(static::class);
        $currentWorkingDirectory = getcwd();
        $hasMetRequirements      = false;
        $testSucceeded           = false;
        $e                       = null;

        try {
            $this->throwThrowableFromDeferredIssue();
            $this->checkRequirements();

            $hasMetRequirements = true;

            $this->prepareTest($hookMethods);

            $this->testResult = $this->runTest();

            $this->verifyTest($hookMethods);

            $this->status  = TestStatus::success();
            $testSucceeded = true;
        } catch (Throwable $t) {
            $e = $this->handleThrowableFromTest($t);
        }

        $outputBufferingStopped = false;

        if ($e === null && $this->outputBuffer->hasExpectation()) {
            $outputBufferingStopped = true;

            if ($this->stopOutputBuffering()->closedCleanly) {
                $e = $this->performOutputAssertions();
            }
        }

        $throwableFromMockObjectDestructor = $this->discardMockObjects();

        if ($throwableFromMockObjectDestructor !== null) {
            $e = $throwableFromMockObjectDestructor;
        }

        if ($hasMetRequirements) {
            $e = $this->tearDownTest($hookMethods, $e, $testSucceeded);
        }

        // $e is null when the test failed with a throwable of a registered failure type
        if ($testSucceeded && $e === null) {
            $this->registerAsPassed();
        }

        if (!$outputBufferingStopped) {
            $this->stopOutputBuffering();
        }

        $this->restoreEnvironment($currentWorkingDirectory);

        // an example of a property that is rejected by assume() is discarded,
        // it is not a test that was not successful
        if ($e !== null && !$e instanceof ExampleRejectedByAssumptionException) {
            if ($this->falsifiesPropertyWithoutBeingReported()) {
                throw $e;
            }

            $this->onNotSuccessfulTest($e);
        }
    }

    /**
     * @param list<ExecutionOrderDependency> $dependencies
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setDependencies(array $dependencies): void
    {
        $this->dependencies = $dependencies;
    }

    /**
     * @param array<string, mixed> $dependencyInput
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setDependencyInput(array $dependencyInput): void
    {
        $this->dependencyInput          = $dependencyInput;
        $this->testValueObjectForEvents = null;
    }

    /**
     * @return array<string, mixed>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function dependencyInput(): array
    {
        return $this->dependencyInput;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function hasDependencyInput(): bool
    {
        return $this->dependencyInput !== [];
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setBackupGlobals(bool $backupGlobals): void
    {
        $this->globalStateCapture->setBackupGlobals($backupGlobals);
    }

    /**
     * @param list<string> $backupGlobalsExcludeList
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setBackupGlobalsExcludeList(array $backupGlobalsExcludeList): void
    {
        $this->globalStateCapture->setBackupGlobalsExcludeList($backupGlobalsExcludeList);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setBackupStaticProperties(bool $backupStaticProperties): void
    {
        $this->globalStateCapture->setBackupStaticProperties($backupStaticProperties);
    }

    /**
     * @param array<class-string, list<non-empty-string>> $backupStaticPropertiesExcludeList
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setBackupStaticPropertiesExcludeList(array $backupStaticPropertiesExcludeList): void
    {
        $this->globalStateCapture->setBackupStaticPropertiesExcludeList($backupStaticPropertiesExcludeList);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function runsTestInSeparateProcess(): bool
    {
        return $this->runTestInSeparateProcess === true;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setRunTestInSeparateProcess(bool $runTestInSeparateProcess): void
    {
        if ($this->runTestInSeparateProcess === null) {
            $this->runTestInSeparateProcess = $runTestInSeparateProcess;
        }
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function preservesGlobalState(): bool
    {
        return $this->preserveGlobalState;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setPreserveGlobalState(bool $preserveGlobalState): void
    {
        $this->preserveGlobalState = $preserveGlobalState;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function isInIsolation(): bool
    {
        return $this->inIsolation;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     *
     * @codeCoverageIgnore
     */
    final public function setInIsolation(bool $inIsolation): void
    {
        $this->inIsolation = $inIsolation;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setEmptyDataProviderSkipMessage(string $message): void
    {
        $this->emptyDataProviderSkipMessage = $message;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function emptyDataProviderSkipMessage(): ?string
    {
        return $this->emptyDataProviderSkipMessage;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setThrowableFromDeferredIssue(Throwable $throwable): void
    {
        $this->throwableFromDeferredIssue = $throwable;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function result(): mixed
    {
        return $this->testResult;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setResult(mixed $result): void
    {
        $this->testResult = $result;
    }

    /**
     * @param non-empty-string $type
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function registerMockObject(string $type, MockObject $mockObject): void
    {
        $this->mockObjectRegistry->register($type, $mockObject);
    }

    /**
     * @param non-negative-int $count
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function addToAssertionCount(int $count): void
    {
        assert($count >= 0);

        $this->numberOfAssertionsPerformed += $count;
    }

    /**
     * @return non-negative-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function numberOfAssertionsPerformed(): int
    {
        return $this->numberOfAssertionsPerformed;
    }

    /**
     * The files and directories the test registered with registerFixture().
     *
     * @return list<non-empty-string>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function registeredFixtures(): array
    {
        return array_values($this->registeredFixtures);
    }

    /**
     * The paths the test registered with registerFixture() that name neither
     * a file nor a directory.
     *
     * @return list<string>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function registeredFixturesThatCannotBeResolved(): array
    {
        return array_values($this->registeredFixturesThatCannotBeResolved);
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function usesDataProvider(): bool
    {
        return !$this->dataSet->isEmpty();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function dataName(): int|string
    {
        return $this->dataSet->name();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function dataSetAsString(): string
    {
        return $this->dataSet->asString();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function dataSetAsStringWithData(): string
    {
        return $this->dataSet->asStringWithData();
    }

    /**
     * @return array<mixed>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function providedData(): array
    {
        return $this->dataSet->data();
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function sortId(): string
    {
        $id = $this->methodName;

        if (!str_contains($id, '::')) {
            $id = static::class . '::' . $id;
        }

        if ($this->usesDataProvider()) {
            $id .= $this->dataSetAsString();
        }

        return $id;
    }

    /**
     * @return list<ExecutionOrderDependency>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function provides(): array
    {
        return $this->providedTests;
    }

    /**
     * @return list<ExecutionOrderDependency>
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function requires(): array
    {
        return $this->dependencies;
    }

    /**
     * @param array<mixed> $data
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setData(int|string $dataName, array $data): void
    {
        $this->dataSet                  = new DataSet($dataName, $data);
        $this->testValueObjectForEvents = null;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function valueObjectForEvents(): Event\Code\TestMethod
    {
        if ($this->testValueObjectForEvents !== null) {
            return $this->testValueObjectForEvents;
        }

        $this->testValueObjectForEvents = Event\Code\TestMethodBuilder::fromTestCase($this);

        return $this->testValueObjectForEvents;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function wasPrepared(): bool
    {
        return $this->wasPrepared;
    }

    /**
     * @return positive-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function repetition(): int
    {
        return $this->repetition;
    }

    /**
     * @return positive-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function totalRepetitions(): int
    {
        return $this->totalRepetitions;
    }

    /**
     * @param positive-int $repetition
     * @param positive-int $totalRepetitions
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setRepetition(int $repetition, int $totalRepetitions): void
    {
        $this->repetition               = $repetition;
        $this->totalRepetitions         = $totalRepetitions;
        $this->testValueObjectForEvents = null;
    }

    /**
     * @return positive-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function attempt(): int
    {
        return $this->attempt;
    }

    /**
     * @return positive-int
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }

    /**
     * @param positive-int $attempt
     * @param positive-int $maxAttempts
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setAttempt(int $attempt, int $maxAttempts): void
    {
        $this->attempt                  = $attempt;
        $this->maxAttempts              = $maxAttempts;
        $this->testValueObjectForEvents = null;
    }

    /**
     * Makes this test an example of a property: the test method is called
     * with the arguments of the example instead of the data of a data provider
     * and the return values of dependencies. The identity of the test does not
     * change, and an example is neither registered as passed nor run in a
     * separate process.
     *
     * onNotSuccessfulTest() is not called for an example that falsifies the
     * property, unless the failure or error of the example is the one that is
     * reported for the property, which it is for the final replay of the
     * minimal counterexample and for an explicit example.
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setPropertyExample(PropertyExample $example): void
    {
        $this->propertyExample = $example;
    }

    /**
     * The example of a property that this test is, null when it is not one.
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function propertyExample(): ?PropertyExample
    {
        return $this->propertyExample;
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    final public function setStatus(TestStatus $status): void
    {
        $this->status = $status;
    }

    /**
     * Returns a matcher that matches when the method is never executed.
     */
    final protected function never(): InvokedCountMatcher
    {
        return new InvokedCountMatcher(0);
    }

    /**
     * Returns a matcher that matches when the method is executed
     * at least N times.
     *
     * @param positive-int $requiredInvocations
     *
     * @throws NonPositiveRequiredInvocationsException
     */
    final protected function atLeast(int $requiredInvocations): InvokedAtLeastCountMatcher
    {
        return new InvokedAtLeastCountMatcher(
            $requiredInvocations,
        );
    }

    /**
     * Returns a matcher that matches when the method is executed at least once.
     */
    final protected function atLeastOnce(): InvokedAtLeastOnceMatcher
    {
        return new InvokedAtLeastOnceMatcher;
    }

    /**
     * Returns a matcher that matches when the method is executed exactly once.
     */
    final protected function once(): InvokedCountMatcher
    {
        return new InvokedCountMatcher(1);
    }

    /**
     * Returns a matcher that matches when the method is executed
     * exactly $count times.
     */
    final protected function exactly(int $count): InvokedCountMatcher
    {
        return new InvokedCountMatcher($count);
    }

    /**
     * Returns a matcher that matches when the method is executed
     * at most N times.
     */
    final protected function atMost(int $allowedInvocations): InvokedAtMostCountMatcher
    {
        return new InvokedAtMostCountMatcher($allowedInvocations);
    }

    final protected function throwException(Throwable $exception): ExceptionStub
    {
        return new ExceptionStub($exception);
    }

    final protected function getActualOutputForAssertion(): string
    {
        return $this->outputBuffer->getActualOutputForAssertion();
    }

    final protected function expectOutputRegex(string $expectedRegex): void
    {
        $this->outputBuffer->expectRegularExpression($expectedRegex);
    }

    final protected function expectOutputString(string $expectedString): void
    {
        $this->warnAboutConflictingOutputStringExpectation($expectedString);

        $this->outputBuffer->expectString($expectedString);
    }

    /**
     * Suspends the buffering of the test's output so that it can be resumed
     * in another output buffering context, for instance inside a coroutine
     * started by an implementation of invokeTestMethod().
     *
     * Output that was captured before buffering was suspended is retained.
     * Output buffering that is not resumed causes the test to be considered risky.
     */
    final protected function suspendOutputBuffering(): void
    {
        $this->outputBuffer->suspend();
    }

    /**
     * Resumes the buffering of the test's output that was suspended
     * using suspendOutputBuffering().
     */
    final protected function resumeOutputBuffering(): void
    {
        $this->outputBuffer->resume();
    }

    final protected function expectErrorLog(): void
    {
        $this->errorLogCapture->expect();
    }

    /**
     * Discards the current example of a property when $condition is false. A
     * discarded example neither passes nor fails, and it does not count towards
     * the number of examples that are checked.
     *
     * @throws ExampleRejectedByAssumptionException
     * @throws Exception                            when it is not called in a property
     */
    final protected function assume(bool $condition): void
    {
        $this->propertyExampleFor('assume')->assume($condition);
    }

    /**
     * Draws a value from a generator in the body of a property, for instance
     * a value that depends on the arguments of the property or on values that
     * were drawn before. The values that are drawn are replayed and shrunk
     * together with the arguments of the property, and the values that the
     * minimal counterexample draws are reported, described by their labels.
     *
     * The current example is discarded, as by assume(), when no value can be
     * generated, because no value satisfies a filter, for instance.
     *
     * @template T
     *
     * @param ValueGenerator<T> $generator
     * @param ?non-empty-string $label     describes the value in the report of the minimal counterexample
     *
     * @throws ExampleRejectedByAssumptionException
     * @throws Exception                            when it is not called in a property, it is called for an explicit example, or the label is empty
     *
     * @return T
     */
    final protected function draw(ValueGenerator $generator, ?string $label = null): mixed
    {
        return $this->propertyExampleFor('draw')->draw($generator, $label);
    }

    /**
     * Runs a state machine in the body of a property: an object whose methods
     * with #[StateMachineRule] are the steps that can be taken, whose methods
     * with #[InitializeStateMachine] are called before the first step, and
     * whose methods with #[StateMachineInvariant] are called after each step,
     * or only after the last one with #[StateMachineInvariant(true)].
     * The steps are drawn like the values that are drawn with draw(), so they
     * are replayed and shrunk together with the arguments of the property, and
     * the steps that the minimal counterexample takes are reported as PHP code
     * that calls the methods of the state machine, which is referred to as
     * $machine, or as $stateMachine when a parameter of the property is named
     * machine.
     *
     * The number of steps that each example takes, and the number of steps
     * that it takes with each rule, are observed as by observe(). The current
     * example is discarded, as by assume(), when no arguments can be
     * generated for a step.
     *
     * @param positive-int $maximumNumberOfSteps
     *
     * @throws ExampleRejectedByAssumptionException
     * @throws Exception                            when it is not called in a property, it is called for an explicit example, it is called more than once in the same example, or the maximum number of steps is not positive
     * @throws InvalidStateMachineException         when the attributes of the state machine are not valid or a precondition does not return a bool
     */
    final protected function runStateMachine(object $machine, int $maximumNumberOfSteps = 50): void
    {
        $this->propertyExampleFor('runStateMachine')->runStateMachine($machine, $maximumNumberOfSteps);
    }

    /**
     * Classifies the current example of a property with the given label, so
     * that the statistics of the property state how many of its examples were
     * classified with it, and #[RequireClassification] can require a minimum
     * percentage of them. An example can be classified with several labels.
     *
     * @param non-empty-string $label
     *
     * @throws Exception when it is not called in a property or the label is empty
     */
    final protected function classify(string $label): void
    {
        $this->propertyExampleFor('classify')->classify($label);
    }

    /**
     * Observes a numeric value of the current example of a property, for
     * instance the size of a generated list, so that the statistics of the
     * property state how many values were observed with the label, and
     * their minimum, median, mean, 90th percentile, and maximum. An example
     * can observe more than one value with the same label.
     *
     * @param non-empty-string $label
     *
     * @throws Exception when it is not called in a property, the label is empty, or the value is not finite
     */
    final protected function observe(string $label, float|int $value): void
    {
        $this->propertyExampleFor('observe')->observe($label, $value);
    }

    /**
     * Targets a score for the current example of a property: once half of
     * the examples of the property have been checked, the other half are
     * spent on searching for examples with higher scores, by changing the
     * choices of the example with the highest score so far. A property that
     * fails only for rare examples is falsified more often when a score
     * measures how close an example comes to them. The highest score of each
     * label is stated in the statistics of the property.
     *
     * @param non-empty-string $label
     *
     * @throws Exception when it is not called in a property, the label is empty, the score is not finite, or a score was already targeted with the label
     */
    final protected function target(string $label, float|int $score): void
    {
        $this->propertyExampleFor('target')->target($label, $score);
    }

    /**
     * @param class-string<Throwable> $exception
     */
    final protected function expectException(string $exception): void
    {
        $this->exceptionExpectation->expectClass($exception);
    }

    final protected function expectExceptionCode(int|string $code): void
    {
        $this->exceptionExpectation->expectCode($code);
    }

    /**
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/6560
     */
    final protected function expectExceptionMessage(string $message): void
    {
        Event\Facade::emitter()->testTriggeredPhpunitDeprecation(
            $this->valueObjectForEvents(),
            'expectExceptionMessage() is deprecated and will be removed in PHPUnit 15. ' .
            'Use expectExceptionMessageIsOrContains() instead.',
        );

        $this->expectExceptionMessageIsOrContains($message);
    }

    final protected function expectExceptionMessageIs(string $message): void
    {
        $this->exceptionExpectation->expectMessageIs($message);
    }

    final protected function expectExceptionMessageIsOrContains(string $message): void
    {
        $this->exceptionExpectation->expectMessageIsOrContains($message);
    }

    final protected function expectExceptionMessageMatches(string $regularExpression): void
    {
        $this->exceptionExpectation->expectMessageMatches($regularExpression);
    }

    /**
     * Sets up an expectation for an exception to be raised by the code under test.
     * Information for expected exception class, expected exception message, and
     * expected exception code are retrieved from a given Exception object.
     */
    final protected function expectExceptionObject(Throwable $exception): void
    {
        $this->expectException($exception::class);
        $this->expectExceptionMessageIsOrContains($exception->getMessage());
        $this->expectExceptionCode($exception->getCode());
    }

    /**
     * @deprecated https://github.com/sebastianbergmann/phpunit/issues/7217
     */
    final protected function expectNotToPerformAssertions(): void
    {
        Event\Facade::emitter()->testTriggeredPhpunitDeprecation(
            $this->valueObjectForEvents(),
            'expectNotToPerformAssertions() is deprecated and will be removed in PHPUnit 15. ' .
            'Use the #[DoesNotPerformAssertions] attribute instead.',
        );

        if ($this->doesNotPerformAssertions) {
            Event\Facade::emitter()->testTriggeredPhpunitNotice(
                $this->valueObjectForEvents(),
                'expectNotToPerformAssertions() is redundant because the test is already expected not to perform assertions',
            );
        }

        $this->doesNotPerformAssertions = true;
    }

    /**
     * @param non-empty-string $expectedUserDeprecationMessage
     */
    final protected function expectUserDeprecationMessage(string $expectedUserDeprecationMessage): void
    {
        $this->deprecationExpectation->expectMessage($expectedUserDeprecationMessage);
    }

    /**
     * @param non-empty-string $expectedUserDeprecationMessageRegularExpression
     */
    final protected function expectUserDeprecationMessageMatches(string $expectedUserDeprecationMessageRegularExpression): void
    {
        $this->deprecationExpectation->expectMessageMatches($expectedUserDeprecationMessageRegularExpression);
    }

    /**
     * Returns a builder object to create mock objects using a fluent interface.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $className
     *
     * @return MockBuilder<RealInstanceType>
     */
    final protected function getMockBuilder(string $className): MockBuilder
    {
        return new MockBuilder($this, $className);
    }

    final protected function registerComparator(Comparator $comparator): void
    {
        $this->customRegistrations->registerComparator($comparator);

        Event\Facade::emitter()->testRegisteredComparator($comparator::class);
    }

    final protected function registerObjectExporter(ObjectExporter $objectExporter): void
    {
        $this->customRegistrations->registerObjectExporter($objectExporter);
    }

    /**
     * @param class-string $classOrInterface
     */
    final protected function registerFailureType(string $classOrInterface): void
    {
        $this->failureTypes[$classOrInterface] = true;
    }

    /**
     * Registers files or directories the test depends on that executing the
     * test does not show: the code a web server loaded while it handled the
     * requests the test sent, for instance. When test impact data is recorded,
     * they are recorded for the test together with the source files it
     * executed and the paths it declares with the #[UsesFixture] attribute.
     *
     * A relative path is resolved against the current working directory.
     */
    final protected function registerFixture(string ...$paths): void
    {
        foreach ($paths as $path) {
            $resolved = false;

            /*
             * An empty path does not name a file, although realpath()
             * resolves it to the current working directory.
             */
            if ($path !== '') {
                $resolved = realpath($path);
            }

            if ($resolved === false) {
                $this->registeredFixturesThatCannotBeResolved[$path] = $path;

                continue;
            }

            $this->registeredFixtures[$resolved] = $resolved;
        }
    }

    /**
     * Creates a mock object for the specified interface or class.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $type
     *
     * @throws InvalidArgumentException
     * @throws MockObjectException
     * @throws NoPreviousThrowableException
     *
     * @return MockObject&RealInstanceType
     */
    final protected function createMock(string $type): MockObject
    {
        return self::testDoubleFactory()->createMock($this, $type);
    }

    /**
     * @param list<class-string> $interfaces
     *
     * @throws MockObjectException
     */
    final protected function createMockForIntersectionOfInterfaces(array $interfaces): MockObject
    {
        return self::testDoubleFactory()->createMockForIntersectionOfInterfaces($this, $interfaces);
    }

    /**
     * Creates a journal that the invocations of methods of mock objects can be
     * recorded in, in the order in which they happen.
     */
    final protected function createInvocationJournal(): InvocationJournal
    {
        return new InvocationJournalImplementation;
    }

    /**
     * Creates (and configures) a mock object for the specified interface or class.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $type
     * @param array<non-empty-string, mixed> $configuration
     *
     * @throws InvalidArgumentException
     * @throws MockObjectException
     * @throws NoPreviousThrowableException
     *
     * @return MockObject&RealInstanceType
     */
    final protected function createConfiguredMock(string $type, array $configuration): MockObject
    {
        return self::testDoubleFactory()->createConfiguredMock($this, $type, $configuration);
    }

    /**
     * Creates a partial mock object for the specified interface or class.
     *
     * @param class-string<RealInstanceType> $type
     * @param list<non-empty-string>         $methods
     *
     * @template RealInstanceType of object
     *
     * @throws InvalidArgumentException
     * @throws MockObjectException
     *
     * @return MockObject&RealInstanceType
     */
    final protected function createPartialMock(string $type, array $methods): MockObject
    {
        return self::testDoubleFactory()->createPartialMock($this, $type, $methods);
    }

    /**
     * @param non-empty-string $additionalInformation
     */
    final protected function provideAdditionalInformation(string $additionalInformation): void
    {
        Event\Facade::emitter()->testProvidedAdditionalInformation(
            $this->valueObjectForEvents(),
            $additionalInformation,
        );
    }

    protected function transformException(Throwable $t): Throwable
    {
        return $t;
    }

    /**
     * This method is called when a test method did not execute successfully.
     *
     * @throws Throwable
     */
    protected function onNotSuccessfulTest(Throwable $t): never
    {
        throw $t;
    }

    /**
     * @param array<mixed> $testArguments
     */
    protected function invokeTestMethod(string $methodName, array $testArguments): mixed
    {
        /** @phpstan-ignore method.dynamicName */
        return $this->{$methodName}(...$testArguments);
    }

    private function prepareEnvironment(): void
    {
        error_clear_last();
        clearstatcache();

        $this->globalStateCapture->snapshotGlobals($this, $this->emitter, $this->inIsolation, $this->runTestInSeparateProcess);
        $this->globalStateCapture->snapshotErrorHandlers($this, $this->emitter);
        $this->environmentVariables->set(static::class, $this->methodName);
        $this->outputBuffer->start();

        $this->numberOfAssertionsPerformed = 0;
    }

    private function restoreEnvironment(false|string $currentWorkingDirectory): void
    {
        clearstatcache();

        if ($currentWorkingDirectory !== false && $currentWorkingDirectory !== getcwd()) {
            chdir($currentWorkingDirectory);
        }

        $this->environmentVariables->restore();
        $this->globalStateCapture->restoreErrorHandlers($this, $this->emitter, $this->inIsolation);
        $this->globalStateCapture->restoreGlobals($this, $this->emitter);
        $this->customRegistrations->unregisterAll();
        libxml_clear_errors();

        $this->testValueObjectForEvents = null;
    }

    /**
     * A previously registered error handler may have turned an issue that
     * was triggered before this test was run, in a data provider for
     * example, into an exception: the exception is control flow of this
     * test and must be handled as if it was thrown while this test was
     * prepared.
     *
     * @see https://github.com/sebastianbergmann/phpunit/issues/6831
     *
     * @throws Throwable
     */
    private function throwThrowableFromDeferredIssue(): void
    {
        if ($this->throwableFromDeferredIssue === null) {
            return;
        }

        $throwableFromDeferredIssue = $this->throwableFromDeferredIssue;

        $this->throwableFromDeferredIssue = null;

        throw $throwableFromDeferredIssue;
    }

    /**
     * @param HookMethodsByType $hookMethods
     *
     * @throws Throwable
     */
    private function prepareTest(array $hookMethods): void
    {
        if ($this->emptyDataProviderSkipMessage !== null) {
            $this->markTestSkipped($this->emptyDataProviderSkipMessage);
        }

        $randomNumberGeneratorSeeder = new RandomNumberGeneratorSeeder(ConfigurationRegistry::get());

        if ($this->inIsolation) {
            // @codeCoverageIgnoreStart
            $randomNumberGeneratorSeeder->seedFor(static::class);

            try {
                HookMethodInvoker::invokeBeforeClass($this, $hookMethods);
            } catch (IncompleteTest $e) {
                // a before-first-test method that marks the test as incomplete
                // skips the test class when it is called in the process of the
                // test runner, so it must skip the test in a child process, too
                $this->markTestSkipped($e->getMessage());
            }
            // @codeCoverageIgnoreEnd
        }

        if (method_exists(static::class, $this->methodName) &&
            MetadataRegistry::parser()->forClassAndMethod(static::class, $this->methodName)->isDoesNotPerformAssertions()->isNotEmpty()) {
            $this->doesNotPerformAssertions = true;
        }

        $randomNumberGeneratorSeeder->seedFor($this->valueObjectForEvents()->id());

        HookMethodInvoker::invokeBeforeTest($this, $hookMethods, $this->emitter);
        HookMethodInvoker::invokePreCondition($this, $hookMethods, $this->emitter);

        $this->emitter->testPrepared(
            $this->valueObjectForEvents(),
        );

        $this->wasPrepared = true;
    }

    /**
     * @param HookMethodsByType $hookMethods
     *
     * @throws Throwable
     */
    private function verifyTest(array $hookMethods): void
    {
        $this->deprecationExpectation->verify($this);
        $this->mockObjectRegistry->verify($this, $this->emitter);

        HookMethodInvoker::invokePostCondition($this, $hookMethods, $this->emitter);
    }

    /**
     * Sets the status of the test and emits the events for a throwable that
     * escaped from preparing, running, or verifying the test.
     *
     * Returns the throwable that is to be passed to onNotSuccessfulTest() or
     * null when the throwable is of a registered failure type.
     */
    private function handleThrowableFromTest(Throwable $t): ?Throwable
    {
        if ($t instanceof ExampleRejectedByAssumptionException) {
            $this->setRejectedByAssumption(true);

            return $t;
        }

        if ($t instanceof IncompleteTest) {
            $this->status = TestStatus::incomplete($t->getMessage());

            $this->emitter->testMarkedAsIncomplete(
                $this->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
            );

            return $t;
        }

        if ($t instanceof SkippedTest) {
            $this->status = TestStatus::skipped($t->getMessage());

            /** @var non-empty-string $skipMessage */
            $skipMessage = $t->getMessage();

            $this->emitter->testSkipped(
                $this->valueObjectForEvents(),
                $skipMessage,
            );

            return $t;
        }

        if ($t instanceof AssertionError || $t instanceof AssertionFailedError) {
            $this->mockObjectRegistry->handleExceptionFromInvokedCountRule($this, $t);

            if (!$this->wasPrepared) {
                $this->emitter->testPreparationFailed(
                    $this->valueObjectForEvents(),
                    Event\Code\ThrowableBuilder::from($t),
                );
            }

            $this->status = TestStatus::failure($t->getMessage());
            $this->rememberThrowableThatEndedTheTest($t);

            $this->emitter->testFailed(
                $this->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
                Event\Code\ComparisonFailureBuilder::from($t),
            );

            return $t;
        }

        if ($t instanceof TimeoutException) {
            $this->rememberThrowableThatEndedTheTest($t);

            return $t;
        }

        if ($this->isRegisteredFailure($t)) {
            $this->status = TestStatus::failure($t->getMessage());
            $this->rememberThrowableThatEndedTheTest($t);

            $this->emitter->testFailed(
                $this->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
                null,
            );

            return null;
        }

        $e = $this->transformException($t);

        $this->status = TestStatus::error($e->getMessage());
        $this->rememberThrowableThatEndedTheTest($t);

        if (!$this->wasPrepared) {
            if ($e instanceof AssertionFailedError) {
                $this->emitter->testPreparationFailed(
                    $this->valueObjectForEvents(),
                    Event\Code\ThrowableBuilder::from($e),
                );
            } else {
                $this->emitter->testPreparationErrored(
                    $this->valueObjectForEvents(),
                    Event\Code\ThrowableBuilder::from($e),
                );
            }
        }

        $this->emitter->testErrored(
            $this->valueObjectForEvents(),
            Event\Code\ThrowableBuilder::from($e),
        );

        return $e;
    }

    private function stopOutputBuffering(): OutputBufferStopResult
    {
        $stopResult = $this->outputBuffer->stop();

        if ($stopResult->riskyMessage !== null) {
            $this->emitter->testConsideredRisky(
                $this->valueObjectForEvents(),
                $stopResult->riskyMessage,
            );
        }

        return $stopResult;
    }

    private function performOutputAssertions(): ?Throwable
    {
        try {
            $this->outputBuffer->performAssertions();
        } catch (ExpectationFailedException $e) {
            $this->status = TestStatus::failure($e->getMessage());
            $this->rememberThrowableThatEndedTheTest($e);

            $this->emitter->testFailed(
                $this->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($e),
                Event\Code\ComparisonFailureBuilder::from($e),
            );

            return $e;
        }

        return null;
    }

    /**
     * Returns the throwable raised by the destructor of a mock object, if any.
     */
    private function discardMockObjects(): ?Throwable
    {
        try {
            $this->mockObjectRegistry->clear();
        } catch (Throwable $t) {
            $this->status = TestStatus::error($t->getMessage());
            $this->rememberThrowableThatEndedTheTest($t);
            $this->setRejectedByAssumption(false);

            $this->emitter->testErrored(
                $this->valueObjectForEvents(),
                Event\Code\ThrowableBuilder::from($t),
            );

            return $t;
        }

        return null;
    }

    /**
     * Tears down the fixture. An exception raised in tearDown() is passed on
     * when no exception was raised before.
     *
     * @param HookMethodsByType $hookMethods
     */
    private function tearDownTest(array $hookMethods, ?Throwable $e, bool $testSucceeded): ?Throwable
    {
        // $e is null when the test failed with a throwable of a registered failure type
        $testPassed = $testSucceeded && $e === null;

        try {
            HookMethodInvoker::invokeAfterTest($this, $hookMethods, $this->emitter);

            if ($this->inIsolation) {
                // @codeCoverageIgnoreStart
                HookMethodInvoker::invokeAfterClass($this, $hookMethods);
                // @codeCoverageIgnoreEnd
            }
        } catch (AssertionError|AssertionFailedError $t) {
            if ($testPassed || $e instanceof SkippedWithMessageException || $e instanceof ExampleRejectedByAssumptionException) {
                $this->status = TestStatus::failure($t->getMessage());
                $this->rememberThrowableThatEndedTheTest($t);
                $this->setRejectedByAssumption(false);

                $this->emitter->testFailed(
                    $this->valueObjectForEvents(),
                    Event\Code\ThrowableBuilder::from($t),
                    Event\Code\ComparisonFailureBuilder::from($t),
                );

                return $t;
            }
        } catch (Throwable $t) {
            // an example of a property is discarded when assume() is called
            // with false in tearDown() or in an #[After] method, unless the
            // example did not pass
            if ($t instanceof ExampleRejectedByAssumptionException) {
                if ($testPassed || $e instanceof ExampleRejectedByAssumptionException) {
                    $this->status = TestStatus::unknown();

                    $this->setRejectedByAssumption(true);

                    return $t;
                }

                return $e;
            }

            if ($testPassed || $e instanceof SkippedWithMessageException || $e instanceof ExampleRejectedByAssumptionException) {
                $this->status = TestStatus::error($t->getMessage());
                $this->rememberThrowableThatEndedTheTest($t);
                $this->setRejectedByAssumption(false);

                $this->emitter->testErrored(
                    $this->valueObjectForEvents(),
                    Event\Code\ThrowableBuilder::from($t),
                );

                return $t;
            }
        }

        return $e;
    }

    /**
     * Whether this is an example of a property that falsifies the property
     * and whose failure or error is not reported, because the minimal
     * counterexample is replayed for that: an example that is aborted
     * because the deadline of the test run has passed does not falsify the
     * property.
     */
    private function falsifiesPropertyWithoutBeingReported(): bool
    {
        return $this->propertyExample !== null &&
               !$this->propertyExample->failureIsReported() &&
               !$this->propertyExample->throwableThatEndedIt() instanceof TimeLimitExceededException &&
               Falsification::exampleFalsifies($this);
    }

    /**
     * @param non-empty-string $method
     *
     * @throws Exception when the test is not an example of a property
     */
    private function propertyExampleFor(string $method): PropertyExample
    {
        if ($this->propertyExample === null) {
            throw new Exception(
                sprintf(
                    '%s() can only be used in a property',
                    $method,
                ),
            );
        }

        return $this->propertyExample;
    }

    /**
     * Only an example of a property can be rejected.
     */
    private function setRejectedByAssumption(bool $rejected): void
    {
        if ($this->propertyExample !== null) {
            $this->propertyExample->setRejected($rejected);
        }
    }

    /**
     * The throwable that ended the test is only kept for an example of a
     * property, which is decided on it: the arguments in its stack trace can
     * refer to the test, so that keeping it would keep a test that did not
     * pass, together with its fixture, alive until garbage is collected.
     */
    private function rememberThrowableThatEndedTheTest(Throwable $throwable): void
    {
        if ($this->propertyExample !== null) {
            $this->propertyExample->rememberThrowableThatEndedIt($throwable);
        }
    }

    private function registerAsPassed(): void
    {
        $this->emitter->testPassed(
            $this->valueObjectForEvents(),
        );

        // a repeated test method is registered as passed once all of its
        // repetitions have finished without failure or error, and a property
        // once all of its examples have
        if (!$this->usesDataProvider() && $this->totalRepetitions === 1 && $this->propertyExample === null) {
            PassedTests::instance()->testMethodPassed(
                $this->valueObjectForEvents(),
                $this->testResult,
            );
        }
    }

    /**
     * @throws AssertionFailedError
     * @throws Exception
     * @throws ExpectationFailedException
     * @throws Throwable
     */
    private function runTest(): mixed
    {
        if ($this->propertyExample !== null) {
            $testArguments = $this->propertyExample->arguments();
        } else {
            $testArguments = array_merge($this->dataSet->data(), array_values($this->dependencyInput));
        }

        try {
            $testResult = $this->invokeTestMethod($this->methodName, $testArguments);

            $this->errorLogCapture->verify();
        } catch (Throwable $exception) {
            // an example of a property that is rejected by assume() is
            // discarded, even when PHPUnit's own exceptions are expected
            if ($exception instanceof ExampleRejectedByAssumptionException ||
                !$this->exceptionExpectation->shouldBeVerifiedFor($exception)) {
                throw $exception;
            }

            $this->exceptionExpectation->verify($exception);

            return null;
        } finally {
            $this->errorLogCapture->stop();
        }

        $this->emitEventForCustomTestMethodInvocation();
        $this->exceptionExpectation->assertWasRaised($this);

        return $testResult;
    }

    /**
     * @throws SkippedTest
     */
    private function checkRequirements(): void
    {
        $missingRequirements = new Requirements($this->emitter)->requirementsNotSatisfiedFor(
            static::class,
            $this->methodName,
        );

        if ($missingRequirements !== []) {
            $this->markTestSkipped(implode("\n", $missingRequirements));
        }
    }

    private function isRegisteredFailure(Throwable $t): bool
    {
        return array_any(
            array_keys($this->failureTypes),
            static fn (string $failureType): bool => $t instanceof $failureType,
        );
    }

    private function emitEventForCustomTestMethodInvocation(): void
    {
        $reflector = new ReflectionMethod($this, 'invokeTestMethod');

        if (self::class === $reflector->getDeclaringClass()->getName()) {
            return;
        }

        Event\Facade::emitter()->testUsedCustomMethodInvocation(
            $this->valueObjectForEvents(),
            new Event\Code\ClassMethod(
                $reflector->getDeclaringClass()->getName(),
                'invokeTestMethod',
            ),
        );
    }

    private function warnAboutConflictingOutputStringExpectation(string $expectedString): void
    {
        if ($this->outputBuffer->conflictsWithExpectedString($expectedString)) {
            Event\Facade::emitter()->testTriggeredPhpunitWarning(
                $this->valueObjectForEvents(),
                'Output cannot be expected to be identical to more than one string; expectOutputString() was already called with a different argument',
            );
        }
    }

    /**
     * Returns a builder object to create test stubs using a fluent interface.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $className
     *
     * @return TestStubBuilder<RealInstanceType>
     */
    final protected static function getStubBuilder(string $className): TestStubBuilder
    {
        return new TestStubBuilder($className);
    }

    /**
     * Creates a test stub for the specified interface or class.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $type
     *
     * @throws InvalidArgumentException
     * @throws MockObjectException
     * @throws NoPreviousThrowableException
     *
     * @return RealInstanceType&Stub
     */
    final protected static function createStub(string $type): Stub
    {
        return self::testDoubleFactory()->createStub($type);
    }

    /**
     * @param list<class-string> $interfaces
     *
     * @throws MockObjectException
     */
    final protected static function createStubForIntersectionOfInterfaces(array $interfaces): Stub
    {
        return self::testDoubleFactory()->createStubForIntersectionOfInterfaces($interfaces);
    }

    /**
     * Creates (and configures) a test stub for the specified interface or class.
     *
     * @template RealInstanceType of object
     *
     * @param class-string<RealInstanceType> $type
     * @param array<non-empty-string, mixed> $configuration
     *
     * @throws InvalidArgumentException
     * @throws MockObjectException
     * @throws NoPreviousThrowableException
     *
     * @return RealInstanceType&Stub
     */
    final protected static function createConfiguredStub(string $type, array $configuration): Stub
    {
        return self::testDoubleFactory()->createConfiguredStub($type, $configuration);
    }

    private static function testDoubleFactory(): TestDoubleFactory
    {
        return new TestDoubleFactory(static::class, Event\Facade::emitter());
    }
}
