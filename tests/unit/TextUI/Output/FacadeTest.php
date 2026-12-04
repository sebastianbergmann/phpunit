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

use const PHP_EOL;
use DateTimeImmutable;
use PHPUnit\Event\Emitter;
use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\Extension\ExtensionCapabilities;
use PHPUnit\Runner\Receipt\Invocation;
use PHPUnit\Runner\Receipt\OutcomeBuilder;
use PHPUnit\TextUI\CliArguments\Builder as CliBuilder;
use PHPUnit\TextUI\Configuration\Configuration;
use PHPUnit\TextUI\Configuration\Merger;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use ReflectionProperty;

#[CoversClass(Facade::class)]
#[Medium]
#[Group('textui')]
final class FacadeTest extends TestCase
{
    /**
     * @var array<non-empty-string, mixed>
     */
    private array $state = [];

    protected function setUp(): void
    {
        foreach ($this->stateProperties() as $name) {
            $this->state[$name] = new ReflectionProperty(Facade::class, $name)->getValue();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->state as $name => $value) {
            new ReflectionProperty(Facade::class, $name)->setValue(null, $value);
        }
    }

    public function testReusesPrinterForStandardOutput(): void
    {
        $printer = new NullPrinter;

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);

        $this->assertNotSame($printer, Facade::printerFor('php://stdout'));

        $printer = DefaultPrinter::standardOutput();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);

        $this->assertSame($printer, Facade::printerFor('php://stdout'));
    }

    public function testCreatesPrinterForStandardErrorStream(): void
    {
        $printer = $this->init($this->configuration(['--stderr']));

        $this->assertInstanceOf(DefaultPrinter::class, $printer);
    }

    public function testMessageBeforeResultFollowsProgressOutputThatDoesNotEndItsLastLine(): void
    {
        $printer = $this->bufferingPrinter();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);
        new ReflectionProperty(Facade::class, 'defaultProgressPrinter')->setValue(null, true);

        Facade::printMessageBeforeResult('message', true);

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame(PHP_EOL . PHP_EOL . 'message', $printer->buffer());
    }

    public function testMessageBeforeResultIsSeparatedFromResultWhenThereIsNoProgressOutput(): void
    {
        $printer = $this->bufferingPrinter();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);
        new ReflectionProperty(Facade::class, 'defaultProgressPrinter')->setValue(null, false);

        Facade::printMessageBeforeResult('message', true);

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame('message' . PHP_EOL . PHP_EOL, $printer->buffer());
    }

    public function testMessageBeforeResultIsSeparatedFromResultWhenNoTestWasRun(): void
    {
        $printer = $this->bufferingPrinter();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);
        new ReflectionProperty(Facade::class, 'defaultProgressPrinter')->setValue(null, true);

        Facade::printMessageBeforeResult('message', false);

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertSame('message' . PHP_EOL . PHP_EOL, $printer->buffer());
    }

    public function testPrintsRecordAndReceiptForTestRunThatWasNotStarted(): void
    {
        $printer = $this->bufferingPrinter();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);

        Facade::printTestRunThatWasNotStarted(
            $this->configuration(['--compact']),
            'Cannot open bootstrap script "does-not-exist.php"',
            $this->invocation(),
            (new OutcomeBuilder)->buildForTestRunThatWasNotStarted(2),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringMatchesFormat(
            <<<'EOT'
PHPUnit %s by Sebastian Bergmann and contributors.

Runtime:       PHP %s

--- NOT STARTED
  Cannot open bootstrap script "does-not-exist.php"

--- RECEIPT
Arguments: --compact
Working directory: /path/to/project
Started: 2026-12-04T10:00:00+00:00
Ended: %s (not-started)
Duration: 0.000 seconds
Shell exit code: 2
Tests: 0 run, 0 assertions

EOT,
            $printer->buffer(),
        );
    }

    public function testLimitsMessageOfRecordForTestRunThatWasNotStarted(): void
    {
        $printer = $this->bufferingPrinter();

        new ReflectionProperty(Facade::class, 'printer')->setValue(null, $printer);

        Facade::printTestRunThatWasNotStarted(
            $this->configuration(['--compact', '--details-limit', '6']),
            'Cannot open bootstrap script "does-not-exist.php"',
            $this->invocation(),
            (new OutcomeBuilder)->buildForTestRunThatWasNotStarted(2),
        );

        /* @noinspection PhpPossiblePolymorphicInvocationInspection */
        $this->assertStringContainsString(
            '--- NOT STARTED' . PHP_EOL .
            '  Cannot' . PHP_EOL .
            '[truncated by --details-limit: 43 more characters]' . PHP_EOL,
            $printer->buffer(),
        );
    }

    private function invocation(): Invocation
    {
        return new Invocation(
            '13.5.0',
            null,
            null,
            '8.5.0',
            ['--compact'],
            '/path/to/project',
            null,
            null,
            [],
            [],
            [],
            new DateTimeImmutable('2026-12-04T10:00:00+00:00'),
        );
    }

    private function bufferingPrinter(): Printer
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

    /**
     * @return list<non-empty-string>
     */
    private function stateProperties(): array
    {
        return [
            'printer',
            'compactResultPrinter',
            'defaultResultPrinter',
            'testDoxResultPrinter',
            'summaryPrinter',
            'defaultProgressPrinter',
        ];
    }

    /**
     * @param list<non-empty-string> $parameters
     */
    private function configuration(array $parameters): Configuration
    {
        return new Merger($this->createStub(Emitter::class))->merge(
            new CliBuilder($this->createStub(Emitter::class))->fromParameters($parameters),
            DefaultConfiguration::create(),
        );
    }

    /*
     * Facade::init() registers subscribers for the printers it creates. These
     * must not observe the test run that exercises Facade, so they are
     * registered with a throw-away event facade that is never forwarded.
     */
    private function init(Configuration $configuration): Printer
    {
        $property = new ReflectionProperty(EventFacade::class, 'instance');
        $facade   = $property->getValue();

        $property->setValue(null, new EventFacade);

        try {
            return Facade::init($configuration, ExtensionCapabilities::none(), '/path/to/project');
        } finally {
            $property->setValue(null, $facade);
        }
    }
}
