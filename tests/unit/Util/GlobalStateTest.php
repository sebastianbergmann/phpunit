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

use function file_put_contents;
use function sprintf;
use function sys_get_temp_dir;
use function unlink;
use function var_export;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(GlobalState::class)]
#[CoversClass(GlobalStateResult::class)]
#[Small]
final class GlobalStateTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string}>
     */
    public static function namesWithSpecialCharactersProvider(): array
    {
        return [
            'single quote'                  => ["__test_it's"],
            'backslash at the end'          => ['__test_\\'],
            'backslash before single quote' => ["__test_\\'"],
            'PHP code'                      => ["__test_'] = 1; exit; //"],
        ];
    }

    public function testIncludedFilesAsStringSkipsVfsProtocols(): void
    {
        $dir   = __DIR__;
        $files = [
            'phpunit', // The 0 index is not used
            $dir . '/GlobalStateTest.php',
            'vfs://' . $dir . '/RegexTest.php',
            'phpvfs53e46260465c7://' . $dir . '/TestClassTest.php',
            'file://' . $dir . '/XmlTest.php',
        ];

        $this->assertSame(
            'require_once ' . var_export($dir . '/GlobalStateTest.php', true) . ";\n" .
            'require_once ' . var_export('file://' . $dir . '/XmlTest.php', true) . ";\n",
            GlobalState::processIncludedFilesAsString($files),
        );
    }

    public function testIncludedFilesAsStringEscapesSpecialCharactersInPaths(): void
    {
        $path = sys_get_temp_dir() . "/A' . file_put_contents('x', 'y') . 'Test.php";

        file_put_contents($path, '<?php');

        try {
            $result = GlobalState::processIncludedFilesAsString(['phpunit', $path]);

            $this->assertSame(
                'require_once ' . var_export($path, true) . ";\n",
                $result,
            );

            $extracted = null;

            eval('$extracted = ' . var_export($path, true) . ';');

            $this->assertSame($path, $extracted);
        } finally {
            unlink($path);
        }
    }

    public function testClosureGlobalIsSkippedAndReported(): void
    {
        $GLOBALS['__test_closure'] = static function (): string
        {
            return 'test';
        };

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringNotContainsString('__test_closure', $result->globalsString());
            $this->assertTrue($result->hasSkippedGlobals());
            $this->assertSkippedGlobal($result, '$GLOBALS[\'__test_closure\']', 'is a Closure');
        } finally {
            unset($GLOBALS['__test_closure']);
        }
    }

    public function testArrayContainingClosureIsSkippedAndReported(): void
    {
        $GLOBALS['__test_array_with_closure'] = [static fn (): int => 1];

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringNotContainsString('__test_array_with_closure', $result->globalsString());
            $this->assertTrue($result->hasSkippedGlobals());
            $this->assertSkippedGlobal($result, '$GLOBALS[\'__test_array_with_closure\']', 'is not serializable');
        } finally {
            unset($GLOBALS['__test_array_with_closure']);
        }
    }

    public function testScalarGlobalsArePreserved(): void
    {
        $GLOBALS['__test_scalar'] = 'hello';

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringContainsString('__test_scalar', $result->globalsString());
            $this->assertStringContainsString("'hello'", $result->globalsString());

            foreach ($result->skippedGlobals() as $skipped) {
                $this->assertStringNotContainsString('__test_scalar', $skipped['name']);
            }
        } finally {
            unset($GLOBALS['__test_scalar']);
        }
    }

    public function testNestedArrayGlobalIsPreserved(): void
    {
        $GLOBALS['__test_nested_array'] = ['outer' => ['inner' => 'value']];

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringContainsString('__test_nested_array', $result->globalsString());
            $this->assertStringContainsString("'value'", $result->globalsString());

            foreach ($result->skippedGlobals() as $skipped) {
                $this->assertStringNotContainsString('__test_nested_array', $skipped['name']);
            }
        } finally {
            unset($GLOBALS['__test_nested_array']);
        }
    }

    public function testClosureInSuperGlobalArrayIsSkippedAndReported(): void
    {
        $_ENV['__test_closure'] = static function (): string
        {
            return 'test';
        };

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringNotContainsString('__test_closure', $result->globalsString());
            $this->assertTrue($result->hasSkippedGlobals());
            $this->assertSkippedGlobal($result, '$GLOBALS[\'_ENV\'][\'__test_closure\']', 'is a Closure');
        } finally {
            unset($_ENV['__test_closure']);
        }
    }

    public function testUnserializableValueInSuperGlobalArrayIsSkippedAndReported(): void
    {
        $value                         = new stdClass;
        $value->closure                = static fn (): int => 1;
        $_ENV['__test_unserializable'] = $value;

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringNotContainsString('__test_unserializable', $result->globalsString());
            $this->assertTrue($result->hasSkippedGlobals());
            $this->assertSkippedGlobal($result, '$GLOBALS[\'_ENV\'][\'__test_unserializable\']', 'is not serializable');
        } finally {
            unset($_ENV['__test_unserializable']);
        }
    }

    #[DataProvider('namesWithSpecialCharactersProvider')]
    public function testNameOfGlobalVariableIsEscaped(string $name): void
    {
        $GLOBALS[$name] = 'value';

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringContainsString(
                '$GLOBALS[' . var_export($name, true) . "] = 'value';\n",
                $result->globalsString(),
            );
        } finally {
            unset($GLOBALS[$name]);
        }
    }

    #[DataProvider('namesWithSpecialCharactersProvider')]
    public function testKeyOfSuperGlobalVariableIsEscaped(string $key): void
    {
        $_GET[$key] = 'value';

        try {
            $result = GlobalState::exportGlobals();

            $this->assertStringContainsString(
                "\$GLOBALS['_GET'][" . var_export($key, true) . "] = 'value';\n",
                $result->globalsString(),
            );
        } finally {
            unset($_GET[$key]);
        }
    }

    private function assertSkippedGlobal(GlobalStateResult $result, string $name, string $reason): void
    {
        foreach ($result->skippedGlobals() as $skipped) {
            if ($skipped['name'] === $name && $skipped['reason'] === $reason) {
                return;
            }
        }

        $this->fail(sprintf(
            'Expected skipped global with name "%s" and reason "%s"',
            $name,
            $reason,
        ));
    }
}
