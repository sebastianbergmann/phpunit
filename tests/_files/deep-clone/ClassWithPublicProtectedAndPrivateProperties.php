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

class ClassWithPublicProtectedAndPrivateProperties
{
    public stdClass $public;
    protected stdClass $protected;
    private stdClass $private;

    public function __construct(stdClass $public, stdClass $protected, stdClass $private)
    {
        $this->public    = $public;
        $this->protected = $protected;
        $this->private   = $private;
    }

    public function protectedProperty(): stdClass
    {
        return $this->protected;
    }

    public function privateProperty(): stdClass
    {
        return $this->private;
    }
}
