<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output\Compact;

use const PHP_EOL;
use function assert;
use function count;
use function explode;
use function implode;
use function rtrim;
use function sprintf;
use function str_replace;
use function trim;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\Util\Filesystem;
use PHPUnit\Util\Sanitizer;

/**
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class Renderer
{
    /**
     * What each line of the body of a record begins with.
     *
     * The body of a record is, for the most part, text that the tests and the
     * code under test produce: a message, a diff, the output of a test. Such
     * text can look like something that PHPUnit prints: the header of a
     * record, the summary line, or the receipt of the test run. Because such
     * text is indented, a line that begins in the first column is never text
     * that a test produced, and the diff of a failed comparison, which has
     * lines that begin with "---", cannot be mistaken for the header of a
     * record.
     */
    private const string INDENTATION = '  ';
    private Printer $printer;
    private ?DetailsLimit $detailsLimit;
    private string $workingDirectory;

    public function __construct(Printer $printer, ?DetailsLimit $detailsLimit = null, string $workingDirectory = '')
    {
        $this->printer          = $printer;
        $this->detailsLimit     = $detailsLimit;
        $this->workingDirectory = $workingDirectory;
    }

    /**
     * Returns where something is declared, or where something happened, as
     * the path of a file and a line in that file.
     *
     * The path of a file inside the working directory is relative to the
     * working directory, which the receipt of the test run names. The path
     * to a project is otherwise repeated in the header of each record for an
     * issue and in each frame of each stack trace. The path of any other file
     * is returned as it is, which makes a file outside the working directory
     * stand out.
     */
    public function location(string $file, int $line): string
    {
        return Filesystem::pathRelativeToDirectory($file, $this->workingDirectory) . ':' . $line;
    }

    public function nameOfTest(Test $test): string
    {
        if ($test->isTestMethod()) {
            assert($test instanceof TestMethod);

            if (!$test->testData()->hasDataFromDataProvider()) {
                return $test->nameWithClass();
            }

            return $test->className() . '::' . $test->methodName() . $test->testData()->dataFromDataProvider()->dataAsStringForResultOutput();
        }

        return $test->name();
    }

    /**
     * Prints the header line that starts a record ("--- TYPE: title").
     *
     * The header must always be exactly one line so that a user-supplied title cannot
     * start a record of its own. Line feeds and carriage returns in the title are therefore
     * made visible as escape sequences, in addition to the control characters that
     * Sanitizer::sanitizeControlCharacters() makes visible.
     */
    public function printHeader(string $type, string $title): void
    {
        $this->printer->print(PHP_EOL . '--- ' . $type . ': ' . $this->singleLine($title) . PHP_EOL);
    }

    /**
     * Prints a line of the current record that consists of a label and a user-supplied value.
     *
     * The value is kept on the line of its label so that it cannot be mistaken for
     * another line of the record, or for the header of another record.
     */
    public function printLabelledLine(string $label, string $value): void
    {
        $this->printer->print($label . ': ' . $this->singleLine($value) . PHP_EOL);
    }

    /**
     * Prints one or more lines of user-supplied text that belong to the current record.
     *
     * Each line that is not empty is indented.
     *
     * When the details are limited, only the beginning of a text that is longer than
     * the limit is printed, followed by a line that says how much was left out.
     */
    public function printBody(string $body): void
    {
        if ($this->detailsLimit === null) {
            $this->print($body);

            return;
        }

        $leftOut = $this->detailsLimit->numberOfCharactersLeftOutOf($body);

        if ($leftOut === 0) {
            $this->print($body);

            return;
        }

        $this->print(rtrim($this->detailsLimit->text($body), "\r\n"));
        $this->printTruncationNotice($leftOut, 'character');
    }

    public function printThrowable(Throwable $throwable): void
    {
        $this->printBody(trim($throwable->description()));
        $this->printStackTrace($throwable->stackTrace());

        if ($throwable->hasPrevious()) {
            $this->printer->print(self::INDENTATION . 'Caused by' . PHP_EOL);
            $this->printThrowable($throwable->previous());
        }
    }

    public function printStackTrace(string $stackTrace): void
    {
        $stackTrace = trim($stackTrace);

        if ($stackTrace === '') {
            return;
        }

        $this->printer->print(PHP_EOL);

        $frames = [];

        foreach (explode("\n", $stackTrace) as $frame) {
            // a frame is the path of a file that is followed by a line number
            $frames[] = Filesystem::pathRelativeToDirectory($frame, $this->workingDirectory);
        }

        if ($this->detailsLimit === null) {
            $this->print(implode("\n", $frames));

            return;
        }

        $printed = $this->detailsLimit->lines($frames);

        $this->print(implode("\n", $printed));

        $leftOut = count($frames) - count($printed);

        if ($leftOut > 0) {
            $this->printTruncationNotice($leftOut, 'frame');
        }
    }

    /**
     * A carriage return that is not followed by a line feed was made visible
     * and does not begin a line.
     */
    private function print(string $text): void
    {
        $lines = explode("\n", Sanitizer::sanitizeControlCharacters($text));

        foreach ($lines as $index => $line) {
            if ($line === '' || $line === "\r") {
                continue;
            }

            $lines[$index] = self::INDENTATION . $line;
        }

        $this->printer->print(implode("\n", $lines) . PHP_EOL);
    }

    /**
     * The notice is not indented, although it is printed in the body of a
     * record: only the test runner prints in the first column there, so that
     * text that a test prints, and that is indented, cannot pass for it.
     *
     * @param positive-int        $leftOut
     * @param 'character'|'frame' $unit
     */
    private function printTruncationNotice(int $leftOut, string $unit): void
    {
        if ($leftOut !== 1) {
            $unit .= 's';
        }

        $this->printer->print(
            sprintf(
                '[truncated by --details-limit: %d more %s]' . PHP_EOL,
                $leftOut,
                $unit,
            ),
        );
    }

    private function singleLine(string $text): string
    {
        return str_replace(
            ["\r", "\n"],
            ['\u{000D}', '\u{000A}'],
            Sanitizer::sanitizeControlCharacters($text),
        );
    }
}
