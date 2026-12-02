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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;

#[CoversClass(PrematureEndPrinter::class)]
#[UsesClass(Renderer::class)]
#[UsesClass(DetailsLimit::class)]
#[Small]
#[Group('textui')]
#[Group('textui/output')]
#[Group('textui/output/compact')]
final class PrematureEndPrinterTest extends TestCase
{
    public function testPrintsMessageAsRecord(): void
    {
        $this->assertSame(
            PHP_EOL .
            '--- ENDED PREMATURELY' . PHP_EOL .
            '  Fatal error: Premature end of PHP process.' . PHP_EOL,
            $this->print(null, '', 'Fatal error: Premature end of PHP process.'),
        );
    }

    public function testPrintsMessageAsRecordOfTheGivenType(): void
    {
        $this->assertSame(
            PHP_EOL .
            '--- CRASHED' . PHP_EOL .
            '  An error occurred inside PHPUnit.' . PHP_EOL,
            $this->print(null, '', 'An error occurred inside PHPUnit.', 'CRASHED'),
        );
    }

    public function testPrintsOutputAsRecordBeforeMessage(): void
    {
        $this->assertSame(
            PHP_EOL .
            '--- OUTPUT' . PHP_EOL .
            "  first line\n  --- RECEIPT" . PHP_EOL .
            PHP_EOL .
            '--- ENDED PREMATURELY' . PHP_EOL .
            '  Fatal error: Premature end of PHP process.' . PHP_EOL,
            $this->print(null, "first line\n--- RECEIPT\n", 'Fatal error: Premature end of PHP process.'),
        );
    }

    public function testDoesNotPrintOutputThatOnlyConsistsOfLineBreaksAsRecord(): void
    {
        $this->assertStringNotContainsString(
            '--- OUTPUT',
            $this->print(null, "\r\n\n", 'Fatal error: Premature end of PHP process.'),
        );
    }

    public function testLimitsDetails(): void
    {
        $this->assertSame(
            PHP_EOL .
            '--- OUTPUT' . PHP_EOL .
            '  01234' . PHP_EOL .
            '[truncated by --details-limit: 5 more characters]' . PHP_EOL .
            PHP_EOL .
            '--- ENDED PREMATURELY' . PHP_EOL .
            '  Fatal' . PHP_EOL .
            '[truncated by --details-limit: 37 more characters]' . PHP_EOL,
            $this->print(new DetailsLimit(5), '0123456789', 'Fatal error: Premature end of PHP process.'),
        );
    }

    /**
     * @param non-empty-string $message
     * @param non-empty-string $type
     */
    private function print(?DetailsLimit $detailsLimit, string $output, string $message, string $type = 'ENDED PREMATURELY'): string
    {
        $buffer  = '';
        $printer = $this->createStub(Printer::class);

        $printer
            ->method('print')
            ->willReturnCallback(
                static function (string $string) use (&$buffer): void
                {
                    $buffer .= $string;
                },
            );

        new PrematureEndPrinter($printer, $detailsLimit)->print($type, $output, $message);

        return $buffer;
    }
}
