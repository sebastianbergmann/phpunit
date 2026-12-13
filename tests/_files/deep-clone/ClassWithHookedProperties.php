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

final class ClassWithHookedProperties
{
    public int $numberOfTimesSetHookWasCalled = 0;
    public stdClass $backed {
        get {
            return $this->backed;
        }

        set(stdClass $value) {
            $this->numberOfTimesSetHookWasCalled++;

            $this->backed = $value;
        }
    }
    public int $virtual {
        get {
            return $this->numberOfTimesSetHookWasCalled;
        }
    }

    public function __construct(stdClass $backed)
    {
        $this->backed = $backed;
    }
}
