<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Event;

use PHPUnit\Framework\Attributes\DependsUsingDeepClone;
use PHPUnit\Framework\Attributes\DependsUsingShallowClone;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned;
use PHPUnit\TestFixture\DeepClone\ClassWithCloneMethodThatThrowsException;
use stdClass;

final class DependencyInputCannotBeClonedTest extends TestCase
{
    public function testOne(): stdClass
    {
        $this->assertTrue(true);

        $object           = new stdClass;
        $object->property = new ClassThatCannotBeCloned;

        return $object;
    }

    #[DependsUsingDeepClone('testOne')]
    public function testTwo(stdClass $object): void
    {
        $this->assertTrue(true);
    }

    public function testThree(): ClassThatCannotBeCloned
    {
        $this->assertTrue(true);

        return new ClassThatCannotBeCloned;
    }

    #[DependsUsingShallowClone('testThree')]
    public function testFour(ClassThatCannotBeCloned $object): void
    {
        $this->assertTrue(true);
    }

    public function testFive(): ClassWithCloneMethodThatThrowsException
    {
        $this->assertTrue(true);

        return new ClassWithCloneMethodThatThrowsException;
    }

    #[DependsUsingShallowClone('testFive')]
    public function testSix(ClassWithCloneMethodThatThrowsException $object): void
    {
        $this->assertTrue(true);
    }

    #[DependsUsingDeepClone('testFive')]
    public function testSeven(ClassWithCloneMethodThatThrowsException $object): void
    {
        $this->assertTrue(true);
    }

    public function testEight(): void
    {
        $this->assertTrue(true);
    }
}
