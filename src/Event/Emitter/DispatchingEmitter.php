<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event;

use function assert;
use function getmypid;
use function memory_reset_peak_usage;
use function preg_match;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\ComparisonFailure;
use PHPUnit\Event\Code\IssueTrigger\IssueTrigger;
use PHPUnit\Event\Code\NoTestCaseObjectOnCallStackException;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\TestMethodBuilder;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\Code\ThrowableBuilder;
use PHPUnit\Event\Test\DataProviderMethodCalled;
use PHPUnit\Event\Test\DataProviderMethodFinished;
use PHPUnit\Event\TestSuite\Filtered as TestSuiteFiltered;
use PHPUnit\Event\TestSuite\Finished as TestSuiteFinished;
use PHPUnit\Event\TestSuite\Loaded as TestSuiteLoaded;
use PHPUnit\Event\TestSuite\Skipped as TestSuiteSkipped;
use PHPUnit\Event\TestSuite\Sorted as TestSuiteSorted;
use PHPUnit\Event\TestSuite\Started as TestSuiteStarted;
use PHPUnit\Event\TestSuite\TestSuite;
use PHPUnit\Event\TestSuite\TestSuiteBuilder;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite as FrameworkTestSuite;
use PHPUnit\Metadata\DataProvider;
use PHPUnit\Metadata\IgnorePhpunitWarnings;
use PHPUnit\Metadata\Parser\Registry;
use PHPUnit\Runner\Receipt\Outcome;
use PHPUnit\TextUI\Configuration\Configuration;
use SebastianBergmann\Comparator\Comparator;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class DispatchingEmitter implements Emitter
{
    private Dispatcher $dispatcher;
    private Telemetry\System $system;
    private Telemetry\Snapshot $startSnapshot;
    private Telemetry\Snapshot $previousSnapshot;
    private ?Telemetry\Info $previousInfo = null;
    private bool $measuresTelemetry       = true;

    public function __construct(Dispatcher $dispatcher, Telemetry\System $system)
    {
        $this->initialize($dispatcher, $system);
    }

    /**
     * Re-target this emitter to another dispatcher and telemetry system, as if
     * it had been constructed with them. The emitter keeps its identity, so
     * objects that hold it — the error handler and the code coverage singletons
     * of a worker process, for example — keep dispatching to the dispatcher
     * that is current, and not to the one that was current when they were
     * created.
     *
     * @internal This method is not covered by the backward compatibility promise for PHPUnit
     */
    public function initialize(Dispatcher $dispatcher, Telemetry\System $system): void
    {
        $this->dispatcher = $dispatcher;
        $this->system     = $system;

        $this->startSnapshot     = $system->snapshot();
        $this->previousSnapshot  = $this->startSnapshot;
        $this->previousInfo      = null;
        $this->measuresTelemetry = true;
    }

    /**
     * The events that are emitted from now on carry the telemetry of the last
     * event whose telemetry was measured. Measuring the telemetry of an event
     * takes most of the time that emitting it takes, and a process in which
     * nothing reads the telemetry of events does not need it.
     */
    public function stopMeasuringTelemetry(): void
    {
        $this->measuresTelemetry = false;
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function applicationStarted(): void
    {
        if (!$this->isRequired(Application\Started::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Application\Started(
                $this->telemetryInfo(),
                new Runtime\Runtime,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerStarted(): void
    {
        if (!$this->isRequired(TestRunner\Started::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\Started(
                $this->telemetryInfo(),
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerConfigured(Configuration $configuration): void
    {
        if (!$this->isRequired(TestRunner\Configured::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\Configured(
                $this->telemetryInfo(),
                $configuration,
            ),
        );
    }

    /**
     * @param non-empty-string $filename
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerBootstrapFinished(string $filename): void
    {
        if (!$this->isRequired(TestRunner\BootstrapFinished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\BootstrapFinished(
                $this->telemetryInfo(),
                $filename,
            ),
        );
    }

    /**
     * @param class-string          $className
     * @param array<string, string> $parameters
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerBootstrappedExtension(string $className, array $parameters): void
    {
        if (!$this->isRequired(TestRunner\ExtensionBootstrapped::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ExtensionBootstrapped(
                $this->telemetryInfo(),
                $className,
                $parameters,
            ),
        );
    }

    /**
     * @param class-string     $testClassName
     * @param non-empty-string $testMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function dataProviderMethodCalled(string $testClassName, string $testMethodName, DataProvider $dataProvider): void
    {
        if (!$this->isRequired(DataProviderMethodCalled::class)) {
            return;
        }

        $testMethod         = new ClassMethod($testClassName, $testMethodName);
        $dataProviderMethod = new ClassMethod($dataProvider->className(), $dataProvider->methodName());

        $this->dispatcher->dispatch(
            new DataProviderMethodCalled(
                $this->telemetryInfo(),
                $testMethod,
                $dataProviderMethod,
            ),
        );
    }

    /**
     * @param class-string     $testClassName
     * @param non-empty-string $testMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function dataProviderMethodFinished(string $testClassName, string $testMethodName, DataProvider ...$calledDataProviders): void
    {
        if (!$this->isRequired(DataProviderMethodFinished::class)) {
            return;
        }

        $testMethod    = new ClassMethod($testClassName, $testMethodName);
        $calledMethods = [];

        foreach ($calledDataProviders as $dataProvider) {
            $calledMethods[] = new ClassMethod($dataProvider->className(), $dataProvider->methodName());
        }

        $this->dispatcher->dispatch(
            new DataProviderMethodFinished(
                $this->telemetryInfo(),
                $testMethod,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSuiteLoaded(TestSuite $testSuite): void
    {
        if (!$this->isRequired(TestSuiteLoaded::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestSuiteLoaded(
                $this->telemetryInfo(),
                $testSuite,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws UnknownEventTypeException
     */
    public function testSuiteFiltered(FrameworkTestSuite $testSuite): void
    {
        if (!$this->isRequired(TestSuiteFiltered::class)) {
            return;
        }

        $testSuiteValueObject = TestSuiteBuilder::from($testSuite);

        $this->dispatcher->dispatch(
            new TestSuiteFiltered(
                $this->telemetryInfo(),
                $testSuiteValueObject,
            ),
        );
    }

    /**
     * @param list<non-empty-string> $pipeline
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSuiteSorted(array $pipeline): void
    {
        if (!$this->isRequired(TestSuiteSorted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestSuiteSorted(
                $this->telemetryInfo(),
                $pipeline,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerEventFacadeSealed(): void
    {
        if (!$this->isRequired(TestRunner\EventFacadeSealed::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\EventFacadeSealed(
                $this->telemetryInfo(),
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerExecutionStarted(TestSuite $testSuite): void
    {
        if (!$this->isRequired(TestRunner\ExecutionStarted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ExecutionStarted(
                $this->telemetryInfo(),
                $testSuite,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerDisabledGarbageCollection(): void
    {
        if (!$this->isRequired(TestRunner\GarbageCollectionDisabled::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\GarbageCollectionDisabled($this->telemetryInfo()),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredGarbageCollection(): void
    {
        if (!$this->isRequired(TestRunner\GarbageCollectionTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\GarbageCollectionTriggered($this->telemetryInfo()),
        );
    }

    public function childProcessStarted(TestRunner\ChildProcessReason $reason): void
    {
        if (!$this->isRequired(TestRunner\ChildProcessStarted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ChildProcessStarted(
                $this->telemetryInfo(),
                $reason,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     */
    public function childProcessErrored(TestRunner\ChildProcessReason $reason, string $message, ?int $exitCode, ?int $signal): void
    {
        if (!$this->isRequired(TestRunner\ChildProcessErrored::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ChildProcessErrored(
                $this->telemetryInfo(),
                $reason,
                $message,
                $exitCode,
                $signal,
            ),
        );
    }

    public function childProcessFinished(TestRunner\ChildProcessReason $reason, string $stdout, string $stderr, ?int $exitCode, ?int $signal): void
    {
        if (!$this->isRequired(TestRunner\ChildProcessFinished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ChildProcessFinished(
                $this->telemetryInfo(),
                $reason,
                $stdout,
                $stderr,
                $exitCode,
                $signal,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSuiteSkipped(TestSuite $testSuite, string $message): void
    {
        if (!$this->isRequired(TestSuiteSkipped::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestSuiteSkipped(
                $this->telemetryInfo(),
                $testSuite,
                $message,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSuiteStarted(TestSuite $testSuite): void
    {
        if (!$this->isRequired(TestSuiteStarted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestSuiteStarted(
                $this->telemetryInfo(),
                $testSuite,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPreparationStarted(Code\Test $test): void
    {
        if (!$this->isRequired(Test\PreparationStarted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PreparationStarted(
                $this->telemetryInfo(),
                $test,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPreparationErrored(Code\Test $test, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PreparationErrored::class)) {
            return;
        }

        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PreparationErrored(
                $this->telemetryInfo(),
                $test,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPreparationFailed(Code\Test $test, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PreparationFailed::class)) {
            return;
        }

        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PreparationFailed(
                $this->telemetryInfo(),
                $test,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeFirstTestMethodCalled(string $testClassName, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\BeforeFirstTestMethodCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($testClassName, $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\BeforeFirstTestMethodCalled(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeFirstTestMethodErrored(string $testClassName, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\BeforeFirstTestMethodErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($testClassName, $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\BeforeFirstTestMethodErrored(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeFirstTestMethodFailed(string $testClassName, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\BeforeFirstTestMethodFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($testClassName, $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\BeforeFirstTestMethodFailed(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeFirstTestMethodFinished(string $testClassName, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\BeforeFirstTestMethodFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($testClassName, $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\BeforeFirstTestMethodFinished(
                $this->telemetryInfo(),
                $testClassName,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeTestMethodCalled(TestMethod $test, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\BeforeTestMethodCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($test->className(), $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\BeforeTestMethodCalled(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeTestMethodErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\BeforeTestMethodErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\BeforeTestMethodErrored(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeTestMethodFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\BeforeTestMethodFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\BeforeTestMethodFailed(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function beforeTestMethodFinished(TestMethod $test, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\BeforeTestMethodFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($test->className(), $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\BeforeTestMethodFinished(
                $this->telemetryInfo(),
                $test,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function preConditionCalled(TestMethod $test, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\PreConditionCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($test->className(), $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\PreConditionCalled(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function preConditionErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PreConditionErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PreConditionErrored(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function preConditionFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PreConditionFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PreConditionFailed(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function preConditionFinished(TestMethod $test, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\PreConditionFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($test->className(), $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\PreConditionFinished(
                $this->telemetryInfo(),
                $test,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPrepared(Code\Test $test): void
    {
        memory_reset_peak_usage();

        if (!$this->isRequired(Test\Prepared::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Prepared(
                $this->telemetryInfo(),
                $test,
            ),
        );
    }

    /**
     * @param class-string<Comparator> $className
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRegisteredComparator(string $className): void
    {
        if (!$this->isRequired(Test\ComparatorRegistered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\ComparatorRegistered(
                $this->telemetryInfo(),
                $className,
            ),
        );
    }

    /**
     * @param class-string     $className
     * @param non-empty-string $methodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testUsedCustomMethodInvocation(TestMethod $test, string $className, string $methodName): void
    {
        if (!$this->isRequired(Test\CustomTestMethodInvocationUsed::class)) {
            return;
        }

        $customTestMethodInvocation = new ClassMethod($className, $methodName);

        $this->dispatcher->dispatch(
            new Test\CustomTestMethodInvocationUsed(
                $this->telemetryInfo(),
                $test,
                $customTestMethodInvocation,
            ),
        );
    }

    /**
     * @param class-string $className
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testCreatedMockObject(string $className): void
    {
        if (!$this->isRequired(Test\MockObjectCreated::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\MockObjectCreated(
                $this->telemetryInfo(),
                $className,
            ),
        );
    }

    /**
     * @param list<class-string> $interfaces
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testCreatedMockObjectForIntersectionOfInterfaces(array $interfaces): void
    {
        if (!$this->isRequired(Test\MockObjectForIntersectionOfInterfacesCreated::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\MockObjectForIntersectionOfInterfacesCreated(
                $this->telemetryInfo(),
                $interfaces,
            ),
        );
    }

    /**
     * @param class-string $className
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testCreatedPartialMockObject(string $className, string ...$methodNames): void
    {
        if (!$this->isRequired(Test\PartialMockObjectCreated::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PartialMockObjectCreated(
                $this->telemetryInfo(),
                $className,
                ...$methodNames,
            ),
        );
    }

    /**
     * @param class-string $className
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testCreatedStub(string $className): void
    {
        if (!$this->isRequired(Test\TestStubCreated::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\TestStubCreated(
                $this->telemetryInfo(),
                $className,
            ),
        );
    }

    /**
     * @param list<class-string> $interfaces
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testCreatedStubForIntersectionOfInterfaces(array $interfaces): void
    {
        if (!$this->isRequired(Test\TestStubForIntersectionOfInterfacesCreated::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\TestStubForIntersectionOfInterfacesCreated(
                $this->telemetryInfo(),
                $interfaces,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testErrored(Code\Test $test, Throwable $throwable): void
    {
        if (!$this->isRequired(Test\Errored::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Errored(
                $this->telemetryInfo(),
                $test,
                $throwable,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testFailed(Code\Test $test, Throwable $throwable, ?ComparisonFailure $comparisonFailure): void
    {
        if (!$this->isRequired(Test\Failed::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Failed(
                $this->telemetryInfo(),
                $test,
                $throwable,
                $comparisonFailure,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testAttemptErrored(Code\Test $test, Throwable $throwable, Telemetry\Duration $duration): void
    {
        if (!$this->isRequired(Test\AttemptErrored::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\AttemptErrored(
                $this->telemetryInfo(),
                $test,
                $throwable,
                $duration,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testAttemptFailed(Code\Test $test, Throwable $throwable, ?ComparisonFailure $comparisonFailure, Telemetry\Duration $duration): void
    {
        if (!$this->isRequired(Test\AttemptFailed::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\AttemptFailed(
                $this->telemetryInfo(),
                $test,
                $throwable,
                $comparisonFailure,
                $duration,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPassed(Code\Test $test): void
    {
        if (!$this->isRequired(Test\Passed::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Passed(
                $this->telemetryInfo(),
                $test,
            ),
        );
    }

    /**
     * @param non-negative-int          $seed
     * @param non-negative-int          $numberOfExamplesChecked
     * @param non-negative-int          $numberOfExplicitExamplesChecked
     * @param non-negative-int          $numberOfExamplesRejected
     * @param list<Code\Classification> $classifications
     * @param list<Code\ObservedValues> $observations
     * @param list<Code\TargetedScore>  $targets
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPropertyChecked(Code\Test $test, int $seed, int $numberOfExamplesChecked, int $numberOfExplicitExamplesChecked, int $numberOfExamplesRejected, array $classifications, array $observations, array $targets): void
    {
        if (!$this->isRequired(Test\PropertyChecked::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PropertyChecked(
                $this->telemetryInfo(),
                $test,
                $seed,
                $numberOfExamplesChecked,
                $numberOfExplicitExamplesChecked,
                $numberOfExamplesRejected,
                $classifications,
                $observations,
                $targets,
            ),
        );
    }

    /**
     * @param non-negative-int              $seed
     * @param non-negative-int              $numberOfExamplesChecked
     * @param non-negative-int              $numberOfShrinkingAttempts
     * @param non-negative-int              $numberOfShrinkingSteps
     * @param list<Code\OtherFalsification> $otherFalsifications
     * @param non-negative-int              $numberOfReplays
     * @param non-negative-int              $numberOfReproductions
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPropertyFalsified(Code\Test $test, int $seed, int $numberOfExamplesChecked, int $numberOfShrinkingAttempts, int $numberOfShrinkingSteps, bool $shrinkingBudgetExhausted, bool $shrinkingInterrupted, Code\Counterexample $counterexample, array $otherFalsifications, int $numberOfReplays, int $numberOfReproductions): void
    {
        if (!$this->isRequired(Test\PropertyFalsified::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PropertyFalsified(
                $this->telemetryInfo(),
                $test,
                $seed,
                $numberOfExamplesChecked,
                $numberOfShrinkingAttempts,
                $numberOfShrinkingSteps,
                $shrinkingBudgetExhausted,
                $shrinkingInterrupted,
                $counterexample,
                $otherFalsifications,
                $numberOfReplays,
                $numberOfReproductions,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testConsideredRisky(Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\ConsideredRisky::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\ConsideredRisky(
                $this->telemetryInfo(),
                $test,
                $message,
            ),
        );
    }

    /**
     * @param positive-int $timeLimit
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testExceededTimeLimit(Code\Test $test, int $timeLimit): void
    {
        if (!$this->isRequired(Test\TimeLimitExceeded::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\TimeLimitExceeded(
                $this->telemetryInfo(),
                $test,
                $timeLimit,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testMarkedAsIncomplete(Code\Test $test, Throwable $throwable): void
    {
        if (!$this->isRequired(Test\MarkedIncomplete::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\MarkedIncomplete(
                $this->telemetryInfo(),
                $test,
                $throwable,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSkipped(Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\Skipped::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Skipped(
                $this->telemetryInfo(),
                $test,
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws NoTestCaseObjectOnCallStackException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpunitDeprecation(?Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\PhpunitDeprecationTriggered::class)) {
            return;
        }

        if ($test === null) {
            $test = TestMethodBuilder::fromCallStack();
        }

        if ($test->isTestMethod()) {
            assert($test instanceof TestMethod);

            if ($test->metadata()->isIgnorePhpunitDeprecations()->isNotEmpty()) {
                return;
            }
        }

        $this->dispatcher->dispatch(
            new Test\PhpunitDeprecationTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws NoTestCaseObjectOnCallStackException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpunitNotice(Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\PhpunitNoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PhpunitNoticeTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpDeprecation(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByTest, bool $ignoredByFilter, IssueTrigger $trigger): void
    {
        if (!$this->isRequired(Test\PhpDeprecationTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PhpDeprecationTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
                $ignoredByTest,
                $ignoredByFilter,
                $trigger,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $stackTrace
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredDeprecation(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByTest, bool $ignoredByFilter, IssueTrigger $trigger, string $stackTrace): void
    {
        if (!$this->isRequired(Test\DeprecationTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\DeprecationTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
                $ignoredByTest,
                $ignoredByFilter,
                $trigger,
                $stackTrace,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredError(Code\Test $test, string $message, string $file, int $line, bool $suppressed): void
    {
        if (!$this->isRequired(Test\ErrorTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\ErrorTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredNotice(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(Test\NoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\NoticeTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpNotice(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(Test\PhpNoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PhpNoticeTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredWarning(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(Test\WarningTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\WarningTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpWarning(Code\Test $test, string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(Test\PhpWarningTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PhpWarningTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpunitError(Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\PhpunitErrorTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PhpunitErrorTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testTriggeredPhpunitWarning(Code\Test $test, string $message): void
    {
        if (!$this->isRequired(Test\PhpunitWarningTriggered::class)) {
            return;
        }

        $ignoredByTest = false;

        if ($test->isTestMethod()) {
            assert($test instanceof TestMethod);

            $metadata = Registry::parser()->forMethod($test->className(), $test->methodName())->isIgnorePhpunitWarnings()->asArray();

            if (isset($metadata[0])) {
                assert($metadata[0] instanceof IgnorePhpunitWarnings);

                $messagePattern = $metadata[0]->messagePattern();

                if ($messagePattern === null || (bool) preg_match('{' . $messagePattern . '}', $message)) {
                    $ignoredByTest = true;
                }
            }
        }

        $this->dispatcher->dispatch(
            new Test\PhpunitWarningTriggered(
                $this->telemetryInfo(),
                $test,
                $message,
                $ignoredByTest,
            ),
        );
    }

    /**
     * @param non-empty-string $output
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testPrintedUnexpectedOutput(string $output): void
    {
        if (!$this->isRequired(Test\PrintedUnexpectedOutput::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\PrintedUnexpectedOutput(
                $this->telemetryInfo(),
                $output,
            ),
        );
    }

    /**
     * @param non-empty-string $additionalInformation
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testProvidedAdditionalInformation(TestMethod $test, string $additionalInformation): void
    {
        if (!$this->isRequired(Test\AdditionalInformationProvided::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\AdditionalInformationProvided(
                $this->telemetryInfo(),
                $test,
                $additionalInformation,
            ),
        );
    }

    /**
     * @param non-negative-int $numberOfAssertionsPerformed
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testFinished(Code\Test $test, int $numberOfAssertionsPerformed): void
    {
        if (!$this->isRequired(Test\Finished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Test\Finished(
                $this->telemetryInfo(),
                $test,
                $numberOfAssertionsPerformed,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function postConditionCalled(TestMethod $test, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\PostConditionCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($test->className(), $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\PostConditionCalled(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function postConditionErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PostConditionErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PostConditionErrored(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function postConditionFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\PostConditionFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\PostConditionFailed(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function postConditionFinished(TestMethod $test, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\PostConditionFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($test->className(), $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\PostConditionFinished(
                $this->telemetryInfo(),
                $test,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterTestMethodCalled(TestMethod $test, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\AfterTestMethodCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($test->className(), $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\AfterTestMethodCalled(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterTestMethodErrored(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\AfterTestMethodErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\AfterTestMethodErrored(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterTestMethodFailed(TestMethod $test, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\AfterTestMethodFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($test->className(), $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\AfterTestMethodFailed(
                $this->telemetryInfo(),
                $test,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param non-empty-string ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterTestMethodFinished(TestMethod $test, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\AfterTestMethodFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($test->className(), $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\AfterTestMethodFinished(
                $this->telemetryInfo(),
                $test,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterLastTestMethodCalled(string $testClassName, string $calledMethodName): void
    {
        if (!$this->isRequired(Test\AfterLastTestMethodCalled::class)) {
            return;
        }

        $calledMethod = new ClassMethod($testClassName, $calledMethodName);

        $this->dispatcher->dispatch(
            new Test\AfterLastTestMethodCalled(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterLastTestMethodErrored(string $testClassName, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\AfterLastTestMethodErrored::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($testClassName, $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\AfterLastTestMethodErrored(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       $calledMethodName
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterLastTestMethodFailed(string $testClassName, string $calledMethodName, \Throwable $throwable): void
    {
        if (!$this->isRequired(Test\AfterLastTestMethodFailed::class)) {
            return;
        }

        $calledMethod         = new ClassMethod($testClassName, $calledMethodName);
        $throwableValueObject = ThrowableBuilder::from($throwable);

        $this->dispatcher->dispatch(
            new Test\AfterLastTestMethodFailed(
                $this->telemetryInfo(),
                $testClassName,
                $calledMethod,
                $throwableValueObject,
            ),
        );
    }

    /**
     * @param class-string<TestCase> $testClassName
     * @param non-empty-string       ...$calledMethodNames
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function afterLastTestMethodFinished(string $testClassName, string ...$calledMethodNames): void
    {
        if (!$this->isRequired(Test\AfterLastTestMethodFinished::class)) {
            return;
        }

        $calledMethods = $this->calledMethods($testClassName, $calledMethodNames);

        $this->dispatcher->dispatch(
            new Test\AfterLastTestMethodFinished(
                $this->telemetryInfo(),
                $testClassName,
                ...$calledMethods,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testSuiteFinished(TestSuite $testSuite): void
    {
        if (!$this->isRequired(TestSuiteFinished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestSuiteFinished(
                $this->telemetryInfo(),
                $testSuite,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerStartedStaticAnalysisForCodeCoverage(): void
    {
        if (!$this->isRequired(TestRunner\StaticAnalysisForCodeCoverageStarted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\StaticAnalysisForCodeCoverageStarted(
                $this->telemetryInfo(),
            ),
        );
    }

    /**
     * @param non-negative-int $cacheHits
     * @param non-negative-int $cacheMisses
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerFinishedStaticAnalysisForCodeCoverage(int $cacheHits, int $cacheMisses): void
    {
        if (!$this->isRequired(TestRunner\StaticAnalysisForCodeCoverageFinished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\StaticAnalysisForCodeCoverageFinished(
                $this->telemetryInfo(),
                $cacheHits,
                $cacheMisses,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpunitDeprecation(string $message): void
    {
        if (!$this->isRequired(TestRunner\PhpunitDeprecationTriggered::class)) {
            return;
        }

        try {
            if (TestMethodBuilder::fromCallStack()->metadata()->isIgnorePhpunitDeprecations()->isNotEmpty()) {
                return;
            }
        } catch (NoTestCaseObjectOnCallStackException) {
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpunitDeprecationTriggered(
                $this->telemetryInfo(),
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpunitNotice(string $message): void
    {
        if (!$this->isRequired(TestRunner\PhpunitNoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpunitNoticeTriggered(
                $this->telemetryInfo(),
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpunitWarning(string $message): void
    {
        if (!$this->isRequired(TestRunner\PhpunitWarningTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpunitWarningTriggered(
                $this->telemetryInfo(),
                $message,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpNotice(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(TestRunner\PhpNoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpNoticeTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredNotice(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(TestRunner\NoticeTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\NoticeTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpWarning(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(TestRunner\PhpWarningTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpWarningTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredWarning(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline): void
    {
        if (!$this->isRequired(TestRunner\WarningTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\WarningTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredPhpDeprecation(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByFilter, IssueTrigger $trigger): void
    {
        if (!$this->isRequired(TestRunner\PhpDeprecationTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\PhpDeprecationTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
                $ignoredByFilter,
                $trigger,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     * @param non-empty-string $stackTrace
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredDeprecation(string $message, string $file, int $line, bool $suppressed, bool $ignoredByBaseline, bool $ignoredByFilter, IssueTrigger $trigger, string $stackTrace): void
    {
        if (!$this->isRequired(TestRunner\DeprecationTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\DeprecationTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
                $ignoredByBaseline,
                $ignoredByFilter,
                $trigger,
                $stackTrace,
            ),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $file
     * @param positive-int     $line
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTriggeredError(string $message, string $file, int $line, bool $suppressed): void
    {
        if (!$this->isRequired(TestRunner\ErrorTriggered::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ErrorTriggered(
                $this->telemetryInfo(),
                $message,
                $file,
                $line,
                $suppressed,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerEnabledGarbageCollection(): void
    {
        if (!$this->isRequired(TestRunner\GarbageCollectionEnabled::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\GarbageCollectionEnabled($this->telemetryInfo()),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerExecutionAborted(): void
    {
        if (!$this->isRequired(TestRunner\ExecutionAborted::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ExecutionAborted($this->telemetryInfo()),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerExecutionFinished(): void
    {
        if (!$this->isRequired(TestRunner\ExecutionFinished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\ExecutionFinished($this->telemetryInfo()),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerFinished(): void
    {
        if (!$this->isRequired(TestRunner\Finished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\Finished($this->telemetryInfo()),
        );
    }

    /**
     * @param positive-int $timeLimit
     *
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function testRunnerTimeLimitExceeded(int $timeLimit): void
    {
        if (!$this->isRequired(TestRunner\TimeLimitExceeded::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new TestRunner\TimeLimitExceeded($this->telemetryInfo(), $timeLimit),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws UnknownEventTypeException
     */
    public function applicationFinished(Outcome $outcome): void
    {
        if (!$this->isRequired(Application\Finished::class)) {
            return;
        }

        $this->dispatcher->dispatch(
            new Application\Finished(
                $this->telemetryInfo(),
                $outcome,
            ),
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    /**
     * @param class-string           $className
     * @param list<non-empty-string> $methodNames
     *
     * @return list<ClassMethod>
     */
    private function calledMethods(string $className, array $methodNames): array
    {
        $calledMethods = [];

        foreach ($methodNames as $methodName) {
            $calledMethods[] = new ClassMethod($className, $methodName);
        }

        return $calledMethods;
    }

    /**
     * Whether an event of the given class has to be created, which is only
     * the case when there is something that receives it.
     *
     * An event reports the time and the memory since the previous event, no
     * matter whether that event was created. The telemetry of an event that is
     * not created is therefore measured when these values may be read.
     *
     * @param class-string<Event> $eventClassName
     */
    private function isRequired(string $eventClassName): bool
    {
        if ($this->dispatcher->requires($eventClassName)) {
            return true;
        }

        if ($this->measuresTelemetry && $this->dispatcher->requiresTelemetryOfSkippedEvents()) {
            $this->previousSnapshot = $this->system->snapshot();
        }

        return false;
    }

    private function telemetryInfo(): Telemetry\Info
    {
        if (!$this->measuresTelemetry && $this->previousInfo !== null) {
            return $this->previousInfo;
        }

        $current = $this->system->snapshot();

        $processId = getmypid();

        if ($processId === false || $processId < 0) {
            // @codeCoverageIgnoreStart
            $processId = 0;
            // @codeCoverageIgnoreEnd
        }

        $info = new Telemetry\Info(
            $current,
            $this->startSnapshot,
            $this->previousSnapshot,
            $processId,
        );

        $this->previousSnapshot = $current;
        $this->previousInfo     = $info;

        return $info;
    }
}
