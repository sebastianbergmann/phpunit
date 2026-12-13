<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DependencyResolver;

use PHPUnit\Framework\TestCase;

final class ArrayProviderTest extends TestCase
{
    /**
     * @return array{key: string}
     */
    public function testReturnsArray(): array
    {
        return ['key' => 'value'];
    }
}
