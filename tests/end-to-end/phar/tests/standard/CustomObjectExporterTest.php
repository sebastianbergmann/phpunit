<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\Phar;

use function interface_exists;
use function spl_autoload_register;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SebastianBergmann\Exporter\Exporter;
use SebastianBergmann\Exporter\ObjectExporter;

final class CustomObjectExporterTest extends TestCase
{
    public function testCanBeUsed(): void
    {
        $this->assertObjectExporterIsUsed();
    }

    #[RunInSeparateProcess]
    public function testCanBeUsedInIsolation(): void
    {
        $this->assertObjectExporterIsUsed();
    }

    public function testIsUsedWhenObjectsAreNotEqual(): void
    {
        $this->registerMessageExporter();

        try {
            $this->assertEquals(new Message('Hello', ['world']), new Message('Hello', ['moon']));
        } catch (ExpectationFailedException $e) {
            $this->assertNotNull($e->getComparisonFailure());
            $this->assertStringContainsString('Message "Hello" to Array', $e->getComparisonFailure()->getExpectedAsString());
            $this->assertStringContainsString('Message "Hello" to Array', $e->getComparisonFailure()->getActualAsString());

            return;
        }

        $this->fail();
    }

    #[RunInSeparateProcess]
    public function testClassOfTheProjectThatIsTestedIsPreferred(): void
    {
        // the class can only be loaded once,
        // which is why this test cannot be run in the main process
        spl_autoload_register(
            static function (string $class): void
            {
                if ($class === Exporter::class) {
                    require __DIR__ . '/_files/exporter/Exporter.php';
                }
            },
            true,
            true,
        );

        $this->assertTrue(interface_exists(ObjectExporter::class));

        $this->assertSame(
            __DIR__ . '/_files/exporter/Exporter.php',
            new ReflectionClass(Exporter::class)->getFileName(),
        );
    }

    private function assertObjectExporterIsUsed(): void
    {
        $this->registerMessageExporter();

        try {
            $this->assertContains(new Message('Hello', ['world']), []);
        } catch (ExpectationFailedException $e) {
            $this->assertStringContainsString('Message "Hello" to Array', $e->getMessage());
            $this->assertStringContainsString("0 => 'world'", $e->getMessage());

            return;
        }

        $this->fail();
    }

    private function registerMessageExporter(): void
    {
        require_once __DIR__ . '/_files/Message.php';

        require_once __DIR__ . '/_files/MessageExporter.php';

        $this->registerObjectExporter(new MessageExporter);
    }
}
