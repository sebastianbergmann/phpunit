<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json;

use function intdiv;
use PHPUnit\Framework\TestCase;

final class PhpErrorInTestAndInSetUpTest extends TestCase
{
    protected function setUp(): void
    {
        if ($this->name() === 'testThatIsNotReachedBecauseSetUpRaisesAnError') {
            intdiv(1, 0);
        }
    }

    public function testThatRaisesAnError(): void
    {
        $this->assertSame(0, intdiv(1, 0));
    }

    public function testThatIsNotReachedBecauseSetUpRaisesAnError(): void
    {
        $this->assertTrue(true);
    }
}
