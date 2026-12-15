<?php declare(strict_types=1);
namespace PHPUnit\TestFixture\Logging\Json\CallersOfDeprecatedCode;

use const E_USER_DEPRECATED;
use function trigger_error;

final class Library
{
    public static function deprecatedMethod(): true
    {
        trigger_error('deprecatedMethod() is deprecated', E_USER_DEPRECATED);

        return true;
    }
}
