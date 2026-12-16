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

use function chr;
use function ord;
use function sprintf;
use DOMDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\XmlConfiguration\ValidationResult;

#[CoversClass(Xml::class)]
#[CoversClass(ValidationResult::class)]
#[Small]
final class XmlTest extends TestCase
{
    /**
     * @return list<array{string}>
     */
    public static function charProvider(): array
    {
        $data = [];

        for ($i = 0; $i < 256; $i++) {
            $data[] = [chr($i)];
        }

        return $data;
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: string, 1: string}>
     */
    public static function sanitizeProvider(): array
    {
        return [
            'valid string is not changed'                 => ["café & <tag>\t\r\n\u{1F418}", "café & <tag>\t\r\n\u{1F418}"],
            'byte that is not valid UTF-8 is replaced'    => ['a ? b', "a \x80 b"],
            'truncated UTF-8 sequence is replaced'        => ['a ?', "a \xC3"],
            'control character is removed'                => ['a [31mb', "a \x1b[31mb"],
            'NUL byte is removed'                         => ['ab', "a\0b"],
            'noncharacters U+FFFE and U+FFFF are removed' => ['ab', "a\u{FFFE}\u{FFFF}b"],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: string, 1: string}>
     */
    public static function prepareStringProvider(): array
    {
        return [
            'special characters are escaped'          => ['&lt;a b=&quot;c&quot;&gt; &amp; &#039;d&#039;', '<a b="c"> & \'d\''],
            'byte that is not valid UTF-8'            => ['a ? b', "a \x80 b"],
            'overlong UTF-8 sequence'                 => ['a ?? b', "a \xC0\x80 b"],
            'UTF-8 sequence for a code point too big' => ['a ???? b', "a \xF5\x80\x80\x80 b"],
            'noncharacter U+FFFE'                     => ['ab', "a\u{FFFE}b"],
        ];
    }

    #[DataProvider('charProvider')]
    public function testPrepareString(string $char): void
    {
        $e = null;

        $escapedString = Xml::prepareString($char);
        $xml           = "<?xml version='1.0' encoding='UTF-8' ?><tag>{$escapedString}</tag>";
        $dom           = new DOMDocument('1.0', 'UTF-8');

        try {
            $dom->loadXML($xml);
        } catch (Exception $e) {
        }

        $this->assertNull(
            $e,
            sprintf(
                '%s::prepareString("\x%02x") should not crash %s',
                Xml::class,
                ord($char),
                DOMDocument::class,
            ),
        );
    }

    #[DataProvider('sanitizeProvider')]
    public function testSanitizesString(string $expected, string $string): void
    {
        $this->assertSame($expected, Xml::sanitize($string));
    }

    #[DataProvider('prepareStringProvider')]
    public function testPrepareStringKeepsTextAroundCharactersThatAreNotAllowed(string $expected, string $string): void
    {
        $this->assertSame($expected, Xml::prepareString($string));
    }
}
