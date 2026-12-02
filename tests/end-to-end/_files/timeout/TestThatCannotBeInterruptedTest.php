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

use const SIG_BLOCK;
use const SIGALRM;
use function hrtime;
use function pcntl_sigprocmask;
use PHPUnit\Framework\TestCase;

final class TestThatCannotBeInterruptedTest extends TestCase
{
    public function testOne(): void
    {
        pcntl_sigprocmask(SIG_BLOCK, [SIGALRM]);

        $end = hrtime(true) + 15_000_000_000;

        while (hrtime(true) < $end) {
        }

        $this->assertTrue(true);
    }
}
