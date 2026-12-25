<?php declare(strict_types=1);
namespace PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded;

final class ThirdPartyClass
{
    public function createObject(): object
    {
        return new DeprecatedClassUsedByThirdPartyCode;
    }
}
