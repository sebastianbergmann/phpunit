<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\Phpt;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(Arguments::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/phpt')]
final class ArgumentsTest extends TestCase
{
    /**
     * @return non-empty-array<string, array{string, list<string>}>
     */
    public static function provider(): array
    {
        return [
            'empty text' => [
                '',
                [],
            ],

            'text with spaces' => [
                'a b c',
                ['a', 'b', 'c'],
            ],

            'text with repeated spaces' => [
                'a  b',
                ['a', 'b'],
            ],

            'argument enclosed in double quotes' => [
                '"a b" c',
                ['a b', 'c'],
            ],

            'argument enclosed in single quotes' => [
                "'a b' c",
                ['a b', 'c'],
            ],

            'escaped space' => [
                'a\\ b',
                ['a b'],
            ],

            'empty argument enclosed in double quotes' => [
                '""',
                [''],
            ],

            'empty argument enclosed in single quotes' => [
                "''",
                [''],
            ],

            'option with a value' => [
                '--option=value',
                ['--option=value'],
            ],

            'option with a value that contains spaces' => [
                '--option="value with spaces"',
                ['--option=value with spaces'],
            ],

            'long option with a value' => [
                '--another-option=some-long-value',
                ['--another-option=some-long-value'],
            ],

            'options and their values' => [
                '-vvv --v -a value --another value -1111 -2 --12 --0 --1 -v',
                ['-vvv', '--v', '-a', 'value', '--another', 'value', '-1111', '-2', '--12', '--0', '--1', '-v'],
            ],

            'backslash inside double quotes is literal' => [
                '"a\\nb"',
                ['a\\nb'],
            ],

            'backslash before a dollar sign inside double quotes escapes it' => [
                '"a\\$b"',
                ['a$b'],
            ],

            'backslash inside single quotes is literal' => [
                "'a\\b'",
                ['a\\b'],
            ],

            'escaped double quote inside double quotes' => [
                '"a\\"b"',
                ['a"b'],
            ],

            'argument with spaces that are quoted' => [
                '" a "',
                [' a '],
            ],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provider')]
    public function testSplitsTextTheWayAShellDoes(string $text, array $expected): void
    {
        $this->assertSame($expected, Arguments::fromString($text)->toArray());
    }
}
