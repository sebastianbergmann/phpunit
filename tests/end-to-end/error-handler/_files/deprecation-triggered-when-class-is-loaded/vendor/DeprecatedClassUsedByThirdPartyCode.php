<?php declare(strict_types=1);
namespace PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded;

use const E_USER_DEPRECATED;
use function trigger_error;

@trigger_error('DeprecatedClassUsedByThirdPartyCode is deprecated', E_USER_DEPRECATED);

final class DeprecatedClassUsedByThirdPartyCode
{
}
