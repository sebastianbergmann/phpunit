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

use PHPUnit\Framework\TestCase;

final class ExitAfterOtherTestsTest extends TestCase
{
    public function testThatPasses(): void
    {
        $this->assertTrue(true);
    }

    public function testThatFails(): void
    {
        $this->assertTrue(false);
    }

    public function testThatEndsThePhpProcess(): void
    {
        print 'output';

        exit(0);
    }

    public function testThatIsNotRun(): void
    {
        $this->assertTrue(true);
    }
}
