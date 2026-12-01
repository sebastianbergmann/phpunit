<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TextUI\Configuration;

use const DIRECTORY_SEPARATOR;
use function file_put_contents;
use function mkdir;
use function realpath;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use Closure;
use PHPUnit\Event\Emitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\TestIndex\TestFileSkipper;
use PHPUnit\TextUI\CliArguments\Builder as CliConfigurationBuilder;
use PHPUnit\TextUI\TestFileCannotBeLoadedException;
use PHPUnit\TextUI\XmlConfiguration\DefaultConfiguration;
use RuntimeException;

#[CoversClass(TestSuiteBuilder::class)]
#[Small]
#[Group('textui')]
#[Group('textui/configuration')]
final class TestSuiteBuilderTest extends TestCase
{
    /**
     * @var list<non-empty-string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            $entries = scandir($directory);

            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }

                    unlink($directory . DIRECTORY_SEPARATOR . $entry);
                }
            }

            rmdir($directory);
        }

        $this->directories = [];
    }

    public function testLoadsEveryTestFileWhenNoTestFileSkipperIsUsed(): void
    {
        $directory = $this->directory();

        $this->writeTestClass($directory, 'Built');

        $testSuite = new TestSuiteBuilder($this->createStub(Emitter::class))->build($this->configurationFor($directory));

        $this->assertSame(1, $testSuite->count());
    }

    public function testDoesNotLoadATestFileThatCannotContributeATestToTheRun(): void
    {
        $directory = $this->directory();

        $this->writeTestClass($directory, 'SkippedByBuilder');

        $skipper = $this->createMock(TestFileSkipper::class);

        $skipper
            ->expects($this->once())
            ->method('canSkipLoading')
            ->willReturn(true);

        $skipper
            ->expects($this->never())
            ->method('record');

        $skipper
            ->expects($this->once())
            ->method('persist')
            ->seal();

        $testSuite = new TestSuiteBuilder($this->createStub(Emitter::class), $skipper)->build($this->configurationFor($directory));

        $this->assertSame(0, $testSuite->count());
    }

    public function testDoesNotLoadATestFileThatIsNamedOnTheCommandLineNextToAnotherOneAndCannotContributeATestToTheRun(): void
    {
        $directory = $this->directory();

        $loaded  = $this->writeTestClass($directory, 'LoadedByBuilder');
        $skipped = $this->writeTestClass($directory, 'SkippedByBuilder');

        $skipper = $this->createMock(TestFileSkipper::class);

        $skipper
            ->method('canSkipLoading')
            ->willReturnCallback(static fn (string $file): bool => $file === $skipped);

        $skipper
            ->expects($this->once())
            ->method('record')
            ->willReturnCallback(static fn (string $file, Closure $load): mixed => $load());

        $skipper
            ->expects($this->once())
            ->method('persist')
            ->seal();

        $testSuite = new TestSuiteBuilder($this->createStub(Emitter::class), $skipper)->build($this->configurationFor($loaded, $skipped));

        $this->assertSame(1, $testSuite->count());
    }

    public function testLoadsATestFileThroughTheTestFileSkipperSoThatAFileThatCannotBeLoadedIsNotRemembered(): void
    {
        $directory = $this->directory();

        $this->writeTestFileThatCannotBeLoaded($directory, 'BrokenByBuilder');

        $skipper = $this->createMock(TestFileSkipper::class);

        $skipper
            ->expects($this->once())
            ->method('canSkipLoading')
            ->willReturn(false);

        $skipper
            ->expects($this->once())
            ->method('record')
            ->willReturnCallback(static fn (string $file, Closure $load): mixed => $load())
            ->seal();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('BrokenByBuilderTest.php cannot be loaded');

        new TestSuiteBuilder($this->createStub(Emitter::class), $skipper)->build($this->configurationFor($directory));
    }

    public function testFileThatDoesNotDeclareTestClassCannotBeLoaded(): void
    {
        $file = $this->directory() . DIRECTORY_SEPARATOR . 'DoesNotDeclareTestClassTest.php';

        file_put_contents($file, '<?php declare(strict_types=1);');

        $this->expectException(TestFileCannotBeLoadedException::class);
        $this->expectExceptionMessageIs('Class DoesNotDeclareTestClassTest cannot be found in ' . $file);

        new TestSuiteBuilder($this->createStub(Emitter::class))->build($this->configurationFor($file));
    }

    /**
     * @param non-empty-string ...$paths
     */
    private function configurationFor(string ...$paths): Configuration
    {
        return new Merger($this->createStub(Emitter::class))->merge(
            // the first parameter is the name of the script that was invoked
            new CliConfigurationBuilder($this->createStub(Emitter::class))->fromParameters(['phpunit', ...$paths]),
            DefaultConfiguration::create(),
        );
    }

    /**
     * @return non-empty-string
     */
    private function directory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpunit-test-suite-builder-' . uniqid();

        mkdir($directory);

        $resolved = realpath($directory);

        $this->assertIsString($resolved);
        $this->assertNotSame('', $resolved);

        $this->directories[] = $resolved;

        return $resolved;
    }

    /**
     * @param non-empty-string $directory
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    private function writeTestClass(string $directory, string $name): string
    {
        $file = $directory . DIRECTORY_SEPARATOR . $name . 'Test.php';

        file_put_contents(
            $file,
            <<<PHP
                <?php declare(strict_types=1);
                namespace PHPUnit\TestFixture\TestSuiteBuilder;

                use PHPUnit\Framework\Attributes\Small;
                use PHPUnit\Framework\TestCase;

                #[Small]
                final class {$name}Test extends TestCase
                {
                    public function testOne(): void
                    {
                    }
                }
                PHP,
        );

        return $file;
    }

    /**
     * A test file that throws while it is being loaded: loading a test file can
     * fail in a way that is reported instead of ending the run.
     *
     * @param non-empty-string $directory
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    private function writeTestFileThatCannotBeLoaded(string $directory, string $name): string
    {
        $file = $directory . DIRECTORY_SEPARATOR . $name . 'Test.php';

        file_put_contents(
            $file,
            <<<PHP
                <?php declare(strict_types=1);
                throw new \RuntimeException('{$name}Test.php cannot be loaded');
                PHP,
        );

        return $file;
    }
}
