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

use const PHP_VERSION_ID;
use function is_array;
use function is_object;
use ArrayObject;
use ReflectionObject;
use ReflectionProperty;
use SplDoublyLinkedList;
use SplObjectStorage;
use UnitEnum;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class DeepCloner
{
    /**
     * Creates a copy of a value in which every array and every object that can
     * be reached through array elements and object properties is a copy, too.
     *
     * An object that is referenced more than once is cloned only once.
     *
     * Enumeration cases are not cloned, and neither are the values of readonly
     * properties. Properties that are declared by a class that is built into
     * PHP or provided by an extension are left as "clone" left them. Of the
     * state that such a class keeps outside of properties, only the elements
     * of ArrayObject and SplDoublyLinkedList are cloned.
     *
     * @template T
     *
     * @param T $value
     *
     * @throws ObjectIsNotCloneableException
     *
     * @return T
     */
    public static function clone(mixed $value): mixed
    {
        return self::cloneValue($value, new SplObjectStorage);
    }

    /**
     * @param SplObjectStorage<object, object> $clones
     *
     * @throws ObjectIsNotCloneableException
     */
    private static function cloneValue(mixed $value, SplObjectStorage $clones): mixed
    {
        if (is_array($value)) {
            return self::cloneArray($value, $clones);
        }

        if (!is_object($value)) {
            return $value;
        }

        if ($value instanceof UnitEnum) {
            return $value;
        }

        return self::cloneObject($value, $clones);
    }

    /**
     * @param array<mixed>                     $array
     * @param SplObjectStorage<object, object> $clones
     *
     * @throws ObjectIsNotCloneableException
     *
     * @return array<mixed>
     */
    private static function cloneArray(array $array, SplObjectStorage $clones): array
    {
        $result = [];

        foreach ($array as $key => $element) {
            $result[$key] = self::cloneValue($element, $clones);
        }

        return $result;
    }

    /**
     * @param SplObjectStorage<object, object> $clones
     *
     * @throws ObjectIsNotCloneableException
     */
    private static function cloneObject(object $object, SplObjectStorage $clones): object
    {
        if ($clones->offsetExists($object)) {
            return $clones->offsetGet($object);
        }

        $reflector = new ReflectionObject($object);

        if (!$reflector->isCloneable()) {
            throw new ObjectIsNotCloneableException($object::class);
        }

        $clone = clone $object;

        $clones->offsetSet($object, $clone);

        if ($clone instanceof ArrayObject) {
            $clone->exchangeArray(self::cloneArray($clone->getArrayCopy(), $clones));
        } elseif ($clone instanceof SplDoublyLinkedList) {
            for ($i = $clone->count(); $i > 0; $i--) {
                $clone->push(self::cloneValue($clone->shift(), $clones));
            }
        }

        foreach (self::properties($reflector) as $property) {
            if (!$property->isInitialized($clone)) {
                continue;
            }

            if (PHP_VERSION_ID >= 80400 && $property->hasHooks()) {
                $value = $property->getRawValue($clone);

                if (is_array($value) || is_object($value)) {
                    $property->setRawValue($clone, self::cloneValue($value, $clones));
                }

                continue;
            }

            $value = $property->getValue($clone);

            if (is_array($value) || is_object($value)) {
                $property->setValue($clone, self::cloneValue($value, $clones));
            }
        }

        return $clone;
    }

    /**
     * @param ReflectionObject<object> $object
     *
     * @return list<ReflectionProperty>
     */
    private static function properties(ReflectionObject $object): array
    {
        $properties = [];

        foreach ($object->getProperties() as $property) {
            if (self::holdsStateThatCanBeCloned($property)) {
                $properties[] = $property;
            }
        }

        $class = $object->getParentClass();

        while ($class !== false) {
            foreach ($class->getProperties(ReflectionProperty::IS_PRIVATE) as $property) {
                if (self::holdsStateThatCanBeCloned($property)) {
                    $properties[] = $property;
                }
            }

            $class = $class->getParentClass();
        }

        return $properties;
    }

    private static function holdsStateThatCanBeCloned(ReflectionProperty $property): bool
    {
        if ($property->isStatic()) {
            return false;
        }

        // Classes that are built into PHP or provided by an extension manage
        // the properties they declare themselves and may reject writes to them
        if ($property->isDefault() && $property->getDeclaringClass()->isInternal()) {
            return false;
        }

        if ($property->isReadOnly()) {
            return false;
        }

        if (PHP_VERSION_ID >= 80400 && $property->isVirtual()) {
            return false;
        }

        return true;
    }
}
