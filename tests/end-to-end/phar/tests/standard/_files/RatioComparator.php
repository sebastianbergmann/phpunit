<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Phar;

use function abs;
use function assert;
use SebastianBergmann\Comparator\Comparator;
use SebastianBergmann\Comparator\ComparisonFailure;

final class RatioComparator extends Comparator
{
    public function accepts(mixed $expected, mixed $actual): bool
    {
        return $expected instanceof Ratio && $actual instanceof Ratio;
    }

    public function assertEquals(mixed $expected, mixed $actual, float $delta = 0.0, bool $canonicalize = false, bool $ignoreCase = false): void
    {
        assert($expected instanceof Ratio);
        assert($actual instanceof Ratio);

        if (abs($expected->asFloat() - $actual->asFloat()) <= $delta) {
            return;
        }

        throw new ComparisonFailure(
            $expected,
            $actual,
            $expected->asString(),
            $actual->asString(),
            'Failed asserting that two ratios are equal.',
        );
    }
}
