<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util;

use function fclose;
use function fopen;
use function iterator_to_array;
use ArrayObject;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\DeepClone\ArrayObjectWithProperty;
use PHPUnit\TestFixture\DeepClone\ChildClassWithPrivatePropertyOfSameName;
use PHPUnit\TestFixture\DeepClone\ClassThatCannotBeCloned;
use PHPUnit\TestFixture\DeepClone\ClassThatReferencesItself;
use PHPUnit\TestFixture\DeepClone\ClassWithArrayProperty;
use PHPUnit\TestFixture\DeepClone\ClassWithCloneMethod;
use PHPUnit\TestFixture\DeepClone\ClassWithHookedProperties;
use PHPUnit\TestFixture\DeepClone\ClassWithPublicProtectedAndPrivateProperties;
use PHPUnit\TestFixture\DeepClone\ClassWithReadonlyProperty;
use PHPUnit\TestFixture\DeepClone\ClassWithStaticProperty;
use PHPUnit\TestFixture\DeepClone\ClassWithUninitializedProperty;
use PHPUnit\TestFixture\Enumeration;
use ReflectionProperty;
use SplDoublyLinkedList;
use SplQueue;
use SplStack;
use stdClass;

#[CoversClass(DeepCloner::class)]
#[CoversClass(ObjectIsNotCloneableException::class)]
#[Small]
final class DeepClonerTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{mixed}>
     */
    public static function valueThatIsNotClonedProvider(): array
    {
        return [
            'null'             => [null],
            'boolean'          => [true],
            'integer'          => [1],
            'float'            => [1.5],
            'string'           => ['string'],
            'enumeration case' => [Enumeration::Test],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{SplDoublyLinkedList<stdClass>}>
     */
    public static function doublyLinkedListProvider(): array
    {
        return [
            'SplDoublyLinkedList' => [new SplDoublyLinkedList],
            'SplQueue'            => [new SplQueue],
            'SplStack'            => [new SplStack],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{object}>
     */
    public static function objectWithStateThatIsManagedByPhpProvider(): array
    {
        return [
            'DateTimeImmutable' => [new DateTimeImmutable('2026-12-13 12:00:00 UTC')],
            'DateInterval'      => [new DateInterval('P1D')],
            'DatePeriod'        => [
                new DatePeriod(
                    new DateTimeImmutable('2026-12-13 12:00:00 UTC'),
                    new DateInterval('P1D'),
                    3,
                ),
            ],
        ];
    }

    #[DataProvider('valueThatIsNotClonedProvider')]
    public function testReturnsValueThatIsNeitherArrayNorCloneableObjectAsIs(mixed $value): void
    {
        $this->assertSame($value, DeepCloner::clone($value));
    }

    public function testReturnsResourceAsIs(): void
    {
        $resource = fopen('php://memory', 'r');

        $this->assertIsResource($resource);

        try {
            $this->assertSame($resource, DeepCloner::clone($resource));
        } finally {
            fclose($resource);
        }
    }

    public function testClonesObject(): void
    {
        $object        = new stdClass;
        $object->value = 'value';

        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object, $clone);
        $this->assertEquals($object, $clone);
    }

    public function testClonesObjectsInArray(): void
    {
        $first         = new stdClass;
        $first->value  = 'first';
        $second        = new stdClass;
        $second->value = 'second';

        $array = ['key' => $first, 'nested' => [1 => $second, 2 => 'string']];

        $clone = DeepCloner::clone($array);

        $this->assertEquals($array, $clone);
        $this->assertNotSame($first, $clone['key']);
        $this->assertNotSame($second, $clone['nested'][1]);
    }

    public function testDoesNotChangeArrayThatHasElementThatIsReference(): void
    {
        $object    = new stdClass;
        $reference = $object;
        $array     = [&$reference];

        $clone = DeepCloner::clone($array);

        $this->assertSame($object, $reference);
        $this->assertSame($object, $array[0]);
        $this->assertNotSame($object, $clone[0]);
        $this->assertEquals($object, $clone[0]);
    }

    public function testClonesObjectsInPublicProtectedAndPrivateProperties(): void
    {
        $object = new ClassWithPublicProtectedAndPrivateProperties(new stdClass, new stdClass, new stdClass);

        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object, $clone);
        $this->assertEquals($object, $clone);
        $this->assertNotSame($object->public, $clone->public);
        $this->assertNotSame($object->protectedProperty(), $clone->protectedProperty());
        $this->assertNotSame($object->privateProperty(), $clone->privateProperty());
    }

    public function testClonesObjectInDynamicProperty(): void
    {
        $object           = new stdClass;
        $object->property = new stdClass;

        $clone = DeepCloner::clone($object);

        $this->assertEquals($object, $clone);
        $this->assertNotSame($object->property, $clone->property);
    }

    public function testClonesObjectInArrayInProperty(): void
    {
        $element          = new stdClass;
        $object           = new ClassWithArrayProperty;
        $object->property = ['key' => $element];

        $clone = DeepCloner::clone($object);

        $this->assertEquals($object, $clone);
        $this->assertSame($element, $object->property['key']);
        $this->assertNotSame($element, $clone->property['key']);
    }

    public function testClonesObjectInPrivatePropertyOfParentClassThatHasSameNameAsPropertyOfChildClass(): void
    {
        $object = new ChildClassWithPrivatePropertyOfSameName(new stdClass, new stdClass);

        $clone = DeepCloner::clone($object);

        $this->assertEquals($object, $clone);
        $this->assertNotSame($object->propertyOfParentClass(), $clone->propertyOfParentClass());
        $this->assertNotSame($object->propertyOfChildClass(), $clone->propertyOfChildClass());
        $this->assertNotSame($clone->propertyOfParentClass(), $clone->propertyOfChildClass());
    }

    public function testClonesObjectThatIsReferencedMoreThanOnceOnlyOnce(): void
    {
        $object = new stdClass;

        $clone = DeepCloner::clone([$object, [$object], new ArrayObject([$object]), $object]);

        $this->assertNotSame($object, $clone[0]);
        $this->assertSame($clone[0], $clone[1][0]);
        $this->assertSame($clone[0], $clone[2][0]);
        $this->assertSame($clone[0], $clone[3]);
    }

    public function testClonesObjectsThatReferenceEachOther(): void
    {
        $first             = new ClassThatReferencesItself;
        $second            = new ClassThatReferencesItself;
        $first->reference  = $second;
        $second->reference = $first;

        $clone = DeepCloner::clone($first);

        $this->assertNotSame($first, $clone);
        $this->assertNotNull($clone->reference);
        $this->assertNotSame($second, $clone->reference);
        $this->assertSame($clone, $clone->reference->reference);
        $this->assertSame($second, $first->reference);
        $this->assertSame($first, $second->reference);
    }

    public function testInvokesCloneMethodOnce(): void
    {
        $object = new ClassWithCloneMethod(new stdClass);

        $clone = DeepCloner::clone($object);

        $this->assertSame(0, $object->numberOfTimesCloneMethodWasCalled);
        $this->assertSame(1, $clone->numberOfTimesCloneMethodWasCalled);
        $this->assertNotSame($object->property, $clone->property);
    }

    public function testDoesNotCloneObjectInReadonlyProperty(): void
    {
        $object = new ClassWithReadonlyProperty(new stdClass);

        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object, $clone);
        $this->assertSame($object->property, $clone->property);
    }

    public function testDoesNotCloneObjectInStaticProperty(): void
    {
        $object = new stdClass;

        ClassWithStaticProperty::$property = $object;

        try {
            $clone = DeepCloner::clone(new ClassWithStaticProperty);

            $this->assertSame($object, $clone::$property);
        } finally {
            ClassWithStaticProperty::$property = null;
        }
    }

    public function testLeavesUninitializedPropertyUninitialized(): void
    {
        $clone = DeepCloner::clone(new ClassWithUninitializedProperty);

        $this->assertFalse((new ReflectionProperty($clone, 'property'))->isInitialized($clone));
    }

    #[RequiresPhp('^8.4')]
    public function testClonesObjectInHookedPropertyWithoutInvokingHooks(): void
    {
        $object = new ClassWithHookedProperties(new stdClass);

        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object->backed, $clone->backed);
        $this->assertEquals($object->backed, $clone->backed);
        $this->assertSame(1, $clone->numberOfTimesSetHookWasCalled);
        $this->assertSame(1, $clone->virtual);
    }

    public function testClonesElementsOfArrayObject(): void
    {
        $element = new stdClass;
        $object  = new ArrayObject(['key' => $element, 'nested' => [$element]], ArrayObject::ARRAY_AS_PROPS);

        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object, $clone);
        $this->assertEquals($object, $clone);
        $this->assertSame(ArrayObject::ARRAY_AS_PROPS, $clone->getFlags());
        $this->assertSame($element, $object['key']);
        $this->assertNotSame($element, $clone['key']);

        $nested = $clone['nested'];

        $this->assertIsArray($nested);
        $this->assertSame($clone['key'], $nested[0]);
    }

    public function testClonesObjectInPropertyOfClassThatExtendsArrayObject(): void
    {
        $object           = new ArrayObjectWithProperty([new stdClass]);
        $object->property = new stdClass;

        $clone = DeepCloner::clone($object);

        $this->assertEquals($object, $clone);
        $this->assertNotSame($object[0], $clone[0]);
        $this->assertNotSame($object->property, $clone->property);
    }

    /**
     * @param SplDoublyLinkedList<stdClass> $list
     */
    #[DataProvider('doublyLinkedListProvider')]
    public function testClonesElementsOfDoublyLinkedList(SplDoublyLinkedList $list): void
    {
        $first         = new stdClass;
        $first->value  = 'first';
        $second        = new stdClass;
        $second->value = 'second';

        $list->push($first);
        $list->push($second);

        $elements = iterator_to_array($list, false);

        $clone = DeepCloner::clone($list);

        $this->assertNotSame($list, $clone);
        $this->assertSame($list::class, $clone::class);
        $this->assertSame($elements, iterator_to_array($list, false));

        $elementsOfClone = iterator_to_array($clone, false);

        $this->assertEquals($elements, $elementsOfClone);
        $this->assertNotSame($elements[0], $elementsOfClone[0]);
        $this->assertNotSame($elements[1], $elementsOfClone[1]);
    }

    #[DataProvider('objectWithStateThatIsManagedByPhpProvider')]
    public function testClonesObjectWithStateThatIsManagedByPhp(object $object): void
    {
        $clone = DeepCloner::clone($object);

        $this->assertNotSame($object, $clone);
        $this->assertEquals($object, $clone);
    }

    public function testRejectsObjectThatIsNotCloneable(): void
    {
        $this->expectException(ObjectIsNotCloneableException::class);
        $this->expectExceptionMessage('Object of class ' . ClassThatCannotBeCloned::class . ' is not cloneable');

        DeepCloner::clone(new ClassThatCannotBeCloned);
    }

    public function testRejectsObjectThatReferencesObjectThatIsNotCloneable(): void
    {
        $object           = new stdClass;
        $object->property = [new ClassThatCannotBeCloned];

        $this->expectException(ObjectIsNotCloneableException::class);
        $this->expectExceptionMessage('Object of class ' . ClassThatCannotBeCloned::class . ' is not cloneable');

        DeepCloner::clone($object);
    }
}
