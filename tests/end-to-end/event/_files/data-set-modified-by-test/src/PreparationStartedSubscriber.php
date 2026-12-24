<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event\DataSetModifiedByTest;

use const PHP_EOL;
use function assert;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber as PreparationStartedSubscriberInterface;

final readonly class PreparationStartedSubscriber implements PreparationStartedSubscriberInterface
{
    public function notify(PreparationStarted $event): void
    {
        $test = $event->test();

        assert($test instanceof TestMethod);

        print 'PreparationStarted: ' . $test->testData()->dataFromDataProvider()->data() . PHP_EOL;
    }
}
