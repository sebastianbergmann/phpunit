<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DetailsLimit;

use function str_repeat;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DetailsTest extends TestCase
{
    public function testFailsWithLongMessage(): void
    {
        $this->assertSame(str_repeat('a', 300), str_repeat('a', 299) . 'b');
    }

    public function testErrorsWithLongMessageAndLongStackTrace(): void
    {
        $this->recurse(10);
    }

    public function testPrintsLongOutput(): void
    {
        print str_repeat("0123456789012345678\n", 50);

        $this->assertTrue(true);
    }

    public function testFailsWithShortMessage(): void
    {
        $this->assertTrue(false);
    }

    public function testIsIncompleteWithLongMessage(): void
    {
        $this->markTestIncomplete(str_repeat('incomplete ', 20));
    }

    private function recurse(int $depth): void
    {
        if ($depth === 0) {
            throw new RuntimeException(str_repeat('message ', 50));
        }

        $this->recurse($depth - 1);
    }
}
