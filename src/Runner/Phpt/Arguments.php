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

use function in_array;
use function strlen;

/**
 * The arguments of the --ARGS-- section of a PHPT test.
 *
 * run-tests.php of php-src appends the section to the command line of the
 * child process, so that the shell splits it: an argument that is enclosed
 * in single or double quotes, or that contains an escaped space, is one
 * argument.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Arguments
{
    /**
     * The characters that a backslash escapes inside double quotes.
     *
     * Inside double quotes, a backslash is only special when it is followed
     * by one of these characters. Anywhere else, it is a literal backslash.
     */
    private const array ESCAPED_IN_DOUBLE_QUOTES = ['$', '`', '"', '\\'];

    /**
     * @var list<string>
     */
    private array $arguments;

    /**
     * Splits the given text the way a shell splits a command line.
     */
    public static function fromString(string $text): self
    {
        $arguments = [];
        $current   = '';
        $started   = false;
        $quote     = null;
        $escaped   = false;

        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $character = $text[$i];

            if ($escaped) {
                $current .= $character;
                $escaped = false;
                $started = true;

                continue;
            }

            if ($quote === "'") {
                // Inside single quotes, every character is literal.
                if ($character === "'") {
                    $quote = null;

                    continue;
                }

                $current .= $character;

                continue;
            }

            if ($quote === '"') {
                if ($character === '"') {
                    $quote = null;

                    continue;
                }

                if ($character === '\\' && $i + 1 < $length && in_array($text[$i + 1], self::ESCAPED_IN_DOUBLE_QUOTES, true)) {
                    $escaped = true;

                    continue;
                }

                $current .= $character;

                continue;
            }

            if ($character === '\\') {
                $escaped = true;

                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote   = $character;
                $started = true;

                continue;
            }

            if ($character === ' ' || $character === "\t" || $character === "\n" || $character === "\r") {
                if ($started) {
                    $arguments[] = $current;

                    $current = '';
                    $started = false;
                }

                continue;
            }

            $current .= $character;
            $started = true;
        }

        if ($started) {
            $arguments[] = $current;
        }

        return new self($arguments);
    }

    /**
     * @param list<string> $arguments
     */
    private function __construct(array $arguments)
    {
        $this->arguments = $arguments;
    }

    /**
     * @return list<string>
     */
    public function toArray(): array
    {
        return $this->arguments;
    }
}
