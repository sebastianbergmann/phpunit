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

final readonly class Ratio
{
    private int $numerator;
    private int $denominator;

    public function __construct(int $numerator, int $denominator)
    {
        $this->numerator   = $numerator;
        $this->denominator = $denominator;
    }

    public function asFloat(): float
    {
        return $this->numerator / $this->denominator;
    }

    public function asString(): string
    {
        return $this->numerator . '/' . $this->denominator;
    }
}
