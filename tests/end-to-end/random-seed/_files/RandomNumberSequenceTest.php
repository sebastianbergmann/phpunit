<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\RandomSeed;

use const PHP_EOL;
use function mt_rand;
use PHPUnit\Framework\TestCase;

/**
 * Does not print which test gets a random number, so that what is printed does
 * not depend on the order of the tests.
 */
final class RandomNumberSequenceTest extends TestCase
{
    public function testOne(): void
    {
        print mt_rand() . PHP_EOL;

        $this->assertTrue(true);
    }

    public function testTwo(): void
    {
        print mt_rand() . PHP_EOL;

        $this->assertTrue(true);
    }

    public function testThree(): void
    {
        print mt_rand() . PHP_EOL;

        $this->assertTrue(true);
    }
}
