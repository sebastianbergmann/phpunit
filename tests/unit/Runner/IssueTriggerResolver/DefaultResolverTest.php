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

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(DefaultResolver::class)]
#[UsesClass(Resolution::class)]
#[Small]
#[Group('test-runner')]
final class DefaultResolverTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{?string, ?int, list<array{function: string, line?: int, file?: string}>}>
     */
    public static function classLoaderProvider(): array
    {
        $classLoader = (string) new ReflectionClass(ClassLoader::class)->getFileName();

        $trace = [
            ['function' => 'trigger_error', 'file' => 'callee.php', 'line' => 1],
            ['function' => 'include', 'file' => $classLoader, 'line' => 2],
            ['function' => '{closure}', 'file' => $classLoader, 'line' => 3],
        ];

        return [
            'class loader is called by code that uses the class' => [
                'caller.php',
                4,
                [...$trace, ['function' => 'loadClass', 'file' => 'caller.php', 'line' => 4], ['function' => 'f', 'file' => 'other.php', 'line' => 5]],
            ],
            'class loader is called by function of PHP' => [
                'caller.php',
                4,
                [...$trace, ['function' => 'loadClass'], ['function' => 'class_exists', 'file' => 'caller.php', 'line' => 4]],
            ],
            'code that uses the class is not known' => [
                null,
                null,
                $trace,
            ],
        ];
    }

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

    /**
     * @param list<array{function: string, line?: int, file?: string}> $trace
     */
    #[DataProvider('classLoaderProvider')]
    public function testDoesNotConsiderComposerClassLoaderToBeTheCaller(?string $caller, ?int $callerLine, array $trace): void
    {
        $resolution = (new DefaultResolver)->resolve($trace, 'message');

        $this->assertSame('callee.php', $resolution->callee());
        $this->assertSame($caller, $resolution->caller());
        $this->assertSame($callerLine, $resolution->callerLine());
    }
}
