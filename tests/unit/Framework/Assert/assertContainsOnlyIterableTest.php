<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Framework;

use function PHPStan\Testing\assertType;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversMethod(Assert::class, 'assertContainsOnlyIterable')]
#[TestDox('assertContainsOnlyIterable()')]
#[Small]
#[Group('framework')]
#[Group('framework/assertions')]
final class assertContainsOnlyIterableTest extends TestCase
{
    /**
     * @return non-empty-list<array{0: iterable<mixed>}>
     */
    public static function successProvider(): array
    {
        return [
            [[[]]],
        ];
    }

    /**
     * @return non-empty-list<array{0: iterable<mixed>}>
     */
    public static function failureProvider(): array
    {
        return [
            [[null]],
        ];
    }

    #[DataProvider('successProvider')]
    public function testSucceedsWhenConstraintEvaluatesToTrue(iterable $haystack): void
    {
        $this->assertContainsOnlyIterable($haystack);
        assertType('iterable<iterable>', $haystack);
    }

    #[DataProvider('failureProvider')]
    public function testFailsWhenConstraintEvaluatesToFalse(iterable $haystack): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertContainsOnlyIterable($haystack);
    }
}
