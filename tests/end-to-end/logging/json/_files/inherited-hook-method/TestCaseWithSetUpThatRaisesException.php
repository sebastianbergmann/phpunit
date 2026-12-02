<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json\InheritedHookMethod;

use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class TestCaseWithSetUpThatRaisesException extends TestCase
{
    protected function setUp(): void
    {
        throw new RuntimeException('message');
    }
}
