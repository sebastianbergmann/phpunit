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

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This interface is not covered by the backward compatibility promise for PHPUnit
 */
interface Dispatcher
{
    /**
     * @throws UnknownEventTypeException
     */
    public function dispatch(Event $event): void;

    /**
     * Whether something receives the events of the given class. An event that
     * nothing receives does not have to be created.
     *
     * @param class-string<Event> $eventClassName
     */
    public function requires(string $eventClassName): bool;

    /**
     * Whether something may read what an event reports as being since the
     * previous event, and the telemetry of an event that is not created has
     * to be measured nevertheless for these values to be correct.
     */
    public function requiresTelemetryOfSkippedEvents(): bool;
}
