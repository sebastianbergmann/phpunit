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

use function spl_autoload_register;
use function spl_autoload_unregister;
use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\AnotherDummySubscriber;
use PHPUnit\TestFixture\DummyEvent;
use PHPUnit\TestFixture\DummySubscriber;
use PHPUnit\TestFixture\MockObject\AnInterface;
use PHPUnit\TestFixture\MockObject\FinalClass;

#[CoversClass(TypeMap::class)]
#[Small]
#[Group('event-system')]
final class TypeMapTest extends TestCase
{
    public function testMapsKnownSubscriberInterfaceToEventClass(): void
    {
        $subscriber     = $this->createStub(DummySubscriber::class);
        $subscriberType = DummySubscriber::class;
        $event          = new DummyEvent;
        $eventType      = DummyEvent::class;

        $map = new TypeMap;

        $this->assertFalse($map->isKnownSubscriberType($subscriber));
        $this->assertFalse($map->isKnownEventType($event));

        $map->addMapping($subscriberType, $eventType);

        $this->assertTrue($map->isKnownSubscriberType($subscriber));
        $this->assertTrue($map->isKnownEventType($event));

        $this->assertSame($eventType, $map->map($subscriber));
    }

    public function testMappingCanBeAddedWithoutValidation(): void
    {
        $map = new TypeMap;

        $map->addMappingWithoutValidation(DummySubscriber::class, DummyEvent::class);

        $this->assertTrue($map->isKnownSubscriberType($this->createStub(DummySubscriber::class)));
        $this->assertTrue($map->isKnownEventType(new DummyEvent));
        $this->assertSame(DummyEvent::class, $map->map($this->createStub(DummySubscriber::class)));
    }

    public function testAddingMappingWithoutValidationDoesNotLoadAnyClass(): void
    {
        $map = new TypeMap;

        $this->assertSame(
            [],
            $this->classesLoadedBy(
                static function () use ($map): void
                {
                    $map->addMappingWithoutValidation('OneSubscriber', 'OneEvent');
                },
            ),
        );
    }

    public function testLoadsOnlyTheGivenEventClasses(): void
    {
        $map = new TypeMap;

        $map->addMappingWithoutValidation('OneSubscriber', 'OneEvent');
        $map->addMappingWithoutValidation('AnotherSubscriber', 'AnotherEvent');

        $this->assertSame(
            ['AnotherEvent'],
            $this->classesLoadedBy(
                static function () use ($map): void
                {
                    $map->loadEventClasses(['AnotherEvent']);
                },
            ),
        );
    }

    public function testLoadsAllEventClassesWhenNoneAreGiven(): void
    {
        $map = new TypeMap;

        $map->addMappingWithoutValidation('OneSubscriber', 'OneEvent');
        $map->addMappingWithoutValidation('AnotherSubscriber', 'AnotherEvent');

        $this->assertSame(
            ['OneEvent', 'AnotherEvent'],
            $this->classesLoadedBy(
                static function () use ($map): void
                {
                    $map->loadEventClasses(null);
                },
            ),
        );
    }

    public function testCannotMapUnknownSubscriberInterface(): void
    {
        $subscriber = $this->createStub(DummySubscriber::class);

        $map = new TypeMap;

        $this->expectException(MapError::class);

        $map->map($subscriber);
    }

    public function testCannotAddMappingFromUnknownSubscriberInterface(): void
    {
        $subscriberType = 'DoesNotExist';
        $eventType      = DummyEvent::class;

        $map = new TypeMap;

        $this->expectException(UnknownSubscriberException::class);

        $map->addMapping($subscriberType, $eventType);
    }

    public function testCannotAddMappingFromInvalidSubscriberInterface(): void
    {
        $subscriberType = AnInterface::class;
        $eventType      = DummyEvent::class;

        $map = new TypeMap;

        $this->expectException(InvalidSubscriberException::class);

        $map->addMapping($subscriberType, $eventType);
    }

    public function testCannotAddMappingToUnknownEventClass(): void
    {
        $subscriberType = DummySubscriber::class;
        $eventType      = 'DoesNotExist';

        $map = new TypeMap;

        $this->expectException(UnknownEventException::class);

        $map->addMapping($subscriberType, $eventType);
    }

    public function testCannotAddMappingToInvalidEventClass(): void
    {
        $subscriberType = DummySubscriber::class;
        $eventType      = FinalClass::class;

        $map = new TypeMap;

        $this->expectException(InvalidEventException::class);

        $map->addMapping($subscriberType, $eventType);
    }

    public function testSubscriberInterfaceCanOnlyBeRegisteredOnce(): void
    {
        $subscriberType = DummySubscriber::class;
        $eventType      = DummyEvent::class;

        $map = new TypeMap;

        $map->addMapping($subscriberType, $eventType);

        $this->expectException(SubscriberTypeAlreadyRegisteredException::class);

        $map->addMapping($subscriberType, $eventType);
    }

    public function testEventClassCanOnlyBeRegisteredOnce(): void
    {
        $subscriberType        = DummySubscriber::class;
        $anotherSubscriberType = AnotherDummySubscriber::class;
        $eventType             = DummyEvent::class;

        $map = new TypeMap;

        $map->addMapping($subscriberType, $eventType);

        $this->expectException(EventAlreadyAssignedException::class);

        $map->addMapping($anotherSubscriberType, $eventType);
    }

    /**
     * @param Closure(): void $callback
     *
     * @return list<string>
     */
    private function classesLoadedBy(Closure $callback): array
    {
        $classes = [];

        $autoloader = static function (string $className) use (&$classes): void
        {
            $classes[] = $className;
        };

        spl_autoload_register($autoloader);

        try {
            $callback();
        } finally {
            spl_autoload_unregister($autoloader);
        }

        return $classes;
    }
}
