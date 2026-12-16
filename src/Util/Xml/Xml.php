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

use const ENT_QUOTES;
use function assert;
use function htmlspecialchars;
use function mb_scrub;
use function preg_replace;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Xml
{
    /**
     * Escapes a string for the use in XML documents.
     *
     * Any Unicode character is allowed, excluding the surrogate blocks, FFFE,
     * and FFFF (not even as character reference).
     *
     * @see https://www.w3.org/TR/xml/#charsets
     */
    public static function prepareString(string $string): string
    {
        return htmlspecialchars(self::sanitize($string), ENT_QUOTES);
    }

    /**
     * Replaces byte sequences that are not valid UTF-8 and removes characters
     * that are not allowed in XML 1.0, for instance the ESC character of an
     * ANSI escape sequence.
     *
     * The result is not escaped. Use this method for strings that are passed to
     * an API that takes care of escaping, for instance XMLWriter::writeAttribute()
     * or DOMElement::setAttribute().
     *
     * @see https://www.w3.org/TR/xml/#charsets
     */
    public static function sanitize(string $string): string
    {
        $string = preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            mb_scrub($string, 'UTF-8'),
        );

        assert($string !== null);

        return $string;
    }
}
