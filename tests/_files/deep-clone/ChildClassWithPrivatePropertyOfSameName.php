<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\DeepClone;

use stdClass;

final class ChildClassWithPrivatePropertyOfSameName extends ParentClassWithPrivateProperty
{
    private stdClass $property;

    public function __construct(stdClass $propertyOfParentClass, stdClass $propertyOfChildClass)
    {
        parent::__construct($propertyOfParentClass);

        $this->property = $propertyOfChildClass;
    }

    public function propertyOfChildClass(): stdClass
    {
        return $this->property;
    }
}
