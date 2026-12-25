<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace TestFixture\StrictGlobalState;

final class Registry
{
    public static ?self $instance = null;
    public ?bool $value           = null;
    public self $self;

    public function __construct()
    {
        $this->self = $this;
    }
}
