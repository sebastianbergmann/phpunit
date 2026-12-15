<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\IssueTriggerResolver;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DefaultResolver::class)]
#[UsesClass(Resolution::class)]
#[Small]
#[Group('test-runner')]
final class DefaultResolverTest extends TestCase
{
    /**
     * @param list<array{function: string, line?: int, file?: string}> $trace
     */
    #[TestWith([null, null, null, []], 'empty stack trace')]
    #[TestWith(['callee.php', null, null, [['function' => 'trigger_error', 'file' => 'callee.php', 'line' => 1]]], 'callee only')]
    #[TestWith(['callee.php', 'caller.php', 2, [['function' => 'trigger_error', 'file' => 'callee.php', 'line' => 1], ['function' => 'f', 'file' => 'caller.php', 'line' => 2], ['function' => 'g', 'file' => 'other.php', 'line' => 3]]], 'callee and caller')]
    #[TestWith(['callee.php', 'caller.php', null, [['function' => 'trigger_error', 'file' => 'callee.php', 'line' => 1], ['function' => 'f', 'file' => 'caller.php']]], 'caller without line')]
    #[TestWith(['callee.php', 'caller.php', null, [['function' => 'trigger_error', 'file' => 'callee.php', 'line' => 1], ['function' => 'f', 'file' => 'caller.php', 'line' => 0]]], 'caller with invalid line')]
    #[TestWith([null, null, null, [['function' => 'trigger_error'], ['function' => 'f', 'line' => 2]]], 'frames without file')]
    #[TestWith([null, null, null, [['function' => 'trigger_error', 'file' => ''], ['function' => 'f', 'file' => '', 'line' => 2]]], 'frames with empty file')]
    public function testResolvesCalleeAndCallerFromStackTrace(?string $callee, ?string $caller, ?int $callerLine, array $trace): void
    {
        $resolution = (new DefaultResolver)->resolve($trace, 'message');

        $this->assertSame($callee, $resolution->callee());
        $this->assertSame($caller, $resolution->caller());
        $this->assertSame($callerLine, $resolution->callerLine());
    }
}
