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
use PHPUnit\Framework\Attributes\DependsUsingShallowClone;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DependsUsingShallowCloneTest extends TestCase
{
    public function testOne(): stdClass
    {
        $object        = new stdClass;
        $object->value = 'original';
        $object->child = new stdClass;

        $object->child->value = 'original';

        $this->assertSame('original', $object->value);

        return $object;
    }

    #[DependsUsingShallowClone('testOne')]
    public function testTwo(stdClass $object): void
    {
        $this->assertSame('original', $object->value);

        $object->value        = 'changed';
        $object->child->value = 'changed';
    }

    #[Depends('testOne')]
    #[Depends('testTwo')]
    public function testThree(stdClass $object): void
    {
        $this->assertSame('original', $object->value);
        $this->assertSame('changed', $object->child->value);
    }

    /**
     * @return array{key: string}
     */
    public function testFour(): array
    {
        $array = ['key' => 'value'];

        $this->assertSame('value', $array['key']);

        return $array;
    }

    /**
     * @param array{key: string} $array
     */
    #[DependsUsingShallowClone('testFour')]
    public function testFive(array $array): void
    {
        $this->assertSame(['key' => 'value'], $array);
    }
}
