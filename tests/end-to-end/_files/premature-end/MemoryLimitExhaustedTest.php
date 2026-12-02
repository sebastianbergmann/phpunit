<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\PrematureEnd;

use function ini_set;
use function memory_get_usage;
use function str_repeat;
use PHPUnit\Framework\TestCase;

final class MemoryLimitExhaustedTest extends TestCase
{
    public function testThatPasses(): void
    {
        $this->assertTrue(true);
    }

    public function testThatExhaustsTheMemoryLimit(): void
    {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 4 * 1024 * 1024));

        $data = [];

        // small pieces, so that almost no memory is left when the limit is exhausted
        while (true) {
            $data[] = str_repeat('x', 1024);
        }
    }
}
