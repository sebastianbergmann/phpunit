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

use function spl_autoload_register;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SebastianBergmann\Comparator\Comparator;

final class CustomComparatorTest extends TestCase
{
    public function testCanBeUsed(): void
    {
        $this->registerRatioComparator();

        $this->assertEquals(new Ratio(1, 2), new Ratio(2, 4));
        $this->assertEquals(['ratio' => new Ratio(1, 2)], ['ratio' => new Ratio(3, 6)]);
    }

    public function testCanReportThatValuesAreNotEqual(): void
    {
        $this->registerRatioComparator();

        try {
            $this->assertEquals(new Ratio(1, 2), new Ratio(1, 3));
        } catch (ExpectationFailedException $e) {
            $this->assertSame('Failed asserting that two ratios are equal.', $e->getMessage());
            $this->assertNotNull($e->getComparisonFailure());
            $this->assertStringContainsString("-1/2\n+1/3\n", $e->getComparisonFailure()->getDiff());

            return;
        }

        $this->fail();
    }

    #[RunInSeparateProcess]
    public function testCanBeUsedInIsolation(): void
    {
        $this->registerRatioComparator();

        $this->assertEquals(new Ratio(1, 2), new Ratio(2, 4));
    }

    #[RunInSeparateProcess]
    public function testCanCatchFailureReportedByAnotherComparator(): void
    {
        // another test can already have used ComparisonFailure,
        // which is why this test cannot be run in the main process
        require_once __DIR__ . '/_files/Box.php';

        require_once __DIR__ . '/_files/BoxComparator.php';

        $this->registerComparator(new BoxComparator);

        try {
            $this->assertEquals(new Box(1), new Box(2));
        } catch (ExpectationFailedException $e) {
            $this->assertSame('Failed asserting that two boxes are equal.', $e->getMessage());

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
                if ($class === Comparator::class) {
                    require __DIR__ . '/_files/comparator/Comparator.php';
                }
            },
            true,
            true,
        );

        $this->assertSame(
            __DIR__ . '/_files/comparator/Comparator.php',
            (new ReflectionClass(Comparator::class))->getFileName(),
        );
    }

    private function registerRatioComparator(): void
    {
        require_once __DIR__ . '/_files/Ratio.php';

        require_once __DIR__ . '/_files/RatioComparator.php';

        $this->registerComparator(new RatioComparator);
    }
}
