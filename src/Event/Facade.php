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
use function dirname;
use function interface_exists;
use function str_starts_with;
use Closure;
use PHPUnit\Event\Telemetry\HRTime;
use PHPUnit\Event\Telemetry\SystemGarbageCollectorStatusProvider;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use ReflectionClass;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class Facade implements EventCollector
{
    private static ?self $instance = null;
    private DispatchingEmitter $emitter;
    private ?TypeMap $typeMap                          = null;
    private ?DeferringDispatcher $deferringDispatcher  = null;
    private ?CollectingDispatcher $isolationDispatcher = null;
    private bool $requiresFullTelemetry                = false;
    private bool $sealed                               = false;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self;
        }

        return self::$instance;
    }

    public static function emitter(): Emitter
    {
        return self::instance()->emitter;
    }

    public function __construct()
    {
        $this->emitter = $this->createDispatchingEmitter();
    }

    /**
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscribers(Subscriber ...$subscribers): void
    {
        foreach ($subscribers as $subscriber) {
            $this->registerSubscriber($subscriber);
        }
    }

    /**
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscriber(Subscriber $subscriber): void
    {
        if ($this->sealed) {
            throw new EventFacadeIsSealedException;
        }

        $this->deferredDispatcher()->registerSubscriber($subscriber);
        $this->checkTelemetryRequirement($subscriber);
    }

    /**
     * Registers subscribers that are notified of events while they are being
     * collected instead of dispatched, for instance for an attempt of a
     * retried test.
     *
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscribersForCollectedEvents(Subscriber ...$subscribers): void
    {
        if ($this->sealed) {
            throw new EventFacadeIsSealedException;
        }

        foreach ($subscribers as $subscriber) {
            $this->deferredDispatcher()->registerSubscriberForCollectedEvents($subscriber);
            $this->checkTelemetryRequirement($subscriber);
        }
    }

    /**
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscribersForEventsOfThisProcess(Subscriber ...$subscribers): void
    {
        foreach ($subscribers as $subscriber) {
            $this->registerSubscriberForEventsOfThisProcess($subscriber);
        }
    }

    /**
     * @throws EventFacadeIsSealedException
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscriberForEventsOfThisProcess(Subscriber $subscriber): void
    {
        if ($this->sealed) {
            throw new EventFacadeIsSealedException;
        }

        $this->deferredDispatcher()->registerSubscriberForEventsOfThisProcess($subscriber);
        $this->checkTelemetryRequirement($subscriber);
    }

    /**
     * Whether the given subscriber implements one of the subscriber
     * interfaces that events can be dispatched to, which registering it
     * requires.
     */
    public function isKnownSubscriberType(Subscriber $subscriber): bool
    {
        return $this->typeMap()->isKnownSubscriberType($subscriber);
    }

    /**
     * @throws EventFacadeIsSealedException
     */
    public function registerTracer(Tracer\Tracer $tracer): void
    {
        if ($this->sealed) {
            throw new EventFacadeIsSealedException;
        }

        $this->deferredDispatcher()->registerTracer($tracer);

        $this->requiresFullTelemetry = true;
    }

    /**
     * @codeCoverageIgnore
     *
     * @noinspection PhpUnused
     */
    public function initForIsolation(HRTime $offset): CollectingDispatcher
    {
        $dispatcher = new CollectingDispatcher(
            new DirectDispatcher($this->typeMap()),
            new DirectDispatcher($this->typeMap()),
        );

        DeprecationCollector::initForIsolation($dispatcher);

        $system = new Telemetry\System(
            new Telemetry\SystemStopWatchWithOffset($offset),
            new Telemetry\SystemMemoryMeter,
            new SystemGarbageCollectorStatusProvider,
            new Telemetry\SystemCpuTimeMeter,
        );

        /*
         * A persistent worker process of a parallel test run initializes its
         * event facade for isolation once per unit it runs, while the error
         * handler and the code coverage singletons that hold the emitter are
         * created once, when the worker boots. The emitter therefore keeps its
         * identity and is re-targeted instead of being replaced, so that the
         * events those singletons emit end up in the current unit's envelope.
         */
        $this->emitter->initialize($dispatcher, $system);

        $this->sealed = true;

        $this->isolationDispatcher = $dispatcher;

        return $dispatcher;
    }

    /**
     * Mint an emitter that collects its events into an independent collection,
     * without sealing this facade or replacing its emitter. Unlike
     * initForIsolation(), which can only establish one isolated emitter for the
     * whole process, any number of these can be in use at once; the parallel
     * test runner uses one per concurrently running PHPT test.
     */
    public function collectingEmitter(): CollectingEmitter
    {
        $dispatcher = new CollectingDispatcher(
            new DirectDispatcher($this->typeMap()),
            new DirectDispatcher($this->typeMap()),
        );

        return new CollectingEmitter(
            new DispatchingEmitter(
                $dispatcher,
                $this->createTelemetrySystem(),
            ),
            $dispatcher,
        );
    }

    public function forward(EventCollection $events): void
    {
        $dispatcher = $this->activeDispatcher();

        foreach ($events as $event) {
            $dispatcher->dispatch($event);
        }
    }

    /**
     * Calls $run with the events that are emitted meanwhile collected instead
     * of dispatched, and returns them.
     *
     * The collection is stopped even when $run throws, because a dispatcher
     * that is left collecting events swallows every event that is emitted
     * afterwards. The events collected before the throwable was raised are
     * forwarded rather than discarded.
     *
     * @param Closure(): void $run
     *
     * @throws EventsAreAlreadyBeingCollectedException
     * @throws Throwable
     */
    public function collectingEvents(Closure $run): EventCollection
    {
        $this->startCollectingEvents();

        try {
            $run();
        } catch (Throwable $t) {
            $this->forward($this->stopCollectingEvents());

            throw $t;
        }

        return $this->stopCollectingEvents();
    }

    /**
     * @throws EventsAreAlreadyBeingCollectedException
     */
    public function startCollectingEvents(): void
    {
        $this->activeDispatcher()->startCollectingEvents();
    }

    /**
     * Stops measuring the telemetry of the events that are emitted from now
     * on: they carry the telemetry of the last event whose telemetry was
     * measured. This is for a process in which nothing reads the telemetry of
     * events, one in which examples of properties are run on their own, for
     * instance, as measuring the telemetry of an event takes most of the time
     * that emitting it takes.
     */
    public function stopMeasuringTelemetry(): void
    {
        $this->emitter->stopMeasuringTelemetry();
    }

    /**
     * @throws EventsAreNotBeingCollectedException
     */
    public function stopCollectingEvents(): EventCollection
    {
        return $this->activeDispatcher()->stopCollectingEvents();
    }

    public function measureOnlyTimeIfPossible(): void
    {
        if ($this->sealed && !$this->requiresFullTelemetry && $this->isolationDispatcher === null) {
            $this->emitter->measureOnlyTime();
        }
    }

    public function seal(): void
    {
        $this->deferredDispatcher()->flush();

        $this->sealed = true;

        $this->emitter->testRunnerEventFacadeSealed();
    }

    private function checkTelemetryRequirement(Subscriber $subscriber): void
    {
        // A subscriber from an extension or a bootstrap script can read any
        // field of the telemetry information, regardless of its namespace.
        $file = new ReflectionClass($subscriber)->getFileName();

        if ($file === false || !str_starts_with($file, dirname(__DIR__) . '/')) {
            $this->requiresFullTelemetry = true;
        }
    }

    /**
     * The dispatcher that events are processed by in this process: the
     * isolation dispatcher in a process whose event facade was initialized
     * for isolation — a parallel test runner worker, for example — because
     * that is the dispatcher the emitter dispatches to there, and the
     * deferring dispatcher everywhere else. Forwarded events and collection
     * windows must go to this dispatcher, whichever it is.
     */
    private function activeDispatcher(): CollectingDispatcher|DeferringDispatcher
    {
        if ($this->isolationDispatcher !== null) {
            return $this->isolationDispatcher;
        }

        return $this->deferredDispatcher();
    }

    private function createDispatchingEmitter(): DispatchingEmitter
    {
        return new DispatchingEmitter(
            $this->deferredDispatcher(),
            $this->createTelemetrySystem(),
        );
    }

    private function createTelemetrySystem(): Telemetry\System
    {
        return new Telemetry\System(
            new Telemetry\SystemStopWatch,
            new Telemetry\SystemMemoryMeter,
            new SystemGarbageCollectorStatusProvider,
            new Telemetry\SystemCpuTimeMeter,
        );
    }

    private function deferredDispatcher(): DeferringDispatcher
    {
        if ($this->deferringDispatcher === null) {
            $this->deferringDispatcher = new DeferringDispatcher(
                new DirectDispatcher($this->typeMap()),
                new DirectDispatcher($this->typeMap()),
            );
        }

        return $this->deferringDispatcher;
    }

    private function typeMap(): TypeMap
    {
        if ($this->typeMap === null) {
            $typeMap = new TypeMap;

            $this->registerDefaultTypes($typeMap);

            $this->typeMap = $typeMap;
        }

        return $this->typeMap;
    }

    private function registerDefaultTypes(TypeMap $typeMap): void
    {
        $defaultEvents = [
            Application\Started::class,
            Application\Finished::class,

            Test\DataProviderMethodCalled::class,
            Test\DataProviderMethodFinished::class,
            Test\MarkedIncomplete::class,
            Test\AfterLastTestMethodCalled::class,
            Test\AfterLastTestMethodErrored::class,
            Test\AfterLastTestMethodFailed::class,
            Test\AfterLastTestMethodFinished::class,
            Test\AfterTestMethodCalled::class,
            Test\AfterTestMethodErrored::class,
            Test\AfterTestMethodFailed::class,
            Test\AfterTestMethodFinished::class,
            Test\BeforeFirstTestMethodCalled::class,
            Test\BeforeFirstTestMethodErrored::class,
            Test\BeforeFirstTestMethodFailed::class,
            Test\BeforeFirstTestMethodFinished::class,
            Test\BeforeTestMethodCalled::class,
            Test\BeforeTestMethodErrored::class,
            Test\BeforeTestMethodFailed::class,
            Test\BeforeTestMethodFinished::class,
            Test\AdditionalInformationProvided::class,
            Test\ComparatorRegistered::class,
            Test\CustomTestMethodInvocationUsed::class,
            Test\ConsideredRisky::class,
            Test\TimeLimitExceeded::class,
            Test\AttemptErrored::class,
            Test\AttemptFailed::class,
            Test\DeprecationTriggered::class,
            Test\Errored::class,
            Test\ErrorTriggered::class,
            Test\Failed::class,
            Test\Finished::class,
            Test\NoticeTriggered::class,
            Test\Passed::class,
            Test\PhpDeprecationTriggered::class,
            Test\PhpNoticeTriggered::class,
            Test\PhpunitDeprecationTriggered::class,
            Test\PhpunitNoticeTriggered::class,
            Test\PhpunitErrorTriggered::class,
            Test\PhpunitWarningTriggered::class,
            Test\PhpWarningTriggered::class,
            Test\PostConditionCalled::class,
            Test\PostConditionErrored::class,
            Test\PostConditionFailed::class,
            Test\PostConditionFinished::class,
            Test\PreConditionCalled::class,
            Test\PreConditionErrored::class,
            Test\PreConditionFailed::class,
            Test\PreConditionFinished::class,
            Test\PreparationStarted::class,
            Test\Prepared::class,
            Test\PreparationErrored::class,
            Test\PreparationFailed::class,
            Test\PrintedUnexpectedOutput::class,
            Test\PropertyChecked::class,
            Test\PropertyFalsified::class,
            Test\Skipped::class,
            Test\WarningTriggered::class,

            Test\MockObjectCreated::class,
            Test\MockObjectForIntersectionOfInterfacesCreated::class,
            Test\PartialMockObjectCreated::class,
            Test\TestStubCreated::class,
            Test\TestStubForIntersectionOfInterfacesCreated::class,

            TestRunner\BootstrapFinished::class,
            TestRunner\Configured::class,
            TestRunner\EventFacadeSealed::class,
            TestRunner\ExecutionAborted::class,
            TestRunner\ExecutionFinished::class,
            TestRunner\ExecutionStarted::class,
            TestRunner\ExtensionBootstrapped::class,
            TestRunner\Finished::class,
            TestRunner\Started::class,
            TestRunner\TimeLimitExceeded::class,
            TestRunner\PhpunitDeprecationTriggered::class,
            TestRunner\PhpunitNoticeTriggered::class,
            TestRunner\PhpunitWarningTriggered::class,
            TestRunner\DeprecationTriggered::class,
            TestRunner\ErrorTriggered::class,
            TestRunner\NoticeTriggered::class,
            TestRunner\PhpDeprecationTriggered::class,
            TestRunner\PhpNoticeTriggered::class,
            TestRunner\PhpWarningTriggered::class,
            TestRunner\WarningTriggered::class,
            TestRunner\GarbageCollectionDisabled::class,
            TestRunner\GarbageCollectionTriggered::class,
            TestRunner\GarbageCollectionEnabled::class,
            TestRunner\ChildProcessStarted::class,
            TestRunner\ChildProcessErrored::class,
            TestRunner\ChildProcessFinished::class,
            TestRunner\StaticAnalysisForCodeCoverageFinished::class,
            TestRunner\StaticAnalysisForCodeCoverageStarted::class,

            TestSuite\Filtered::class,
            TestSuite\Finished::class,
            TestSuite\Loaded::class,
            TestSuite\Skipped::class,
            TestSuite\Sorted::class,
            TestSuite\Started::class,
        ];

        foreach ($defaultEvents as $eventClass) {
            $subscriberInterface = $eventClass . 'Subscriber';

            assert(interface_exists($subscriberInterface));

            $typeMap->addMapping($subscriberInterface, $eventClass);
        }
    }
}
