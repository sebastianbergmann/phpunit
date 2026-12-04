<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ErrorHandler;

use const E_USER_DEPRECATED;
use const E_USER_NOTICE;
use const E_USER_WARNING;
use function file_get_contents;
use function trigger_error;
use PHPUnit\Framework\TestCase;

@trigger_error('suppressed file scope user deprecation', E_USER_DEPRECATED);
@trigger_error('suppressed file scope user notice', E_USER_NOTICE);
@trigger_error('suppressed file scope user warning', E_USER_WARNING);
@file_get_contents(__DIR__ . '/does-not-exist');

final class FileScopeSuppressedIssuesTest extends TestCase
{
    public function testSuccess(): void
    {
        $this->assertTrue(true);
    }
}
