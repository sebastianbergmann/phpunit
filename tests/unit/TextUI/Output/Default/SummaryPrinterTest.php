<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Output\Default;

use const PHP_EOL;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\Receipt\Status;
use PHPUnit\TestRunner\TestResult\TestResult;
use PHPUnit\TextUI\Output\Printer;
use PHPUnit\TextUI\Output\SummaryPrinter;

#[CoversClass(SummaryPrinter::class)]
#[Medium]
final class SummaryPrinterTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: Status}>
     */
    public static function statusOfTestRunThatWasCutShortProvider(): array
    {
        return [
            'stopped'             => ['STOPPED!', Status::Stopped],
            'interrupted'         => ['INTERRUPTED!', Status::Interrupted],
            'time limit exceeded' => ['TIME LIMIT EXCEEDED!', Status::TimeLimitExceeded],
            'not started'         => ['NOT STARTED!', Status::NotStarted],
            'ended prematurely'   => ['ENDED PREMATURELY!', Status::EndedPrematurely],
        ];
    }

    #[DataProviderExternal(ResultPrinterTest::class, 'provider', false)]
    public function testPrintsExpectedOutputForTestResultObject(string $expectationFile, TestResult $result): void
    {
        $printer = $this->printer();

        $summaryPrinter = new SummaryPrinter($printer, false);

        $summaryPrinter->print($result, Status::Completed);

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringMatchesFormatFile(
            __DIR__ . '/expectations/summary/' . $expectationFile,
            $printer->buffer(),
        );
    }

    #[DataProviderExternal(ResultPrinterTest::class, 'provider', false)]
    public function testPrintsExpectedColouredOutputForTestResultObject(string $expectationFile, TestResult $result): void
    {
        $printer = $this->printer();

        $summaryPrinter = new SummaryPrinter($printer, true);

        $summaryPrinter->print($result, Status::Completed);

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringMatchesFormatFile(
            __DIR__ . '/expectations/summary-coloured/' . $expectationFile,
            $printer->buffer(),
        );
    }

    #[DataProvider('statusOfTestRunThatWasCutShortProvider')]
    public function testDoesNotPrintOkForSuccessfulTestRunThatWasCutShort(string $expected, Status $status): void
    {
        $printer = $this->printer();

        new SummaryPrinter($printer, false)->print(
            ResultPrinterTest::provider()['successful test without issues'][1],
            $status,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            $expected . PHP_EOL .
            'Tests: 1, Assertions: 1.' . PHP_EOL,
            $printer->buffer(),
        );
    }

    #[DataProvider('statusOfTestRunThatWasCutShortProvider')]
    public function testDoesNotPrintOkForTestRunWithSkippedTestThatWasCutShort(string $expected, Status $status): void
    {
        $printer = $this->printer();

        new SummaryPrinter($printer, false)->print(
            ResultPrinterTest::provider()['skipped test'][1],
            $status,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(
            $expected . PHP_EOL .
            'Tests: 1, Assertions: 1, Skipped: 1.' . PHP_EOL,
            $printer->buffer(),
        );
    }

    #[DataProvider('statusOfTestRunThatWasCutShortProvider')]
    public function testSummaryOfTestRunWithFailureDoesNotDependOnHowTestRunEnded(string $expected, Status $status): void
    {
        $printer = $this->printer();

        new SummaryPrinter($printer, false)->print(
            ResultPrinterTest::provider()['failed test'][1],
            $status,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringStartsWith('FAILURES!' . PHP_EOL, $printer->buffer());
    }

    public function testPrintsNoTestsExecutedForTestRunThatWasCutShortBeforeItsFirstTest(): void
    {
        $printer = $this->printer();

        new SummaryPrinter($printer, false)->print(
            ResultPrinterTest::provider()['no tests'][1],
            Status::Stopped,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame('No tests executed!' . PHP_EOL, $printer->buffer());
    }

    public function testPrintsSummaryOfTestRunThatWasCutShortInColour(): void
    {
        $printer = $this->printer();

        new SummaryPrinter($printer, true)->print(
            ResultPrinterTest::provider()['successful test without issues'][1],
            Status::Interrupted,
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringContainsString("\x1b[30;43mINTERRUPTED!", $printer->buffer());
    }

    private function printer(): Printer
    {
        return new class implements Printer
        {
            private string $buffer = '';

            public function print(string $buffer): void
            {
                $this->buffer .= $buffer;
            }

            public function flush(): void
            {
            }

            public function buffer(): string
            {
                return $this->buffer;
            }
        };
    }
}
