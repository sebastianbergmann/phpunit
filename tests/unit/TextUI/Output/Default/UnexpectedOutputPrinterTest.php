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

use function gc_status;
use function hrtime;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Event\Telemetry\Info;
use PHPUnit\Event\Telemetry\Snapshot;
use PHPUnit\Event\Test\PrintedUnexpectedOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TextUI\Output\Printer;

#[CoversClass(UnexpectedOutputPrinter::class)]
#[Small]
final class UnexpectedOutputPrinterTest extends TestCase
{
    public function testForwardsOutputFromEventToPrinter(): void
    {
        $printer = $this->createMock(Printer::class);
        $printer->expects($this->once())->method('print')->with('unexpected output');

        $unexpectedOutputPrinter = new UnexpectedOutputPrinter($printer, new EventFacade);

        $unexpectedOutputPrinter->notify(
            new PrintedUnexpectedOutput($this->telemetryInfo(), 'unexpected output'),
        );
    }

    private function telemetryInfo(): Info
    {
        $snapshot = new Snapshot(hrtime(true), 1000, 2000, gc_status(), 0, 0);

        return new Info($snapshot, $snapshot, $snapshot, 12345);
    }
}
