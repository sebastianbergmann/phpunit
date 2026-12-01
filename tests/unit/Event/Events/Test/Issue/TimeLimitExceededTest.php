<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Event\Test;

use PHPUnit\Event\AbstractEventTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;

#[CoversClass(TimeLimitExceeded::class)]
#[Small]
#[Group('event-system')]
#[Group('event-system/events')]
final class TimeLimitExceededTest extends AbstractEventTestCase
{
    public function testConstructorSetsValues(): void
    {
        $telemetryInfo = $this->telemetryInfo();
        $test          = $this->testValueObject();

        $event = new TimeLimitExceeded(
            $telemetryInfo,
            $test,
            2,
        );

        $this->assertSame($telemetryInfo, $event->telemetryInfo());
        $this->assertSame($test, $event->test());
        $this->assertSame(2, $event->timeLimit());
    }

    public function testCanBeRepresentedAsString(): void
    {
        $event = new TimeLimitExceeded(
            $this->telemetryInfo(),
            $this->testValueObject(),
            2,
        );

        $this->assertSame('Test Exceeded Time Limit (FooTest::testBar, 2 seconds)', $event->asString());
    }

    public function testCanBeRepresentedAsStringForTimeLimitOfOneSecond(): void
    {
        $event = new TimeLimitExceeded(
            $this->telemetryInfo(),
            $this->testValueObject(),
            1,
        );

        $this->assertSame('Test Exceeded Time Limit (FooTest::testBar, 1 second)', $event->asString());
    }
}
