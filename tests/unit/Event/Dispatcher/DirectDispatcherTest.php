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

use function gc_status;
use function getmypid;
use PHPUnit\Event\Telemetry\Info;
use PHPUnit\Event\Telemetry\Snapshot;
use PHPUnit\Event\Test\DeprecationTriggered;
use PHPUnit\Event\Test\DeprecationTriggeredSubscriber;
use PHPUnit\Event\TestRunner\Started;
use PHPUnit\Event\TestRunner\StartedSubscriber;
use PHPUnit\Event\Tracer\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\DeprecationCollector\Facade as DeprecationCollector;
use PHPUnit\Runner\DeprecationCollector\TestTriggeredDeprecationSubscriber;
use PHPUnit\TestFixture\DummyEvent;
use PHPUnit\TestFixture\DummySubscriber;
use RuntimeException;

#[CoversClass(DirectDispatcher::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/dispatcher')]
final class DirectDispatcherTest extends TestCase
{
    public function testDispatchesEventToKnownSubscribers(): void
    {
        $event   = new DummyEvent;
        $typeMap = $this->typeMap();

        $dispatcher = new DirectDispatcher($typeMap);

        $subscriber = $this->createMock(DummySubscriber::class);

        $subscriber
            ->expects($this->once())
            ->method('notify')
            ->with($this->identicalTo($event))
            ->seal();

        $dispatcher->registerSubscriber($subscriber);

        $dispatcher->dispatch($event);
    }

    public function testDispatchesEventOfThisProcessToSubscriberForEventsOfThisProcess(): void
    {
        $event = new Started($this->telemetryInfo((int) getmypid()));

        $dispatcher = new DirectDispatcher($this->typeMapForTestRunnerStarted());

        $subscriber = $this->createMock(StartedSubscriber::class);

        $subscriber
            ->expects($this->once())
            ->method('notify')
            ->with($this->identicalTo($event))
            ->seal();

        $dispatcher->registerSubscriberForEventsOfThisProcess($subscriber);

        $dispatcher->dispatch($event);
    }

    public function testDoesNotDispatchEventOfAnotherProcessToSubscriberForEventsOfThisProcess(): void
    {
        $event = new Started($this->telemetryInfo((int) getmypid() + 1));

        $dispatcher = new DirectDispatcher($this->typeMapForTestRunnerStarted());

        $subscriber = $this->createMock(StartedSubscriber::class);

        $subscriber
            ->expects($this->never())
            ->method('notify')
            ->seal();

        $dispatcher->registerSubscriberForEventsOfThisProcess($subscriber);

        $dispatcher->dispatch($event);
    }

    public function testDispatchesEventOfAnotherProcessToSubscriber(): void
    {
        $event = new Started($this->telemetryInfo((int) getmypid() + 1));

        $dispatcher = new DirectDispatcher($this->typeMapForTestRunnerStarted());

        $subscriber = $this->createMock(StartedSubscriber::class);

        $subscriber
            ->expects($this->once())
            ->method('notify')
            ->with($this->identicalTo($event))
            ->seal();

        $dispatcher->registerSubscriber($subscriber);

        $dispatcher->dispatch($event);
    }

    public function testRegisterForEventsOfThisProcessRejectsUnknownSubscriber(): void
    {
        $subscriber = $this->createStub(Subscriber::class);

        $dispatcher = new DirectDispatcher(new TypeMap);

        $this->expectException(RuntimeException::class);

        $dispatcher->registerSubscriberForEventsOfThisProcess($subscriber);
    }

    public function testDispatchesEventToTracers(): void
    {
        $event   = new DummyEvent;
        $typeMap = $this->typeMap();

        $dispatcher = new DirectDispatcher($typeMap);

        $tracer = $this->createMock(Tracer::class);

        $tracer
            ->expects($this->once())
            ->method('trace')
            ->with($this->identicalTo($event))
            ->seal();

        $dispatcher->registerTracer($tracer);

        $dispatcher->dispatch($event);
    }

    public function testRegisterRejectsUnknownSubscriber(): void
    {
        $subscriber = $this->createStub(Subscriber::class);

        $dispatcher = new DirectDispatcher(new TypeMap);

        $this->expectException(RuntimeException::class);

        $dispatcher->registerSubscriber($subscriber);
    }

    public function testDispatchRejectsUnknownEventType(): void
    {
        $event = new DummyEvent;

        $dispatcher = new DirectDispatcher(new TypeMap);

        $this->expectException(RuntimeException::class);

        $dispatcher->dispatch($event);
    }

    public function testRequiresOnlyEventsForWhichSubscriberIsRegistered(): void
    {
        $dispatcher = new DirectDispatcher($this->typeMap());

        $this->assertFalse($dispatcher->requires(DummyEvent::class));

        $dispatcher->registerSubscriber($this->createStub(DummySubscriber::class));

        $this->assertTrue($dispatcher->requires(DummyEvent::class));
        $this->assertFalse($dispatcher->requires(Started::class));
    }

    public function testRequiresEveryEventWhenTracerIsRegistered(): void
    {
        $dispatcher = new DirectDispatcher($this->typeMap());

        $dispatcher->registerTracer($this->createStub(Tracer::class));

        $this->assertTrue($dispatcher->requires(DummyEvent::class));
        $this->assertTrue($dispatcher->requires(Started::class));
    }

    public function testRequiresOnlyEventsFromChildProcessesThatRegisteredSubscriberReceives(): void
    {
        $typeMap = $this->typeMap();

        $typeMap->addMapping(StartedSubscriber::class, Started::class);

        $dispatcher = new DirectDispatcher($typeMap);

        $this->assertSame([], $dispatcher->eventsRequiredFromChildProcesses());

        $dispatcher->registerSubscriberForEventsOfThisProcess($this->createStub(StartedSubscriber::class));

        $this->assertSame([], $dispatcher->eventsRequiredFromChildProcesses());

        $dispatcher->registerSubscriber($this->createStub(DummySubscriber::class));

        $this->assertSame([DummyEvent::class], $dispatcher->eventsRequiredFromChildProcesses());

        $dispatcher->registerSubscriber($this->createStub(StartedSubscriber::class));

        $this->assertSame([Started::class, DummyEvent::class], $dispatcher->eventsRequiredFromChildProcesses());
    }

    public function testRequiresEveryEventFromChildProcessesWhenTracerIsRegistered(): void
    {
        $dispatcher = new DirectDispatcher($this->typeMap());

        $dispatcher->registerTracer($this->createStub(Tracer::class));

        $this->assertNull($dispatcher->eventsRequiredFromChildProcesses());
    }

    public function testRequiresTelemetryOfSkippedEventsWhenSubscriberOfThirdPartyIsRegistered(): void
    {
        $typeMap = new TypeMap;

        $typeMap->addMapping(DeprecationTriggeredSubscriber::class, DeprecationTriggered::class);
        $typeMap->addMapping(StartedSubscriber::class, Started::class);

        $dispatcher = new DirectDispatcher($typeMap);

        $this->assertFalse($dispatcher->requiresTelemetryOfSkippedEvents());

        $dispatcher->registerSubscriber(new TestTriggeredDeprecationSubscriber(DeprecationCollector::collector()));

        $this->assertFalse($dispatcher->requiresTelemetryOfSkippedEvents());

        $dispatcher->registerSubscriber(
            new class implements StartedSubscriber
            {
                public function notify(Started $event): void
                {
                }
            },
        );

        $this->assertTrue($dispatcher->requiresTelemetryOfSkippedEvents());
    }

    private function typeMap(): TypeMap
    {
        $typeMap = new TypeMap;

        $typeMap->addMapping(DummySubscriber::class, DummyEvent::class);

        return $typeMap;
    }

    private function typeMapForTestRunnerStarted(): TypeMap
    {
        $typeMap = new TypeMap;

        $typeMap->addMapping(StartedSubscriber::class, Started::class);

        return $typeMap;
    }

    /**
     * @param non-negative-int $processId
     */
    private function telemetryInfo(int $processId): Info
    {
        $snapshot = new Snapshot(0, 0, 0, gc_status(), 0, 0);

        return new Info($snapshot, $snapshot, $snapshot, $processId);
    }
}
