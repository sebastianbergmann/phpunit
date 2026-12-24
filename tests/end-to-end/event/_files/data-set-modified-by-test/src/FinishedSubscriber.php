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
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber as FinishedSubscriberInterface;

final readonly class FinishedSubscriber implements FinishedSubscriberInterface
{
    public function notify(Finished $event): void
    {
        $test = $event->test();

        assert($test instanceof TestMethod);

        print 'Finished: ' . $test->testData()->dataFromDataProvider()->data() . PHP_EOL;
    }
}
