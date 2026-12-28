<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DataProvider;

use LogicException;
use PHPUnit\Framework\Assert;
use RuntimeException;

final class ThrowingHelper
{
    public static function throwException(): never
    {
        throw new RuntimeException('message from helper');
    }

    public static function throwExceptionWithPrevious(): never
    {
        $previous = new LogicException('message from previous');

        throw new RuntimeException('message from helper', 0, $previous);
    }

    public static function failAssertion(): never
    {
        Assert::fail('message from assertion');
    }
}
