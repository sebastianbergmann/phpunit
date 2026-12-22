<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner;

use function sprintf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use PHPUnit\TestFixture\CodeCoverageDriver\AbstractCustomDriver;
use PHPUnit\TestFixture\CodeCoverageDriver\CustomDriverWithBranchCoverage;
use PHPUnit\TestFixture\CodeCoverageDriver\CustomDriverWithFilter;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Filter;
use stdClass;

#[CoversClass(CodeCoverageDriverFactory::class)]
#[Small]
#[Group('test-runner')]
final class CodeCoverageDriverFactoryTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{0: non-empty-string, 1: non-empty-string}>
     */
    public static function classesThatCannotBeUsed(): array
    {
        return [
            'class does not exist'         => ['DoesNotExist', 'does not exist'],
            'class does not extend Driver' => [stdClass::class, 'does not extend'],
            'class is not instantiable'    => [AbstractCustomDriver::class, 'is not instantiable'],
        ];
    }

    public static function setUpBeforeClass(): void
    {
        foreach (['AbstractCustomDriver', 'CustomDriverWithBranchCoverage', 'CustomDriverWithFilter'] as $class) {
            require_once __DIR__ . '/../../end-to-end/code-coverage/_files/code-coverage-driver/src/' . $class . '.php';
        }
    }

    public function testCreatesConfiguredDriver(): void
    {
        $driver = (new CodeCoverageDriverFactory)->create(new Filter, false, false, CustomDriverWithFilter::class);

        $this->assertInstanceOf(CustomDriverWithFilter::class, $driver);

        /** @phpstan-ignore method.internalClass */
        $this->assertSame(Granularity::Line, $driver->granularity());
    }

    public function testConfiguresGranularityOfDriver(): void
    {
        $driver = (new CodeCoverageDriverFactory)->create(new Filter, true, false, CustomDriverWithBranchCoverage::class);

        /** @phpstan-ignore method.internalClass */
        $this->assertSame(Granularity::LineAndBranch, $driver->granularity());
    }

    /**
     * @param non-empty-string $className
     * @param non-empty-string $reason
     */
    #[DataProvider('classesThatCannotBeUsed')]
    public function testRejectsClassThatCannotBeUsed(string $className, string $reason): void
    {
        $this->expectException(CodeCoverageDriverException::class);
        $this->expectExceptionMessageIsOrContains(sprintf('Configured code coverage driver class "%s" %s', $className, $reason));

        (new CodeCoverageDriverFactory)->create(new Filter, false, false, $className);
    }
}
