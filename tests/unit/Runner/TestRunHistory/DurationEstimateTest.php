<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\Runner\TestRunHistory;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(DurationEstimate::class)]
#[Small]
#[Group('test-runner')]
#[Group('test-runner/test-run-history')]
final class DurationEstimateTest extends TestCase
{
    /**
     * @return array<non-empty-string, array{non-empty-string, float, non-negative-int}>
     */
    public static function stringProvider(): array
    {
        return [
            'nothing'                             => ['less than a second', 0.0, 0],
            'less than a second'                  => ['less than a second', 0.999, 0],
            'one second'                          => ['about 1 second', 1.4, 0],
            'seconds'                             => ['about 45 seconds', 45.2, 0],
            'just below two minutes'              => ['about 119 seconds', 119.4, 0],
            'rounded up to two minutes'           => ['about 2 minutes', 119.5, 0],
            'minutes'                             => ['about 21 minutes', 1248.153, 0],
            'just below two hours'                => ['about 119 minutes', 7169.0, 0],
            'rounded up to two hours'             => ['about 2 hours', 7170.0, 0],
            'hours and one minute'                => ['about 2 hours 1 minute', 7260.0, 0],
            'hours and minutes'                   => ['about 3 hours 10 minutes', 11400.0, 0],
            'one test that was not run before'    => ['about 2 minutes (1 test has not been run before)', 120.0, 1],
            'some tests that were not run before' => ['about 2 minutes (3 tests have not been run before)', 120.0, 3],
        ];
    }

    public function testHasDurationInSeconds(): void
    {
        $this->assertSame(1.5, new DurationEstimate(1.5, 0)->seconds());
    }

    public function testHasNumberOfTestsThatWereNotRunBefore(): void
    {
        $this->assertSame(3, new DurationEstimate(1.5, 3)->numberOfTestsNotRunBefore());
    }

    /**
     * @param non-empty-string $expected
     * @param non-negative-int $numberOfTestsNotRunBefore
     */
    #[DataProvider('stringProvider')]
    public function testCanBeRepresentedAsString(string $expected, float $seconds, int $numberOfTestsNotRunBefore): void
    {
        $this->assertSame($expected, new DurationEstimate($seconds, $numberOfTestsNotRunBefore)->asString());
    }
}
