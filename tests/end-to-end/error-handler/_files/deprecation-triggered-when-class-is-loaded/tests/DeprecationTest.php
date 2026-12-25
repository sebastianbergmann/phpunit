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

use PHPUnit\Framework\TestCase;

final class DeprecationTest extends TestCase
{
    public function testClassIsUsedByFirstPartyCode(): void
    {
        $this->assertIsObject((new FirstPartyClass)->createObject());
    }

    public function testClassThatUsesDeprecationTriggerIsUsedByFirstPartyCode(): void
    {
        $this->assertIsObject((new FirstPartyClass)->createObjectOfClassThatUsesDeprecationTrigger());
    }

    public function testExistenceOfClassIsCheckedByFirstPartyCode(): void
    {
        $this->assertTrue((new FirstPartyClass)->checkThatClassExists());
    }

    public function testClassIsExtendedByFirstPartyCode(): void
    {
        $this->assertIsObject(new ChildClass);
    }

    public function testClassIsUsedByTestCode(): void
    {
        $this->assertIsObject(new DeprecatedClassUsedByTestCode);
    }

    public function testClassIsUsedByThirdPartyCode(): void
    {
        $this->assertIsObject((new ThirdPartyClass)->createObject());
    }
}
