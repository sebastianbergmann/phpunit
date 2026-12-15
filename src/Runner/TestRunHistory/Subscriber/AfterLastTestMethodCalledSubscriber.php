<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestRunHistory;

use PHPUnit\Event\Test\AfterLastTestMethodCalled;
use PHPUnit\Event\Test\AfterLastTestMethodCalledSubscriber as AfterLastTestMethodCalledSubscriberInterface;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class AfterLastTestMethodCalledSubscriber extends Subscriber implements AfterLastTestMethodCalledSubscriberInterface
{
    public function notify(AfterLastTestMethodCalled $event): void
    {
        $this->handler()->afterLastTestMethodCalled($event);
    }
}
