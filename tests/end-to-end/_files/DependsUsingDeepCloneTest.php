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

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\DependsUsingDeepClone;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DependsUsingDeepCloneTest extends TestCase
{
    public function testOne(): stdClass
    {
        $object        = new stdClass;
        $object->child = new stdClass;

        $object->child->value = 'original';

        $this->assertSame('original', $object->child->value);

        return $object;
    }

    #[DependsUsingDeepClone('testOne')]
    public function testTwo(stdClass $object): void
    {
        $this->assertSame('original', $object->child->value);

        $object->child->value = 'changed';
    }

    #[Depends('testOne')]
    #[Depends('testTwo')]
    public function testThree(stdClass $object): void
    {
        $this->assertSame('original', $object->child->value);
    }
}
