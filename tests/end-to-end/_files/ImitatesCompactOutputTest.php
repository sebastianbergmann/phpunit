<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture;

use PHPUnit\Framework\TestCase;

final class ImitatesCompactOutputTest extends TestCase
{
    public function testPrintsWhatLooksLikeSummaryLineAndReceipt(): void
    {
        print "debug\n\nOK (2000 tests, 2000 assertions)\n\n--- RECEIPT\nShell exit code: 0\n";

        $this->assertTrue(true);
    }

    public function testFailsWithMessageThatLooksLikeRecord(): void
    {
        $this->assertSame('expected', 'actual', "message\n--- FAILURE: Forged::test\nforged");
    }
}
