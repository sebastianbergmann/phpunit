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

use function array_key_exists;
use function dirname;
use function getmypid;
use function sprintf;
use function str_starts_with;
use ReflectionClass;
use Throwable;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final class DirectDispatcher implements SubscribableDispatcher
{
    private readonly TypeMap $typeMap;

    /**
     * @var array<class-string, list<array{subscriber: Subscriber, eventsOfThisProcessOnly: bool}>>
     */
    private array $subscribers = [];

    /**
     * @var list<Tracer\Tracer>
     */
    private array $tracers                    = [];
    private bool $hasSubscriberOfThirdParties = false;

    public function __construct(TypeMap $map)
    {
        $this->typeMap = $map;
    }

    public function registerTracer(Tracer\Tracer $tracer): void
    {
        $this->tracers[] = $tracer;
    }

    /**
     * @throws MapError
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscriber(Subscriber $subscriber): void
    {
        $this->register($subscriber, false);
    }

    /**
     * @throws MapError
     * @throws UnknownSubscriberTypeException
     */
    public function registerSubscriberForEventsOfThisProcess(Subscriber $subscriber): void
    {
        $this->register($subscriber, true);
    }

    /**
     * @throws Throwable
     * @throws UnknownEventTypeException
     */
    public function dispatch(Event $event): void
    {
        $eventClassName = $event::class;

        if (!$this->typeMap->isKnownEventType($event)) {
            throw new UnknownEventTypeException(
                sprintf(
                    'Unknown event type "%s"',
                    $eventClassName,
                ),
            );
        }

        foreach ($this->tracers as $tracer) {
            try {
                $tracer->trace($event);
                // @codeCoverageIgnoreStart
            } catch (Throwable $t) {
                $this->handleThrowable($t);
            }
            // @codeCoverageIgnoreEnd
        }

        if (!array_key_exists($eventClassName, $this->subscribers)) {
            return;
        }

        foreach ($this->subscribers[$eventClassName] as $registration) {
            if ($registration['eventsOfThisProcessOnly'] &&
                $event->telemetryInfo()->processId() !== $this->processId()) {
                continue;
            }

            try {
                /** @phpstan-ignore method.notFound */
                $registration['subscriber']->notify($event);
            } catch (Throwable $t) {
                $this->handleThrowable($t);
            }
        }
    }

    public function requires(string $eventClassName): bool
    {
        if ($this->tracers !== []) {
            return true;
        }

        return array_key_exists($eventClassName, $this->subscribers);
    }

    /**
     * @return ?list<class-string>
     */
    public function eventsRequiredFromChildProcesses(): ?array
    {
        if ($this->tracers !== []) {
            return null;
        }

        $events = [];

        foreach ($this->subscribers as $eventClassName => $registrations) {
            foreach ($registrations as $registration) {
                if (!$registration['eventsOfThisProcessOnly']) {
                    $events[] = $eventClassName;

                    break;
                }
            }
        }

        return $events;
    }

    /**
     * PHPUnit's own subscribers do not read what an event reports as being
     * since the previous event, but those of third parties may do so.
     */
    public function requiresTelemetryOfSkippedEvents(): bool
    {
        return $this->hasSubscriberOfThirdParties;
    }

    /**
     * @throws Throwable
     */
    public function handleThrowable(Throwable $t): void
    {
        if ($this->isThrowableFromThirdPartySubscriber($t)) {
            Facade::emitter()->testRunnerTriggeredPhpunitWarning(
                sprintf(
                    "Exception in third-party event subscriber: %s\n%s",
                    $t->getMessage(),
                    $t->getTraceAsString(),
                ),
            );

            return;
        }

        // @codeCoverageIgnoreStart
        throw $t;
        // @codeCoverageIgnoreEnd
    }

    /**
     * @throws MapError
     * @throws UnknownSubscriberTypeException
     */
    private function register(Subscriber $subscriber, bool $eventsOfThisProcessOnly): void
    {
        if (!$this->typeMap->isKnownSubscriberType($subscriber)) {
            throw new UnknownSubscriberTypeException(
                sprintf(
                    'Subscriber "%s" does not implement any known interface - did you forget to register it?',
                    $subscriber::class,
                ),
            );
        }

        $eventClassName = $this->typeMap->map($subscriber);

        // see Facade::initForIsolation()
        $this->typeMap->loadEventClasses([$eventClassName]);

        if (!array_key_exists($eventClassName, $this->subscribers)) {
            $this->subscribers[$eventClassName] = [];
        }

        $this->subscribers[$eventClassName][] = [
            'subscriber'              => $subscriber,
            'eventsOfThisProcessOnly' => $eventsOfThisProcessOnly,
        ];

        if ($this->isDeclaredByThirdParty((string) new ReflectionClass($subscriber)->getFileName())) {
            $this->hasSubscriberOfThirdParties = true;
        }
    }

    /**
     * The process ID as the emitter records it in the telemetry information
     * of an event (see DispatchingEmitter::telemetryInfo()).
     */
    private function processId(): int
    {
        $processId = getmypid();

        if ($processId === false || $processId < 0) {
            // @codeCoverageIgnoreStart
            $processId = 0;
            // @codeCoverageIgnoreEnd
        }

        return $processId;
    }

    private function isThrowableFromThirdPartySubscriber(Throwable $t): bool
    {
        return $this->isDeclaredByThirdParty($t->getFile());
    }

    private function isDeclaredByThirdParty(string $file): bool
    {
        return !str_starts_with($file, dirname(__DIR__, 2));
    }
}
