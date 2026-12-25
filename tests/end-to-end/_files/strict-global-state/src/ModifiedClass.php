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

final class ModifiedClass
{
    public static string $modified   = 'default';
    public static string $unmodified = 'default';
    public static string $withoutDefault;
}
