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
use function is_subclass_of;
use FilesystemIterator;
use LogicException;
use PHPUnit\Event\Telemetry\HRTime;
use PHPUnit\Event\Tracer\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\TestFixture\RecordingSubscriber;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use ReflectionProperty;
use SplFileInfo;

#[CoversClass(Facade::class)]
#[Small]
#[Group('event-system')]
final class FacadeTest extends TestCase
{
    /**
     * @return iterable<non-empty-string, array{non-empty-string}>
     */
    public static function subscriberInterfaceProvider(): iterable
    {
        foreach (['Application', 'Test', 'TestRunner', 'TestSuite'] as $topic) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(__DIR__ . '/../../../src/Event/Events/' . $topic, FilesystemIterator::SKIP_DOTS),
            );

            foreach ($files as $file) {
                assert($file instanceof SplFileInfo);

                $eventClass = __NAMESPACE__ . '\\' . $topic . '\\' . $file->getBasename('.php');

                if (is_subclass_of($eventClass, Event::class)) {
                    yield $eventClass => [$eventClass . 'Subscriber'];
                }
            }
        }
    }

    public function testSubscriberRegistrationDoesNotWorkWhenEventFacadeIsSealed(): void
    {
        $this->expectException(EventFacadeIsSealedException::class);

        Facade::instance()->registerSubscriber(
            new class implements Subscriber
            {},
        );
    }

    public function testRegistrationOfSubscribersForCollectedEventsDoesNotWorkWhenEventFacadeIsSealed(): void
    {
        $this->expectException(EventFacadeIsSealedException::class);

        Facade::instance()->registerSubscribersForCollectedEvents(
            new class implements Subscriber
            {},
        );
    }

    public function testStopsMeasuringTheTelemetryOfEvents(): void
    {
        $tracer = new class implements Tracer
        {
            /**
             * @var list<Telemetry\Info>
             */
            public array $telemetry = [];

            public function trace(Event $event): void
            {
                if ($event instanceof Test\PreparationStarted) {
                    $this->telemetry[] = $event->telemetryInfo();
                }
            }
        };

        $facade = new Facade;

        $facade->registerTracer($tracer);
        $facade->seal();

        // the event facade of the test run is swapped for this one, as the
        // emitter is taken from the instance of the event facade, and the
        // telemetry of the events of the test run must still be measured
        $property = new ReflectionProperty(Facade::class, 'instance');
        $instance = $property->getValue();

        $property->setValue(null, $facade);

        try {
            $test = $this->valueObjectForEvents();

            Facade::emitter()->testPreparationStarted($test);

            $facade->stopMeasuringTelemetry();

            Facade::emitter()->testPreparationStarted($test);
            Facade::emitter()->testPreparationStarted($test);
        } finally {
            $property->setValue(null, $instance);
        }

        [$measured, $first, $second] = $tracer->telemetry;

        $this->assertSame($measured, $first);
        $this->assertSame($first, $second);
    }

    public function testCollectsTheEventsThatAreEmittedWhileItsClosureRuns(): void
    {
        [$facade, $tracer] = $this->sealedFacadeWithTracer();

        [$event] = $tracer->events;

        $events = new EventCollection;

        $events->add($event);

        $collected = $facade->collectingEvents(
            static function () use ($facade, $events): void
            {
                $facade->forward($events);
            },
        );

        $this->assertSame([$event], $collected->asArray());
        $this->assertSame([$event], $tracer->events);
    }

    public function testForwardsTheEventsThatWereCollectedBeforeItsClosureRaisedAThrowableAndRaisesIt(): void
    {
        [$facade, $tracer] = $this->sealedFacadeWithTracer();

        [$event] = $tracer->events;

        $events = new EventCollection;

        $events->add($event);

        $exception = new LogicException;

        try {
            $facade->collectingEvents(
                static function () use ($facade, $events, $exception): void
                {
                    $facade->forward($events);

                    throw $exception;
                },
            );

            $this->fail('The exception was not raised');
        } catch (LogicException $e) {
            $this->assertSame($exception, $e);
        }

        $this->assertSame([$event, $event], $tracer->events);
    }

    public function testRegistrationOfSubscriberForEventsOfThisProcessDoesNotWorkWhenEventFacadeIsSealed(): void
    {
        $this->expectException(EventFacadeIsSealedException::class);

        Facade::instance()->registerSubscriberForEventsOfThisProcess(
            new class implements Subscriber
            {},
        );
    }

    public function testRegistersSeveralSubscribersForEventsOfThisProcessAtOnce(): void
    {
        $facade = new Facade;

        $first = new class extends RecordingSubscriber implements TestRunner\EventFacadeSealedSubscriber
        {
            public function notify(TestRunner\EventFacadeSealed $event): void
            {
                $this->record($event);
            }
        };

        $second = new class extends RecordingSubscriber implements TestRunner\EventFacadeSealedSubscriber
        {
            public function notify(TestRunner\EventFacadeSealed $event): void
            {
                $this->record($event);
            }
        };

        $facade->registerSubscribersForEventsOfThisProcess($first, $second);

        // Sealing the facade emits an event in this process, so every
        // subscriber that was registered for the events of this process is
        // notified of it.
        $facade->seal();

        $this->assertSame(1, $first->recordedEventCount());
        $this->assertSame(1, $second->recordedEventCount());
    }

    public function testUsesTheIsolationDispatcherOfAFacadeThatWasInitializedForIsolation(): void
    {
        // In a process whose event facade was initialized for isolation — the
        // worker process of a parallel test run, for example — the emitter
        // dispatches to the isolation dispatcher, so the collection windows
        // must be opened on that dispatcher and not on the deferring one.
        $facade = new Facade;

        $dispatcher = new CollectingDispatcher(
            new DirectDispatcher(new ReflectionMethod(Facade::class, 'typeMap')->invoke($facade)),
            new DirectDispatcher(new ReflectionMethod(Facade::class, 'typeMap')->invoke($facade)),
        );

        new ReflectionProperty(Facade::class, 'isolationDispatcher')->setValue($facade, $dispatcher);

        $facade->startCollectingEvents();

        $this->expectException(EventsAreAlreadyBeingCollectedException::class);

        $dispatcher->startCollectingEvents();
    }

    public function testKeepsTheEmitterWhenInitializedForIsolationRepeatedly(): void
    {
        // A persistent worker process of a parallel test run initializes its
        // event facade for isolation once per unit, but the error handler and
        // the code coverage singletons hold the emitter from when the worker
        // booted, so the emitter must keep its identity across those calls.
        $facade   = new Facade;
        $property = new ReflectionProperty(Facade::class, 'emitter');
        $emitter  = $property->getValue($facade);

        // Initializing the event facade for isolation also initializes the
        // deprecation collector for isolation, which is process-wide state
        // that the process running this test must get back.
        $inIsolationProperty = new ReflectionProperty(DeprecationCollector::class, 'inIsolation');
        $inIsolation         = $inIsolationProperty->getValue();

        try {
            $first  = $facade->initForIsolation(HRTime::fromSecondsAndNanoseconds(1, 0));
            $second = $facade->initForIsolation(HRTime::fromSecondsAndNanoseconds(2, 0));
        } finally {
            $inIsolationProperty->setValue(null, $inIsolation);
        }

        $this->assertSame($emitter, $property->getValue($facade));
        $this->assertNotSame($first, $second);
    }

    public function testRequiresOnlyEventsFromChildProcessesThatAreReceivedOnceItIsSealed(): void
    {
        $facade = new Facade;

        $facade->registerSubscriber(
            new class implements Test\PreparationStartedSubscriber
            {
                public function notify(Test\PreparationStarted $event): void
                {
                }
            },
        );

        $this->assertNull($facade->eventsRequiredFromChildProcesses());

        $facade->seal();

        $this->assertSame([Test\PreparationStarted::class], $facade->eventsRequiredFromChildProcesses());
    }

    /**
     * The mapping of the default types is not validated when the event facade
     * is created.
     */
    public function testMappingOfDefaultTypesIsValid(): void
    {
        $mapping = new ReflectionProperty(TypeMap::class, 'mapping')->getValue(
            new ReflectionMethod(Facade::class, 'typeMap')->invoke(new Facade),
        );

        $this->assertIsArray($mapping);
        $this->assertNotEmpty($mapping);

        $typeMap = new TypeMap;

        foreach ($mapping as $subscriberInterface => $eventClass) {
            $typeMap->addMapping($subscriberInterface, $eventClass);
        }

        $this->assertEquals($mapping, new ReflectionProperty(TypeMap::class, 'mapping')->getValue($typeMap));
    }

    /**
     * An event that is not known is never required, as no subscriber can be
     * registered for it, and would thus never be emitted.
     *
     * @param class-string<Subscriber> $subscriberInterface
     */
    #[DataProvider('subscriberInterfaceProvider')]
    public function testKnowsEveryEvent(string $subscriberInterface): void
    {
        $this->assertTrue(new Facade()->isKnownSubscriberType($this->createStub($subscriberInterface)));
    }

    public function testKnowsWhetherEventsCanBeDispatchedToASubscriber(): void
    {
        $facade = new Facade;

        $this->assertTrue(
            $facade->isKnownSubscriberType(
                new class implements Test\PreparationStartedSubscriber
                {
                    public function notify(Test\PreparationStarted $event): void
                    {
                    }
                },
            ),
        );

        $this->assertFalse(
            $facade->isKnownSubscriberType(
                new class implements Subscriber
                {
                },
            ),
        );
    }

    public function testTracerRegistrationDoesNotWorkWhenEventFacadeIsSealed(): void
    {
        $this->expectException(EventFacadeIsSealedException::class);

        Facade::instance()->registerTracer(
            new class implements Tracer
            {
                public function trace(Event $event): void
                {
                }
            },
        );
    }

    /**
     * @return array{0: Facade, 1: object{events: list<Event>}&Tracer}
     */
    private function sealedFacadeWithTracer(): array
    {
        $tracer = new class implements Tracer
        {
            /**
             * @var list<Event>
             */
            public array $events = [];

            public function trace(Event $event): void
            {
                $this->events[] = $event;
            }
        };

        $facade = new Facade;

        $facade->registerTracer($tracer);
        $facade->seal();

        return [$facade, $tracer];
    }
}
