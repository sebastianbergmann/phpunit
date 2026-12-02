<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Timeout;

use function sleep;
use PHPUnit\Framework\TestCase;

final class SlowBeforeFirstTestMethodTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        sleep(2);
    }

    public function testOne(): void
    {
        $this->assertTrue(true);
    }
}
