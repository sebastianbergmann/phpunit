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
use function rtrim;
use PHPUnit\TextUI\Output\DetailsLimit;
use PHPUnit\TextUI\Output\Printer;

/**
 * Prints, as records of the compact output, what is known about a test run
 * that did not reach its end, for instance because the PHP process ended
 * although the test runner did not end it: what was printed and not yet
 * reported until then, and the message that describes how the test run ended.
 *
 * The same is printed for a test run that the test runner did not start: the
 * message then says why.
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for PHPUnit
 *
 * @internal This class is not covered by the backward compatibility promise for PHPUnit
 */
final readonly class PrematureEndPrinter
{
    private Printer $printer;
    private Renderer $renderer;

    public function __construct(Printer $printer, ?DetailsLimit $detailsLimit)
    {
        $this->printer  = $printer;
        $this->renderer = new Renderer($printer, $detailsLimit);
    }

    /**
     * @param non-empty-string $type    the type of the record for the message
     * @param string           $output  what was printed and not yet reported when the test run ended
     * @param string           $message how the test run ended, or why it was not started
     */
    public function print(string $type, string $output, string $message): void
    {
        $output = rtrim($output, "\r\n");

        if ($output !== '') {
            $this->printer->print(PHP_EOL . '--- OUTPUT' . PHP_EOL);

            $this->renderer->printBody($output);
        }

        $this->printer->print(PHP_EOL . '--- ' . $type . PHP_EOL);

        $this->renderer->printBody($message);
    }
}
