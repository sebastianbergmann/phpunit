<?php

declare(strict_types=1);

/*
 * This file is part of the humbug/php-scoper package.
 *
 * Copyright (c) 2017 Théo FIDRY <theo.fidry@gmail.com>,
 *                    Pádraic Brady <padraic.brady@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Humbug\PhpScoper\Configuration;

use Throwable;
use function explode;
use function in_array;
use function preg_last_error_msg;
use function preg_match as native_preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_split;
use function strlen;
use function substr;

/**
 * Tells whether a symbol given in the configuration is a regex rather than a
 * name, and whether that regex is valid.
 *
 * @internal
 */
final class RegexChecker
{
    // Some characters are best to not be allowed as regex delimiters in order
    // to not result in some fancy regexes
    // See https://github.com/humbug/php-scoper/issues/597
    private const INVALID_REGEX_DELIMITERS = [
        '\\',
        '_',
    ];

    private const BRACKET_DELIMITERS = [
        '(' => ')',
        '[' => ']',
        '{' => '}',
        '<' => '>',
    ];

    // https://www.php.net/manual/en/reference.pcre.pattern.modifiers.php
    private const PATTERN_MODIFIERS = [
        'i',
        'm',
        's',
        'x',
        'A',
        'D',
        'S',
        'U',
        'X',
        'J',
        'u',
        'n',
        'r',
    ];

    public function isRegexLike(string $value): bool
    {
        if (strlen($value) < 2) {
            return false;
        }

        $openingDelimiter = $value[0];

        if (!self::isValidDelimiter($openingDelimiter)) {
            return false;
        }

        $closingDelimiter = self::BRACKET_DELIMITERS[$openingDelimiter] ?? $openingDelimiter;

        $closingDelimiterPosition = self::findClosingDelimiterPosition(
            $value,
            $openingDelimiter,
            $closingDelimiter,
        );

        if (null === $closingDelimiterPosition) {
            return false;
        }

        return self::isValidRegexFlags(
            substr($value, $closingDelimiterPosition + 1),
        );
    }

    public function validateRegex(string $regex): ?string
    {
        $error = self::safePregMatch($regex);

        return null === $error
            ? null
            : sprintf('Invalid regex: %s', $error);
    }

    /**
     * @return string|null The error message if the regex is invalid.
     */
    private static function safePregMatch(string $regex): ?string
    {
        $error = null;

        set_error_handler(
            static function (int $errorNumber, string $errorMessage) use (&$error): bool {
                $error = explode(': ', $errorMessage, 2)[1] ?? $errorMessage;

                return true;
            },
        );

        // Defensive: preg_match() is not expected to throw.
        // @infection-ignore UnwrapFinally
        try {
            $result = native_preg_match($regex, '');
        } catch (Throwable $throwable) {
            $result = false;
            $error = $throwable->getMessage();
        } finally {
            restore_error_handler();
        }

        if (false !== $result) {
            return null;
        }

        return $error ?? preg_last_error_msg();
    }

    private static function isValidDelimiter(string $delimiter): bool
    {
        return !in_array($delimiter, self::INVALID_REGEX_DELIMITERS, true)
            && self::isAsciiPunctuation($delimiter);
    }

    private static function isAsciiPunctuation(string $character): bool
    {
        return native_preg_match('/^[[:punct:]]$/', $character) === 1;
    }

    private static function findClosingDelimiterPosition(
        string $value,
        string $openingDelimiter,
        string $closingDelimiter,
    ): ?int {
        $valueLength = strlen($value);
        $depth = 0;

        for ($position = 1; $position < $valueLength; ++$position) {
            $character = $value[$position];

            if ('\\' === $character) {
                ++$position;
            } elseif ($character === $closingDelimiter) {
                if (0 === $depth) {
                    return $position;
                }

                --$depth;
            } elseif ($character === $openingDelimiter) {
                ++$depth;
            }
        }

        return null;
    }

    private static function isValidRegexFlags(string $value): bool
    {
        if ('' === $value) {
            return true;
        }

        $characters = str_split($value);

        foreach ($characters as $character) {
            if (!in_array($character, self::PATTERN_MODIFIERS, true)) {
                return false;
            }
        }

        return true;
    }
}
