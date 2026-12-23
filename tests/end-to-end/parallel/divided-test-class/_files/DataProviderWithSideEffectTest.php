<?php declare(strict_types=1);
/*
 * This file is part of PHPUnit.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PHPUnit\TestFixture\ParallelDividedTestClass;

use const E_USER_DEPRECATED;
use function define;
use function getenv;
use function touch;
use function trigger_error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInParallel;
use PHPUnit\Framework\TestCase;

#[RunTestsInParallel]
final class DataProviderWithSideEffectTest extends TestCase
{
    private static int $numberOfTestsRunInThisProcess = 0;

    /**
     * @return array<string, array{string, int}>
     */
    public static function provider(): array
    {
        define('PHPUnit\TestFixture\ParallelDividedTestClass\CONSTANT', true);

        trigger_error('deprecation in data provider', E_USER_DEPRECATED);

        return [
            'one' => ['one', 1],
            'two' => ['two', 2],
        ];
    }

    #[DataProvider('provider')]
    public function testProvided(string $name, int $expected): void
    {
        self::$numberOfTestsRunInThisProcess++;

        touch(getenv('PHPUNIT_DIVIDED_TEST_CLASS_DIRECTORY') . '/' . $name);

        $this->assertSame($expected, self::$numberOfTestsRunInThisProcess);
    }
}
