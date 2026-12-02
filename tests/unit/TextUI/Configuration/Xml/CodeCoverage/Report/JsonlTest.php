<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\XmlConfiguration\CodeCoverage\Report;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\Configuration\Directory;

#[CoversClass(Jsonl::class)]
#[Small]
#[Group('textui')]
#[Group('textui/configuration')]
#[Group('textui/configuration/xml')]
final class JsonlTest extends TestCase
{
    public function testHasTarget(): void
    {
        $target = new Directory('/path/to/jsonl-coverage');

        $this->assertSame($target, new Jsonl($target, false)->target());
    }

    public function testCanBeLimitedToWhatIsNotCovered(): void
    {
        $this->assertTrue(new Jsonl(new Directory('/path/to/jsonl-coverage'), true)->gapsOnly());
    }

    public function testIsNotLimitedToWhatIsNotCoveredByDefault(): void
    {
        $this->assertFalse(new Jsonl(new Directory('/path/to/jsonl-coverage'), false)->gapsOnly());
    }
}
