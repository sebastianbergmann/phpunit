<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Util;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlobalStateChanges::class)]
#[Small]
final class GlobalStateChangesTest extends TestCase
{
    private const string HEADER = "--- before\n+++ after\n";

    /**
     * @return non-empty-array<non-empty-string, array{0: string, 1: array<mixed>, 2: array<mixed>}>
     */
    public static function diffProvider(): array
    {
        return [
            'element was changed' => [
                <<<'EOT'
--- before
+++ after
@@ @@
 Array &0 [
-    'name' => 'before',
+    'name' => 'after',
 ]
EOT,
                ['first' => 'secret', 'name' => 'before', 'last' => 'secret'],
                ['first' => 'secret', 'name' => 'after', 'last' => 'secret'],
            ],
            'element was added' => [
                <<<'EOT'
--- before
+++ after
@@ @@
 Array &0 [
+    'name' => 'after',
 ]
EOT,
                ['first' => 'secret'],
                ['first' => 'secret', 'name' => 'after'],
            ],
            'element was removed' => [
                <<<'EOT'
--- before
+++ after
@@ @@
 Array &0 [
-    'name' => 'before',
 ]
EOT,
                ['first' => 'secret', 'name' => 'before'],
                ['first' => 'secret'],
            ],
            'element of nested array was changed' => [
                <<<'EOT'
--- before
+++ after
@@ @@
 Array &0 [
     'configuration' => Array &1 [
         'database' => Array &2 [
-            'host' => 'before',
+            'host' => 'after',
         ],
     ],
 ]
EOT,
                ['configuration' => ['database' => ['user' => 'secret', 'host' => 'before', 'password' => 'secret'], 'key' => 'secret']],
                ['configuration' => ['database' => ['user' => 'secret', 'host' => 'after', 'password' => 'secret'], 'key' => 'secret']],
            ],
            'element was changed and order of nested array was changed' => [
                <<<'EOT'
--- before
+++ after
@@ @@
 Array &0 [
-    'name' => 'before',
+    'name' => 'after',
 ]
EOT,
                ['nested' => ['a' => 'secret', 'b' => 'secret'], 'name' => 'before'],
                ['nested' => ['b' => 'secret', 'a' => 'secret'], 'name' => 'after'],
            ],
            'only order was changed' => [
                <<<'EOT'
--- before
+++ after
Only the order of elements, or references between them, changed
EOT,
                ['a' => 'secret', 'b' => 'another secret'],
                ['b' => 'another secret', 'a' => 'secret'],
            ],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: list<non-empty-string>, 1: array<mixed>, 2: array<mixed>}>
     */
    public static function namesProvider(): array
    {
        return [
            'no change' => [
                [],
                ['name' => 'value'],
                ['name' => 'value'],
            ],
            'elements were changed, removed, and added' => [
                [
                    "\$_ENV['CHANGED'] was changed",
                    "\$_ENV['REMOVED'] was removed",
                    "\$_ENV['ADDED'] was added",
                ],
                ['UNCHANGED' => 'secret', 'CHANGED' => 'secret', 'REMOVED' => 'secret'],
                ['UNCHANGED' => 'secret', 'CHANGED' => 'another secret', 'ADDED' => 'secret'],
            ],
            'element with integer key was changed' => [
                ['$_ENV[1] was changed'],
                [0 => 'secret', 1 => 'before'],
                [0 => 'secret', 1 => 'after'],
            ],
            'null was changed to false' => [
                ["\$_ENV['name'] was changed"],
                ['name' => null],
                ['name' => false],
            ],
            'only order was changed' => [
                ['Only the order of the elements of $_ENV, or references between them, changed'],
                ['a' => 'secret', 'b' => 'secret'],
                ['b' => 'secret', 'a' => 'secret'],
            ],
        ];
    }

    /**
     * @param array<mixed> $before
     * @param array<mixed> $after
     */
    #[DataProvider('diffProvider')]
    public function testDescribesChangesAsDiffOfTheElementsThatWereChanged(string $expected, array $before, array $after): void
    {
        $this->assertSame($expected, GlobalStateChanges::asDiff($before, $after, self::HEADER));
    }

    /**
     * @param list<non-empty-string> $expected
     * @param array<mixed>           $before
     * @param array<mixed>           $after
     */
    #[DataProvider('namesProvider')]
    public function testDescribesChangesAsListOfNamesWithoutValues(array $expected, array $before, array $after): void
    {
        $this->assertSame($expected, GlobalStateChanges::asListOfNames('$_ENV', $before, $after));
    }

    public function testArrayThatContainsItselfCanBeDescribed(): void
    {
        $before         = ['value' => 'before'];
        $before['self'] = &$before;
        $after          = ['value' => 'after'];
        $after['self']  = &$after;

        $diff = GlobalStateChanges::asDiff(['array' => $before], ['array' => $after], self::HEADER);

        $this->assertStringContainsString("-        'value' => 'before',", $diff);
        $this->assertStringContainsString("+        'value' => 'after',", $diff);
    }

    public function testElementThatCannotBeSerializedIsConsideredToBeChanged(): void
    {
        $closure = static fn (): bool => true;

        $this->assertSame(
            ["\$_ENV['closure'] was changed"],
            GlobalStateChanges::asListOfNames('$_ENV', ['closure' => $closure], ['closure' => $closure]),
        );
    }
}
