<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Logging\Json\CallersOfDeprecatedCode;

use const E_USER_DEPRECATED;
use function trigger_error;
use PHPUnit\Framework\TestCase;

final class CallersOfDeprecatedCodeTest extends TestCase
{
    public function testFirstCaller(): void
    {
        $this->assertTrue((new FirstCaller)->doSomething());
    }

    public function testFirstCallerAgainAndSecondCaller(): void
    {
        $this->assertTrue((new FirstCaller)->doSomething());
        $this->assertTrue((new SecondCaller)->doSomething());
    }

    public function testCallsDeprecatedCodeItself(): void
    {
        $this->assertTrue(Library::deprecatedMethod());
    }

    public function testTriggersDeprecationItself(): void
    {
        trigger_error('triggered in test method', E_USER_DEPRECATED);

        $this->assertTrue(true);
    }
}
