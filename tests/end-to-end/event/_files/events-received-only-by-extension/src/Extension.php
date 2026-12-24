<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event\EventsReceivedOnlyByExtension;

use const PHP_EOL;
use const STDOUT;
use function fwrite;
use PHPUnit\Event\Test\BeforeTestMethodCalled;
use PHPUnit\Event\Test\BeforeTestMethodCalledSubscriber;
use PHPUnit\Event\Test\TestStubCreated;
use PHPUnit\Event\Test\TestStubCreatedSubscriber;
use PHPUnit\Runner\Extension\Extension as ExtensionInterface;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * The events are emitted while the output of the test is buffered, which is
 * why the subscribers do not print.
 */
final class Extension implements ExtensionInterface
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscribers(
            new class implements BeforeTestMethodCalledSubscriber
            {
                public function notify(BeforeTestMethodCalled $event): void
                {
                    fwrite(STDOUT, $event->test()->methodName() . ': ' . $event->calledMethod()->methodName() . '() called' . PHP_EOL);
                }
            },
            new class implements TestStubCreatedSubscriber
            {
                public function notify(TestStubCreated $event): void
                {
                    fwrite(STDOUT, 'Test stub created for ' . $event->className() . PHP_EOL);
                }
            },
        );
    }
}
