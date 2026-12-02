<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PropertyBasedTesting;

use function hrtime;
use function usleep;
use PHPUnit\Framework\Attributes\Property;
use PHPUnit\Framework\TestCase;
use Throwable;

final class ExampleThatDoesNotLetItselfBeAbortedTest extends TestCase
{
    #[Property(10)]
    public function testDoesNotLetItselfBeAborted(int $value): void
    {
        $end = hrtime(true) + 10_000_000_000;

        while (hrtime(true) < $end) {
            try {
                usleep(1000);
            } catch (Throwable) {
            }
        }

        $this->assertTrue(true);
    }
}
