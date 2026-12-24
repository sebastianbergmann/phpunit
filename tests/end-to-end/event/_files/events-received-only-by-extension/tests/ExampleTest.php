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

use Countable;
use PHPUnit\Framework\TestCase;

final class ExampleTest extends TestCase
{
    private ?Countable $countable = null;

    protected function setUp(): void
    {
        $this->countable = $this->createStub(Countable::class);
    }

    protected function tearDown(): void
    {
        $this->countable = null;
    }

    public function testOne(): void
    {
        $this->assertCount(0, $this->countable);
    }

    public function testTwo(): void
    {
        $this->assertCount(0, $this->countable);
    }
}
