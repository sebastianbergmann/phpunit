<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Logging\Json;

use PHPUnit\Event\Test\AfterTestMethodErrored;
use PHPUnit\Event\Test\AfterTestMethodErroredSubscriber as AfterTestMethodErroredSubscriberInterface;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class AfterTestMethodErroredSubscriber extends Subscriber implements AfterTestMethodErroredSubscriberInterface
{
    public function notify(AfterTestMethodErrored $event): void
    {
        $this->logger()->hookMethodForTestFailedOrErrored('after-test-method', $event);
    }
}
