<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output;

use function str_repeat;
use function strlen;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(DetailsLimit::class)]
#[Small]
#[Group('textui')]
#[Group('textui/output')]
final class DetailsLimitTest extends TestCase
{
    public function testHasNumberOfCharacters(): void
    {
        $this->assertSame(10, new DetailsLimit(10)->numberOfCharacters());
    }

    public function testDoesNotChangeTextThatIsNotLongerThanTheLimit(): void
    {
        $limit = new DetailsLimit(10);

        $this->assertSame('', $limit->text(''));
        $this->assertSame('0123456789', $limit->text('0123456789'));
        $this->assertSame(0, $limit->numberOfCharactersLeftOutOf(''));
        $this->assertSame(0, $limit->numberOfCharactersLeftOutOf('0123456789'));
    }

    public function testReturnsBeginningOfTextThatIsLongerThanTheLimit(): void
    {
        $limit = new DetailsLimit(10);

        $this->assertSame('0123456789', $limit->text('0123456789abc'));
        $this->assertSame(3, $limit->numberOfCharactersLeftOutOf('0123456789abc'));
    }

    public function testCountsCharactersAndNotBytes(): void
    {
        $limit = new DetailsLimit(3);

        $this->assertSame('äöü', $limit->text('äöü'));
        $this->assertSame(0, $limit->numberOfCharactersLeftOutOf('äöü'));

        $this->assertSame('äöü', $limit->text('äöüß€'));
        $this->assertSame(2, $limit->numberOfCharactersLeftOutOf('äöüß€'));
    }

    public function testLimitsTextThatIsNotValidUtf8(): void
    {
        $limit = new DetailsLimit(3);

        $this->assertSame(7, $limit->numberOfCharactersLeftOutOf(str_repeat("\xFF", 10)));
        $this->assertSame(3, strlen($limit->text(str_repeat("\xFF", 10))));
    }

    public function testReturnsAllLinesThatTogetherAreNotLongerThanTheLimit(): void
    {
        $limit = new DetailsLimit(11);
        $lines = ['one', 'two', 'six'];

        $this->assertSame($lines, $limit->lines($lines));
        $this->assertSame([], $limit->lines([]));
    }

    public function testCountsTheLineBreaksBetweenLines(): void
    {
        $limit = new DetailsLimit(10);
        $lines = ['one', 'two', 'six'];

        $this->assertSame(['one', 'two'], $limit->lines($lines));
    }

    public function testDoesNotCutALine(): void
    {
        $limit = new DetailsLimit(5);

        $this->assertSame(['one'], $limit->lines(['one', 'two', 'six']));
    }

    public function testAlwaysReturnsTheFirstLine(): void
    {
        $limit = new DetailsLimit(5);
        $lines = ['/path/to/project/tests/ExampleTest.php:10', '/path/to/project/src/Example.php:20'];

        $this->assertSame(['/path/to/project/tests/ExampleTest.php:10'], $limit->lines($lines));
    }
}
