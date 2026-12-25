<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded;

use function class_exists;

final class FirstPartyClass
{
    public function createObject(): object
    {
        return new DeprecatedClassUsedByFirstPartyCode;
    }

    public function createObjectOfClassThatUsesDeprecationTrigger(): object
    {
        return new DeprecatedClassThatUsesDeprecationTrigger;
    }

    public function checkThatClassExists(): bool
    {
        return class_exists(DeprecatedClassWhoseExistenceIsChecked::class);
    }
}
