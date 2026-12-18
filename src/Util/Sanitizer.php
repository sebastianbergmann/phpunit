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

use function assert;
use function mb_check_encoding;
use function mb_ord;
use function ord;
use function preg_replace_callback;
use function sprintf;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Sanitizer
{
    /**
     * Replaces control characters with their visible \u{NNNN} escape sequence so that user-supplied
     * strings cannot distort or hide output that is read by a human:
     *
     * - C0 control characters (U+0000-U+001F) and DEL (U+007F), except for line feed, horizontal tab,
     *   and carriage return when it is followed by line feed
     * - C1 control characters (U+0080-U+009F)
     * - Unicode bidirectional formatting characters (U+202A-U+202E and U+2066-U+2069)
     *
     * ANSI escape sequences (CSI, OSC, ...) are neutralized because each of them begins with
     * ESC (U+001B) or a C1 control character.
     *
     * Matches UTF-8 byte sequences directly so that the function is safe to call on strings that
     * are not valid UTF-8.
     *
     * @see https://github.com/sebastianbergmann/phpunit/issues/6605
     */
    public static function sanitizeControlCharacters(string $value): string
    {
        $sanitized = preg_replace_callback(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\r(?!\n)|\xC2[\x80-\x9F]|\xE2\x80[\xAA-\xAE]|\xE2\x81[\xA6-\xA9]/',
            static fn (array $matches): string => sprintf('\u{%04X}', mb_ord($matches[0], 'UTF-8')),
            $value,
        );

        if ($sanitized === null) {
            return $value;
        }

        return $sanitized;
    }

    /**
     * Makes a string that is not valid UTF-8 representable in JSON by replacing each of its
     * non-ASCII bytes with its \xNN escape sequence. A string that is valid UTF-8 is not changed.
     *
     * The bytes are escaped, and not replaced with a substitute character, so that strings that
     * only differ in these bytes remain different.
     *
     * @return ($value is non-empty-string ? non-empty-string : string)
     */
    public static function escapeInvalidUtf8(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $escaped = preg_replace_callback(
            '/[\x80-\xFF]/',
            static fn (array $matches): string => sprintf('\x%02X', ord($matches[0])),
            $value,
        );

        assert($escaped !== null && $escaped !== '');

        return $escaped;
    }
}
