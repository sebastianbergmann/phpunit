<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output;

use function mb_strlen;
use function mb_substr;
use function strlen;

/**
 * The number of characters that a text that is a detail of what is reported
 * for a test run is limited to: the message of a failure, the stack trace of
 * an exception, or the output of a test, for instance.
 *
 * Such a text is written by the code under test and by the tests, and there
 * is no limit to its size. A caller that has to read all of the output of the
 * test runner, for instance an LLM-based coding assistant, opts into this
 * limit to get output of a size that it can afford to read.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class DetailsLimit
{
    /**
     * @var positive-int
     */
    private int $numberOfCharacters;

    /**
     * @param positive-int $numberOfCharacters
     */
    public function __construct(int $numberOfCharacters)
    {
        $this->numberOfCharacters = $numberOfCharacters;
    }

    /**
     * @return positive-int
     */
    public function numberOfCharacters(): int
    {
        return $this->numberOfCharacters;
    }

    /**
     * Returns the beginning of the text when the text is longer than the limit.
     */
    public function text(string $text): string
    {
        if ($this->numberOfCharactersLeftOutOf($text) === 0) {
            return $text;
        }

        return mb_substr($text, 0, $this->numberOfCharacters, 'UTF-8');
    }

    /**
     * @return non-negative-int
     */
    public function numberOfCharactersLeftOutOf(string $text): int
    {
        // a text does not have more characters than it has bytes
        if (strlen($text) <= $this->numberOfCharacters) {
            return 0;
        }

        $leftOut = mb_strlen($text, 'UTF-8') - $this->numberOfCharacters;

        if ($leftOut <= 0) {
            return 0;
        }

        return $leftOut;
    }

    /**
     * Returns the lines from the beginning of the list that fit into the
     * limit as a whole. A line is not cut: the frame of a stack trace that
     * names half of a path is worse than no frame.
     *
     * The first line is always returned, no matter how long it is.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    public function lines(array $lines): array
    {
        $result             = [];
        $numberOfCharacters = 0;

        foreach ($lines as $line) {
            $numberOfCharacters += mb_strlen($line, 'UTF-8');

            if ($result !== [] && $numberOfCharacters > $this->numberOfCharacters) {
                break;
            }

            $result[] = $line;

            // the line break that separates this line from the next one
            $numberOfCharacters++;
        }

        return $result;
    }
}
