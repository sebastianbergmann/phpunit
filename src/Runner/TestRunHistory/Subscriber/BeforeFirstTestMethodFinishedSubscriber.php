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

use PHPUnit\Event\Test\BeforeFirstTestMethodFinished;
use PHPUnit\Event\Test\BeforeFirstTestMethodFinishedSubscriber as BeforeFirstTestMethodFinishedSubscriberInterface;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class BeforeFirstTestMethodFinishedSubscriber extends Subscriber implements BeforeFirstTestMethodFinishedSubscriberInterface
{
    public function notify(BeforeFirstTestMethodFinished $event): void
    {
        $this->handler()->beforeFirstTestMethodFinished($event);
    }
}
