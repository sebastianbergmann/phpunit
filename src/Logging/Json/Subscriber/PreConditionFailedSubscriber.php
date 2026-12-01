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

use PHPUnit\Event\Test\PreConditionFailed;
use PHPUnit\Event\Test\PreConditionFailedSubscriber as PreConditionFailedSubscriberInterface;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class PreConditionFailedSubscriber extends Subscriber implements PreConditionFailedSubscriberInterface
{
    public function notify(PreConditionFailed $event): void
    {
        $this->logger()->hookMethodForTestFailedOrErrored('pre-condition', $event);
    }
}
