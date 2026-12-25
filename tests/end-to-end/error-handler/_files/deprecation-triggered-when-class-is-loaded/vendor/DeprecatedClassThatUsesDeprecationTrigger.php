<?php declare(strict_types=1);
namespace PHPUnit\TestFixture\ErrorHandler\DeprecationTriggeredWhenClassIsLoaded;

trigger_deprecation('DeprecatedClassThatUsesDeprecationTrigger is deprecated');

final class DeprecatedClassThatUsesDeprecationTrigger
{
}
